<?php
// Buying an artwork: ?work=03 — artwork + "Buy" (reserves it);
// ?id=N — payment page of the collector's order.
require_once __DIR__ . "/art_lib.php";

$client = art_client();
$error = "";

// ---------- actions ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    art_check_csrf();
    if (!$client) redirect("art-account.php");
    $action = $_POST["action"] ?? "";

    if ($action === "reserve") {
        $code = (string)($_POST["work"] ?? "");
        if (!isset($ART_WORKS[$code]) || $ART_WORKS[$code]["usd"] === null) redirect("aiganym.html#works");

        $stmt = $conn->prepare("UPDATE art_works SET status = 'reserved' WHERE code = ? AND status = 'available'");
        $stmt->bind_param("s", $code);
        $stmt->execute();
        if ($stmt->affected_rows !== 1) redirect("art-order.php?work=" . $code . "&taken=1");

        $usd = (int)$ART_WORKS[$code]["usd"];
        $kzt = art_kzt($usd);
        $now = date("Y-m-d H:i:s");
        $stmt = $conn->prepare("INSERT INTO art_orders (client_id, work_code, price_usd, amount_kzt, created_at) VALUES (?, ?, ?, ?, ?)");
        $stmt->bind_param("isiis", $client["id"], $code, $usd, $kzt, $now);
        $stmt->execute();
        redirect("art-order.php?id=" . $conn->insert_id);
    }

    $id = (int)($_POST["id"] ?? 0);
    $stmt = $conn->prepare("SELECT * FROM art_orders WHERE id = ? AND client_id = ?");
    $stmt->bind_param("ii", $id, $client["id"]);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    if (!$order) redirect("art-account.php");

    if ($action === "cancel" && $order["status"] === "reserved") {
        art_cancel_order($id);
        redirect("art-account.php");
    }

    if ($action === "paid" && $order["status"] === "reserved") {
        $bank = (string)($_POST["bank"] ?? "");
        $payer = trim((string)($_POST["payer_name"] ?? ""));
        $receipt = save_upload("receipt", ["pdf", "jpg", "jpeg", "png"], 10);
        if (!in_array($bank, $ART_BANKS, true) || $payer === "" || $receipt === null) {
            redirect("art-order.php?id=" . $id . "&error=1");
        }
        $payer = mb_substr($payer, 0, 150);
        $now = date("Y-m-d H:i:s");
        $stmt = $conn->prepare("UPDATE art_orders SET bank = ?, payer_name = ?, receipt_file = ?, status = 'awaiting', paid_at = ? WHERE id = ? AND status = 'reserved'");
        $stmt->bind_param("ssssi", $bank, $payer, $receipt, $now, $id);
        $stmt->execute();
        redirect("art-order.php?id=" . $id);
    }
    redirect("art-order.php?id=" . $id);
}

