<?php
// Collector account: register, sign in, list of my purchases, sign out.
require_once __DIR__ . "/art_lib.php";

$error = "";
$next = (string)($_GET["next"] ?? $_POST["next"] ?? "");
if (!preg_match('/^art-order\.php\?work=\d{2}$/', $next)) $next = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    art_check_csrf();
    $action = $_POST["action"] ?? "";

    if ($action === "logout") {
        unset($_SESSION["art_client_id"]);
        redirect("art-account.php");
    }

    $email = strtolower(trim((string)($_POST["email"] ?? "")));
    $password = (string)($_POST["password"] ?? "");

    if ($action === "register") {
        $name = trim((string)($_POST["fullname"] ?? ""));
        $phone = trim((string)($_POST["phone"] ?? ""));
        $country = trim((string)($_POST["country"] ?? ""));

        if ($name === "" || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            $error = t("Заполните имя, email и пароль (не короче 6 символов).", "Enter your name, email and a password of at least 6 characters.");
        } else {
            $stmt = $conn->prepare("SELECT id FROM art_clients WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            if ($stmt->get_result()->fetch_assoc()) {
                $error = t("Этот email уже зарегистрирован — войдите.", "This email is already registered — please sign in.");
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $now = date("Y-m-d H:i:s");
                $name = mb_substr($name, 0, 150); $phone = mb_substr($phone, 0, 40); $country = mb_substr($country, 0, 100);
                $stmt = $conn->prepare("INSERT INTO art_clients (fullname, email, phone, country, password, created_at) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->bind_param("ssssss", $name, $email, $phone, $country, $hash, $now);
                $stmt->execute();
                session_regenerate_id(true);
                $_SESSION["art_client_id"] = $conn->insert_id;
                redirect($next !== "" ? $next : "art-account.php");
            }
        }
    }

    if ($action === "login") {
        $stmt = $conn->prepare("SELECT id, password FROM art_clients WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if ($row && password_verify($password, $row["password"])) {
            session_regenerate_id(true);
            $_SESSION["art_client_id"] = (int)$row["id"];
            redirect($next !== "" ? $next : "art-account.php");
        }
        $error = t("Неверный email или пароль.", "Wrong email or password.");
    }
}

$client = art_client();
art_head(t("Кабинет коллекционера", "Collector account"));
?>

<?php if (!$client): ?>
  <h1><?= t("Кабинет коллекционера", "Collector account") ?></h1>
  <p class="muted"><?= t("Создайте аккаунт, чтобы купить оригинал и видеть статус своих покупок.", "Create an account to buy an original and follow the status of your purchases.") ?></p>
  <?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
  <div class="grid2">
    <form class="box" method="post">
      <h2><?= t("Вход", "Sign in") ?></h2>
      <input type="hidden" name="csrf" value="<?= e(art_csrf()) ?>"><input type="hidden" name="action" value="login"><input type="hidden" name="next" value="<?= e($next) ?>">
      <label>Email</label><input type="email" name="email" required autocomplete="email">
      <label><?= t("Пароль", "Password") ?></label><input type="password" name="password" required autocomplete="current-password">
      <button class="btn" type="submit"><?= t("Войти", "Sign in") ?></button>
    </form>
    <form class="box" method="post">
      <h2><?= t("Регистрация", "Create account") ?></h2>
      <input type="hidden" name="csrf" value="<?= e(art_csrf()) ?>"><input type="hidden" name="action" value="register"><input type="hidden" name="next" value="<?= e($next) ?>">
      <label><?= t("Имя и фамилия", "Full name") ?></label><input name="fullname" required maxlength="150" autocomplete="name">
      <label>Email</label><input type="email" name="email" required autocomplete="email">
      <label><?= t("Телефон", "Phone") ?></label><input name="phone" maxlength="40" autocomplete="tel">
      <label><?= t("Страна", "Country") ?></label><input name="country" maxlength="100" autocomplete="country-name">
      <label><?= t("Пароль (от 6 символов)", "Password (6+ characters)") ?></label><input type="password" name="password" required minlength="6" autocomplete="new-password">
      <button class="btn bronze" type="submit"><?= t("Создать аккаунт", "Create account") ?></button>
    </form>
  </div>

<?php else:
  $stmt = $conn->prepare("SELECT * FROM art_orders WHERE client_id = ? ORDER BY id DESC");
  $stmt->bind_param("i", $client["id"]);
  $stmt->execute();
  $orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
?>
  <h1><?= e($client["fullname"]) ?></h1>
  <p class="muted"><?= e($client["email"]) ?><?= $client["country"] !== "" ? " · " . e($client["country"]) : "" ?></p>

  <h2><?= t("Мои покупки", "My purchases") ?></h2>
  <?php if (!$orders): ?>
    <div class="box muted"><?= t("Пока нет покупок.", "No purchases yet.") ?> <a href="aiganym.html#works"><?= t("Смотреть работы →", "View artworks →") ?></a></div>
  <?php else: ?>
    <div class="box"><table>
      <tr><th>№</th><th><?= t("Работа", "Artwork") ?></th><th><?= t("Сумма", "Amount") ?></th><th><?= t("Статус", "Status") ?></th><th></th></tr>
      <?php foreach ($orders as $o): ?>
      <tr>
        <td><?= (int)$o["id"] ?></td>
        <td><?= e(art_title($o["work_code"])) ?></td>
        <td>$<?= art_money($o["price_usd"]) ?><br><span class="muted"><?= art_money($o["amount_kzt"]) ?> ₸</span></td>
        <td><span class="badge <?= e($o["status"]) ?>"><?= e(art_status_label($o["status"])) ?></span></td>
        <td><?php if ($o["status"] === "reserved"): ?><a class="btn" style="margin:0;padding:8px 16px" href="art-order.php?id=<?= (int)$o["id"] ?>"><?= t("Оплатить", "Pay") ?></a><?php else: ?><a href="art-order.php?id=<?= (int)$o["id"] ?>"><?= t("Открыть", "Open") ?></a><?php endif; ?></td>
      </tr>
      <?php endforeach; ?>
    </table></div>
  <?php endif; ?>

  <form method="post"><input type="hidden" name="csrf" value="<?= e(art_csrf()) ?>"><input type="hidden" name="action" value="logout"><button class="btn ghost" type="submit"><?= t("Выйти", "Sign out") ?></button></form>
<?php endif; ?>

<?php art_foot();
