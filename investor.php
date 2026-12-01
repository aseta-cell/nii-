<?php

// Investor Room: confidential documents (signatures, seals, partners' details) for logged-in
// editors and special-access accounts only. The files are NOT in the public git repository:
// they live outside the web root, in /var/www/nii-private/ (next to the site folder), so Nginx
// never serves them directly — only this page does, after checking the account.

require_once "config.php";

require_login();

const INVESTOR_MAX_MB = 20;

$investor_dir = dirname(__DIR__) . "/nii-private/";

header("X-Robots-Tag: noindex, nofollow");
header("Cache-Control: private, no-store");
header("Referrer-Policy: no-referrer");
header("X-Frame-Options: SAMEORIGIN");

$stmt = $conn->prepare("SELECT role, free_access FROM users WHERE id = ?");
$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();
$me = $stmt->get_result()->fetch_assoc();
$editor = ($me["role"] ?? "") === "editor";

if (!$me || (!$editor && empty($me["free_access"]))) {
    http_response_code(403);
    die('<!DOCTYPE html><meta charset="utf-8"><title>403</title><p style="font:16px system-ui;padding:40px">Нет доступа. Investor Room открыт только редакторам и особым аккаунтам. <a href="dashboard.php">← Кабинет</a></p>');
}

// Documents: "name" => file in the private folder (name: a-z, 0-9, dashes)
function investor_docs($dir)
{
    $docs = [];
    foreach (glob($dir . "*.html") ?: [] as $path) {
        $name = basename($path, ".html");
        if (preg_match('/^[a-z0-9-]{1,60}$/', $name)) {
            $docs[$name] = ["path" => $path, "size" => filesize($path), "time" => filemtime($path)];
        }
    }
    ksort($docs);
    return $docs;
}

$docs = investor_docs($investor_dir);
$message = "";

// ----- open or download one document -----
$doc = (string)($_GET["doc"] ?? "");
if ($doc !== "") {
    if (!isset($docs[$doc])) {
        http_response_code(404);
        die('<!DOCTYPE html><meta charset="utf-8"><p style="font:16px system-ui;padding:40px">Документ не найден. <a href="investor.php">← Investor Room</a></p>');
    }
    header("Content-Type: text/html; charset=UTF-8");
    header("Content-Length: " . $docs[$doc]["size"]);
    if (isset($_GET["download"])) {
        header('Content-Disposition: attachment; filename="' . $doc . '.html"');
    }
    readfile($docs[$doc]["path"]);
    exit;
}

// ----- editors: upload or delete -----
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    check_csrf();

    if (!$editor) {
        http_response_code(403);
        die("Only editors can change the Investor Room.");
    }

    if (($_POST["act"] ?? "") === "delete") {
        $name = (string)($_POST["doc"] ?? "");
        if (isset($docs[$name])) {
            unlink($docs[$name]["path"]);
        }
        redirect("investor.php");
    }

    $file = $_FILES["doc_file"] ?? null;
    $name = trim(preg_replace('/[^a-z0-9]+/', "-", strtolower(pathinfo((string)($file["name"] ?? ""), PATHINFO_FILENAME))), "-");
    $name = substr($name, 0, 60) ?: "document";

    if (!is_dir($investor_dir) || !is_writable($investor_dir)) {
        $message = "Папка для закрытых документов ещё не создана на сервере — см. инструкцию ниже.";
    } elseif (!$file || $file["error"] !== UPLOAD_ERR_OK) {
        $message = "Файл не загрузился (код " . (int)($file["error"] ?? -1) . "). Возможно, он больше лимита сервера.";
    } elseif (strtolower(pathinfo($file["name"], PATHINFO_EXTENSION)) !== "html" || $file["size"] > INVESTOR_MAX_MB * 1024 * 1024) {
        $message = "Нужен файл .html до " . INVESTOR_MAX_MB . " МБ.";
    } elseif (!move_uploaded_file($file["tmp_name"], $investor_dir . $name . ".html")) {
        $message = "Не удалось сохранить файл.";
    } else {
        redirect("investor.php");
    }
}