// ---------- order / payment page ----------
if (isset($_GET["id"])) {
    if (!$client) redirect("art-account.php");
    $id = (int)$_GET["id"];
    $stmt = $conn->prepare("SELECT * FROM art_orders WHERE id = ? AND client_id = ?");
    $stmt->bind_param("ii", $id, $client["id"]);
    $stmt->execute();
    $order = $stmt->get_result()->fetch_assoc();
    if (!$order) redirect("art-account.php");
    $code = $order["work_code"];
    $deadline = date("d.m.Y H:i", strtotime($order["created_at"]) + ART_RESERVE_HOURS * 3600);

    art_head(t("Оплата", "Payment"));
    ?>
    <h1><?= t("Покупка №", "Purchase #") ?><?= (int)$order["id"] ?></h1>
    <div class="box work">
      <img src="aiganym/work-<?= e($code) ?>.jpg" alt="<?= e(art_title($code)) ?>">
      <div>
        <p class="cap muted"><?= e($ART_WORKS[$code]["col"]) ?> · [ <?= e($code) ?> ]</p>
        <h2 style="margin-top:4px"><?= e(art_title($code)) ?></h2>
        <p class="price">$<?= art_money($order["price_usd"]) ?></p>
        <p class="muted"><?= t("К оплате:", "To pay:") ?> <b style="color:var(--ink)"><?= art_money($order["amount_kzt"]) ?> ₸</b></p>
        <p><span class="badge <?= e($order["status"]) ?>"><?= e(art_status_label($order["status"])) ?></span></p>
      </div>
    </div>

    <?php if ($order["status"] === "reserved"): ?>
      <?php if (isset($_GET["error"])): ?><div class="msg err"><?= t("Выберите банк, укажите имя отправителя и прикрепите чек (PDF, JPG или PNG до 10 МБ).", "Choose the bank, enter the sender's name and attach the receipt (PDF, JPG or PNG up to 10 MB).") ?></div><?php endif; ?>
      <div class="msg ok"><?= t("Работа забронирована за вами до", "The artwork is reserved for you until") ?> <?= e($deadline) ?>.</div>

      <div class="box">
        <h2 style="margin-top:0"><?= t("Как оплатить", "How to pay") ?></h2>
        <p><?= t("Переведите", "Transfer") ?> <b><?= art_money($order["amount_kzt"]) ?> ₸</b> <?= t("по номеру телефона:", "to the phone number:") ?></p>
        <p class="pay"><?= e(art_phone()) ?> <span class="muted" style="font-size:14px">· Kaspi</span></p>
        <ul class="muted">
          <li><?= t("Kaspi: «Переводы» → «Клиенту Kaspi» → номер телефона.", "Kaspi: “Transfers” → “To a Kaspi client” → phone number.") ?></li>
          <li><?= t("С карты любого банка Казахстана (Halyk, Freedom, Jusan, Forte и др.): перевод по номеру телефона на Kaspi.", "From a card of any Kazakhstan bank (Halyk, Freedom, Jusan, Forte, etc.): transfer by phone number to Kaspi.") ?></li>
          <li><?= t("В комментарии к переводу укажите: Покупка №", "In the transfer comment write: Purchase #") ?><?= (int)$order["id"] ?>.</li>
        </ul>
      </div>

      <form class="box" method="post" enctype="multipart/form-data">
        <h2 style="margin-top:0"><?= t("Я оплатил(а)", "I have paid") ?></h2>
        <input type="hidden" name="csrf" value="<?= e(art_csrf()) ?>"><input type="hidden" name="action" value="paid"><input type="hidden" name="id" value="<?= (int)$order["id"] ?>">
        <label><?= t("Из какого банка вы переводите?", "Which bank are you paying from?") ?></label>
        <select name="bank" required>
          <option value=""><?= t("— выберите банк —", "— choose your bank —") ?></option>
          <?php foreach ($ART_BANKS as $b): ?><option><?= e($b) ?></option><?php endforeach; ?>
        </select>
        <label><?= t("Имя отправителя (как в банке)", "Sender's name (as in the bank)") ?></label>
        <input name="payer_name" required maxlength="150" value="<?= e($client["fullname"]) ?>">
        <label><?= t("Чек перевода (PDF, JPG или PNG)", "Transfer receipt (PDF, JPG or PNG)") ?></label>
        <input type="file" name="receipt" accept=".pdf,.jpg,.jpeg,.png" required>
        <button class="btn bronze" type="submit"><?= t("Отправить чек", "Send receipt") ?></button>
      </form>

      <form method="post" onsubmit="return confirm('<?= e(t("Отменить бронь?", "Cancel the reservation?")) ?>')">
        <input type="hidden" name="csrf" value="<?= e(art_csrf()) ?>"><input type="hidden" name="action" value="cancel"><input type="hidden" name="id" value="<?= (int)$order["id"] ?>">
        <button class="btn ghost" type="submit"><?= t("Отменить бронь", "Cancel reservation") ?></button>
      </form>

    <?php elseif ($order["status"] === "awaiting"): ?>
      <div class="msg ok"><?= t("Чек получен. Мы проверяем перевод — после подтверждения работа станет вашей, статус изменится на «Продано».", "Receipt received. We are verifying the transfer — once confirmed, the artwork is yours and the status changes to “Sold”.") ?></div>
      <p class="muted"><?= t("Банк:", "Bank:") ?> <?= e($order["bank"]) ?> · <?= t("Отправитель:", "Sender:") ?> <?= e($order["payer_name"]) ?></p>
    <?php elseif ($order["status"] === "sold"): ?>
      <div class="msg ok"><?= t("Оплата подтверждена. Поздравляем — оригинал ваш! Мы свяжемся с вами по поводу сертификата и передачи работы.", "Payment confirmed. Congratulations — the original is yours! We will contact you about the certificate and delivery.") ?></div>
    <?php else: ?>
      <div class="msg err"><?= t("Покупка отменена.", "This purchase was cancelled.") ?></div>
    <?php endif; ?>

    <a class="btn ghost" href="art-account.php"><?= t("← Мои покупки", "← My purchases") ?></a>
    <?php
    art_foot();
    exit;
}

