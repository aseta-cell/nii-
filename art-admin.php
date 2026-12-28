<?php
// Editor: artwork purchases — confirm a transfer (→ Sold) or cancel (→ available again).
require_once __DIR__ . "/art_lib.php";

require_role("editor");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    art_check_csrf();
    $id = (int)($_POST["id"] ?? 0);
    $action = $_POST["action"] ?? "";

    if ($action === "confirm") {
        $conn->begin_transaction();
        $stmt = $conn->prepare("SELECT work_code, status FROM art_orders WHERE id = ? FOR UPDATE");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $o = $stmt->get_result()->fetch_assoc();
        if ($o && in_array($o["status"], ["reserved", "awaiting"], true)) {
            $u = $conn->prepare("UPDATE art_orders SET status = 'sold', paid_at = COALESCE(paid_at, ?) WHERE id = ?");
            $now = date("Y-m-d H:i:s");
            $u->bind_param("si", $now, $id);
            $u->execute();
            $w = $conn->prepare("UPDATE art_works SET status = 'sold' WHERE code = ?");
            $w->bind_param("s", $o["work_code"]);
            $w->execute();
        }
        $conn->commit();
    } elseif ($action === "cancel") {
        art_cancel_order($id);
    }
    redirect("art-admin.php");
}

$orders = $conn->query("
    SELECT o.*, c.fullname, c.email, c.phone, c.country
    FROM art_orders o JOIN art_clients c ON c.id = o.client_id
    ORDER BY FIELD(o.status, 'awaiting', 'reserved', 'sold', 'cancelled'), o.id DESC
")->fetch_all(MYSQLI_ASSOC);
$statuses = art_statuses();
$sold_usd = 0;
foreach ($orders as $o) if ($o["status"] === "sold") $sold_usd += (int)$o["price_usd"];

art_head(t("Продажи", "Sales"));
?>
<h1><?= t("Продажи", "Sales") ?></h1>
<p class="muted"><?= t("Продано на сумму", "Sold in total") ?>: <b style="color:var(--ink)">$<?= art_money($sold_usd) ?></b> · <?= t("клиентов", "collectors") ?>: <?= (int)$conn->query("SELECT COUNT(*) FROM art_clients")->fetch_row()[0] ?></p>

<h2><?= t("Заказы", "Orders") ?></h2>
<div class="box" style="overflow-x:auto"><table>
  <tr><th>№</th><th><?= t("Работа", "Artwork") ?></th><th><?= t("Покупатель", "Collector") ?></th><th><?= t("Оплата", "Payment") ?></th><th><?= t("Статус", "Status") ?></th><th></th></tr>
  <?php if (!$orders): ?><tr><td colspan="6" class="muted"><?= t("Пока нет заказов.", "No orders yet.") ?></td></tr><?php endif; ?>
  <?php foreach ($orders as $o): ?>
  <tr>
    <td><?= (int)$o["id"] ?><br><span class="muted"><?= e(date("d.m H:i", strtotime($o["created_at"]))) ?></span></td>
    <td>[<?= e($o["work_code"]) ?>] <?= e(art_title($o["work_code"])) ?><br>$<?= art_money($o["price_usd"]) ?> · <?= art_money($o["amount_kzt"]) ?> ₸</td>
    <td><?= e($o["fullname"]) ?><br><span class="muted"><?= e($o["email"]) ?><?= $o["phone"] !== "" ? "<br>" . e($o["phone"]) : "" ?><?= $o["country"] !== "" ? "<br>" . e($o["country"]) : "" ?></span></td>
    <td><?php if ($o["bank"] !== ""): ?><?= e($o["bank"]) ?><br><span class="muted"><?= e($o["payer_name"]) ?></span><?php endif; ?>
      <?php if (!empty($o["receipt_file"])): ?><br><a href="<?= e(upload_url($o["receipt_file"])) ?>" target="_blank"><?= t("Чек →", "Receipt →") ?></a><?php endif; ?></td>
    <td><span class="badge <?= e($o["status"]) ?>"><?= e(art_status_label($o["status"])) ?></span></td>
    <td><?php if (in_array($o["status"], ["reserved", "awaiting"], true)): ?>
      <form method="post" style="display:inline" onsubmit="return confirm('<?= e(t("Деньги пришли? Отметить как продано?", "Money received? Mark as sold?")) ?>')"><input type="hidden" name="csrf" value="<?= e(art_csrf()) ?>"><input type="hidden" name="id" value="<?= (int)$o["id"] ?>"><button class="btn bronze" style="margin:0 0 6px;padding:8px 14px" name="action" value="confirm"><?= t("Подтвердить", "Confirm") ?></button></form>
      <form method="post" style="display:inline" onsubmit="return confirm('<?= e(t("Отменить заказ? Работа снова станет доступной.", "Cancel the order? The artwork becomes available again.")) ?>')"><input type="hidden" name="csrf" value="<?= e(art_csrf()) ?>"><input type="hidden" name="id" value="<?= (int)$o["id"] ?>"><button class="btn ghost" style="margin:0;padding:8px 14px" name="action" value="cancel"><?= t("Отменить", "Cancel") ?></button></form>
    <?php endif; ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>

<h2><?= t("Работы", "Artworks") ?></h2>
<div class="box"><table>
  <?php foreach ($ART_WORKS as $code => $w): $code = (string)$code; $s = $w["usd"] === null ? "not_for_sale" : ($statuses[$code] ?? "available"); ?>
  <tr><td>[<?= e($code) ?>]</td><td><?= e(art_title($code)) ?></td><td><?= $w["usd"] === null ? t("цена по запросу", "price on request") : "$" . art_money($w["usd"]) ?></td><td><?php if ($w["usd"] !== null): ?><span class="badge <?= e($s) ?>"><?= e(art_status_label($s)) ?></span><?php endif; ?></td></tr>
  <?php endforeach; ?>
</table></div>
<?php art_foot();