$dir_ready = is_dir($investor_dir);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Investor Room · <?= e($site_name ?? "NII") ?></title>
<style>
  body{margin:0;font:16px/1.55 Inter,system-ui,-apple-system,sans-serif;color:#0f172a;background:#f1f5f9}
  .wrap{max-width:900px;margin:0 auto;padding:32px 16px}
  a{color:#1d4ed8}
  h1{font-size:30px;margin:12px 0 4px}
  .warn{background:#fef3c7;border:1px solid #fcd34d;border-radius:12px;padding:12px 16px;margin:16px 0}
  .card{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px;margin:12px 0}
  .doc{display:flex;flex-wrap:wrap;align-items:center;gap:12px}
  .doc b{flex:1 1 240px;font-size:17px}
  .muted{color:#64748b;font-size:14px}
  .btn{display:inline-block;background:#0f172a;color:#fff;text-decoration:none;border:0;border-radius:10px;padding:10px 16px;font:600 15px system-ui;cursor:pointer}
  .btn.light{background:#e2e8f0;color:#0f172a}
  .btn.red{background:#fee2e2;color:#b91c1c}
  code{background:#e2e8f0;border-radius:6px;padding:2px 6px;font-size:14px;word-break:break-all}
  pre{background:#0f172a;color:#e2e8f0;border-radius:10px;padding:12px;overflow-x:auto;font-size:13px}
</style>
</head>
<body>
<div class="wrap">
  <a href="dashboard.php">← Кабинет</a>
  <h1>🔒 Investor Room</h1>
  <p class="muted">Закрытые материалы для инвесторов и партнёров. Видят только редакторы и особые аккаунты; поисковики страницу не индексируют.</p>

  <div class="warn">⚠️ Документы содержат подписи, печати и реквизиты партнёров. Не пересылайте и не публикуйте их без согласования с этими компаниями.</div>

  <?php if ($message): ?><div class="card" style="border-color:#fca5a5;background:#fef2f2"><?= e($message) ?></div><?php endif; ?>

  <?php if (!$docs): ?>
    <div class="card">Пока нет документов.</div>
  <?php endif; ?>
  <?php foreach ($docs as $name => $d): ?>
    <div class="card doc">
      <b><?= e($name) ?></b>
      <span class="muted"><?= round($d["size"] / 1048576, 1) ?> МБ · <?= e(date("d.m.Y H:i", $d["time"])) ?></span>
      <a class="btn" href="investor.php?doc=<?= e($name) ?>" target="_blank" rel="noopener">Открыть</a>
      <a class="btn light" href="investor.php?doc=<?= e($name) ?>&amp;download=1">Скачать</a>
      <?php if ($editor): ?>
        <form method="POST" onsubmit="return confirm('Удалить документ?')" style="margin:0">
          <?= csrf_field() ?><input type="hidden" name="act" value="delete"><input type="hidden" name="doc" value="<?= e($name) ?>">
          <button class="btn red">Удалить</button>
        </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>

  <?php if ($editor): ?>
    <div class="card">
      <h2 style="margin-top:0;font-size:19px">Добавить документ (.html до <?= INVESTOR_MAX_MB ?> МБ)</h2>
      <?php if ($dir_ready): ?>
        <form method="POST" enctype="multipart/form-data">
          <?= csrf_field() ?>
          <input type="file" name="doc_file" accept=".html,text/html" required>
          <button class="btn">Загрузить</button>
        </form>
      <?php else: ?>
        <p>Один раз создайте на сервере закрытую папку (вне папки сайта, поэтому её нельзя открыть по ссылке):</p>
        <pre>ssh root@89.126.192.248
mkdir -p /var/www/nii-private
chown www-data:www-data /var/www/nii-private
chmod 750 /var/www/nii-private</pre>
        <p class="muted">После этого здесь появится кнопка загрузки.</p>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
</body>
</html>