// ---------- artwork page ----------
$code = (string)($_GET["work"] ?? "");
if (!isset($ART_WORKS[$code])) redirect("aiganym.html#works");
$w = $ART_WORKS[$code];
$status = $w["usd"] === null ? "not_for_sale" : (art_statuses()[$code] ?? "available");

art_head(art_title($code));
?>
<h1><?= e(art_title($code)) ?></h1>
<?php if (isset($_GET["taken"])): ?><div class="msg err"><?= t("Эту работу только что забронировал другой коллекционер.", "Another collector has just reserved this artwork.") ?></div><?php endif; ?>
<div class="box work">
  <img src="aiganym/work-<?= e($code) ?>.jpg" alt="<?= e(art_title($code)) ?>">
  <div>
    <p class="cap muted"><?= e($w["col"]) ?> · [ <?= e($code) ?> ] · <?= t("оригинал с сертификатом", "original with certificate") ?></p>
    <?php if ($w["usd"] === null): ?>
      <p class="price"><?= t("Цена по запросу", "Price on request") ?></p>
    <?php else: ?>
      <p class="price">$<?= art_money($w["usd"]) ?></p>
      <p class="muted">≈ <?= art_money(art_kzt($w["usd"])) ?> ₸</p>
      <p><span class="badge <?= e($status) ?>"><?= e(art_status_label($status)) ?></span></p>
      <p class="muted" style="font-size:13px"><?= t("Средства от продажи идут на поддержку детей с аутизмом и ОВЗ — школы и университета", "Proceeds support children with autism and special needs — the inclusive school and university") ?> <a href="kksu.html">KKSU</a>. <?= t("Купив картину, вы становитесь меценатом KKSU.", "By buying a painting, you become a patron of KKSU.") ?></p>
      <?php if ($status === "available"): ?>
        <?php if ($client): ?>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= e(art_csrf()) ?>"><input type="hidden" name="action" value="reserve"><input type="hidden" name="work" value="<?= e($code) ?>">
            <button class="btn bronze" type="submit"><?= t("Купить", "Buy") ?></button>
          </form>
          <p class="muted" style="font-size:13px"><?= t("После нажатия работа бронируется за вами на 72 часа — за это время нужно оплатить.", "After you press Buy, the artwork is reserved for you for 72 hours to complete payment.") ?></p>
        <?php else: ?>
          <a class="btn bronze" href="art-account.php?next=<?= e(rawurlencode("art-order.php?work=" . $code)) ?>"><?= t("Войти и купить", "Sign in to buy") ?></a>
        <?php endif; ?>
      <?php endif; ?>
    <?php endif; ?>
  </div>
</div>
<a class="btn ghost" href="aiganym.html#work-<?= e($code) ?>"><?= t("← К работам", "← Back to artworks") ?></a>
<?php art_foot();
