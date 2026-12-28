<?php
// ===========================================
// Art Museum Sisters Asset · De Maison Art Unique
// Sale of Aiganym Aset's original artworks (aiganym.html).
//
// Flow: collector creates an account → presses "Buy" → the work is
// reserved for 72 hours → collector transfers the amount (Kaspi / any
// Kazakhstan bank, by phone number), names the bank and uploads the
// receipt → editor confirms in art-admin.php → the work becomes "Sold".
// ===========================================

require_once __DIR__ . "/config.php";

const ART_RESERVE_HOURS = 72;

// Prices in USD. null = not offered for sale ("price on request").
$ART_WORKS = [
    "01" => ["en" => "The Fragments of Eden",            "ru" => "Фрагменты Эдема",              "col" => "Altered Silences",   "usd" => 2000],
    "02" => ["en" => "Distorted Consciousness",          "ru" => "Искажённое сознание",          "col" => "Altered Silences",   "usd" => 1800],
    "03" => ["en" => "Behind the Gaze",                  "ru" => "За взглядом",                  "col" => "Cosmic Silences",    "usd" => 2200],
    "04" => ["en" => "The Universe Through an Eye",      "ru" => "Вселенная сквозь глаз",        "col" => "Cosmic Silences",    "usd" => null],
    "05" => ["en" => "The Anatomy of Sight",             "ru" => "Анатомия зрения",              "col" => "Cosmic Silences",    "usd" => 800],
    "06" => ["en" => "The Serpent of Perception",        "ru" => "Змей восприятия",              "col" => "Cosmic Silences",    "usd" => null],
    "07" => ["en" => "Future",                           "ru" => "Будущее",                      "col" => "Cosmic Silences",    "usd" => 1500],
    "08" => ["en" => "The Architecture of Consciousness","ru" => "Архитектура сознания",         "col" => "Cosmic Silences",    "usd" => null],
    "09" => ["en" => "Before Knowledge",                 "ru" => "До познания",                  "col" => "Cosmic Silences",    "usd" => null],
    "10" => ["en" => "The Distance Between Us",          "ru" => "Расстояние между нами",        "col" => "Dissonant Silences", "usd" => 1200],
    "11" => ["en" => "Fragile Connection",               "ru" => "Хрупкая связь",                "col" => "Dissonant Silences", "usd" => 1200],
    "12" => ["en" => "Fragments of Presence",            "ru" => "Фрагменты присутствия",        "col" => "Dissonant Silences", "usd" => 1200],
    "13" => ["en" => "Geometry of Chaos",                "ru" => "Геометрия хаоса",              "col" => "Dissonant Silences", "usd" => 1500],
    "14" => ["en" => "The Space Between Colours",        "ru" => "Пространство между цветами",   "col" => "Chromatic Silences", "usd" => 1600],
    "15" => ["en" => "Blindfold Chess",                  "ru" => "Шахматы вслепую",              "col" => "Chromatic Silences", "usd" => 2000],
    "16" => ["en" => "Three Blue Tears",                 "ru" => "Три синие слезы",              "col" => "Chromatic Silences", "usd" => null],
    "17" => ["en" => "The Weight of Their Gaze",         "ru" => "Тяжесть их взглядов",           "col" => "Chromatic Silences", "usd" => 1400],
    "18" => ["en" => "Solar Arc",                        "ru" => "Солнечная дуга",               "col" => "Chromatic Silences", "usd" => 1500],
    "19" => ["en" => "The Green Hour",                   "ru" => "The Green Hour",                  "col" => "Chromatic Silences", "usd" => null],
];

$ART_BANKS = [
    "Kaspi Bank", "Halyk Bank", "Freedom Bank", "Jusan Bank", "ForteBank",
    "Bank CenterCredit", "Home Credit Bank", "Eurasian Bank", "Bank RBK",
    "Другой банк Казахстана / Other Kazakhstan bank",
    "Иностранный банк / Foreign bank",
];

function art_setting($key, $default)
{
    global $settings;
    return $settings[$key] ?? $default;
}

function art_rate()  { return (int)art_setting("art_kzt_rate", 500); }
function art_phone() { return (string)art_setting("art_payment_phone", "+7 771 413 24 50"); }
function art_kzt($usd) { return (int)$usd * art_rate(); }

function art_money($n) { return number_format((int)$n, 0, ".", " "); }

// ---------- language ----------
function art_lang()
{
    static $lang = null;
    if ($lang !== null) return $lang;
    $lang = $_GET["lang"] ?? ($_COOKIE["art_lang"] ?? "ru");
    $lang = $lang === "en" ? "en" : "ru";
    if (isset($_GET["lang"]) && !headers_sent()) {
        setcookie("art_lang", $lang, ["expires" => time() + 86400 * 365, "path" => "/", "samesite" => "Lax"]);
    }
    return $lang;
}

function t($ru, $en) { return art_lang() === "en" ? $en : $ru; }

function art_title($code)
{
    global $ART_WORKS;
    return $ART_WORKS[$code][art_lang()] ?? $code;
}

// ---------- database ----------
function art_setup()
{
    global $conn, $ART_WORKS;
    static $done = false;
    if ($done) return;
    $done = true;

    $conn->query("CREATE TABLE IF NOT EXISTS art_clients (
        id INT AUTO_INCREMENT PRIMARY KEY,
        fullname VARCHAR(150) NOT NULL,
        email VARCHAR(150) NOT NULL UNIQUE,
        phone VARCHAR(40) NOT NULL DEFAULT '',
        country VARCHAR(100) NOT NULL DEFAULT '',
        password VARCHAR(255) NOT NULL,
        created_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $conn->query("CREATE TABLE IF NOT EXISTS art_works (
        code CHAR(2) PRIMARY KEY,
        status ENUM('available','reserved','sold') NOT NULL DEFAULT 'available'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    // status: reserved (waiting for transfer) → awaiting (receipt sent) → sold | cancelled
    $conn->query("CREATE TABLE IF NOT EXISTS art_orders (
        id INT AUTO_INCREMENT PRIMARY KEY,
        client_id INT NOT NULL,
        work_code CHAR(2) NOT NULL,
        price_usd INT NOT NULL,
        amount_kzt INT NOT NULL,
        bank VARCHAR(80) NOT NULL DEFAULT '',
        payer_name VARCHAR(150) NOT NULL DEFAULT '',
        receipt_file VARCHAR(255) NULL,
        status ENUM('reserved','awaiting','sold','cancelled') NOT NULL DEFAULT 'reserved',
        created_at DATETIME NOT NULL,
        paid_at DATETIME NULL,
        INDEX (client_id), INDEX (work_code),
        FOREIGN KEY (client_id) REFERENCES art_clients(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $stmt = $conn->prepare("INSERT IGNORE INTO art_works (code) VALUES (?)");
    foreach (array_keys($ART_WORKS) as $code) {
        $code = (string)$code;
        $stmt->bind_param("s", $code);
        $stmt->execute();
    }

    art_release_expired();
}

// Reservations without a receipt are released after ART_RESERVE_HOURS.
function art_release_expired()
{
    global $conn;
    $limit = date("Y-m-d H:i:s", time() - ART_RESERVE_HOURS * 3600);
    $stmt = $conn->prepare("SELECT id, work_code FROM art_orders WHERE status = 'reserved' AND created_at < ?");
    $stmt->bind_param("s", $limit);
    $stmt->execute();
    foreach ($stmt->get_result()->fetch_all(MYSQLI_ASSOC) as $o) {
        art_cancel_order((int)$o["id"]);
    }
}

function art_cancel_order($id)
{
    global $conn;
    $conn->begin_transaction();
    $stmt = $conn->prepare("SELECT work_code, status FROM art_orders WHERE id = ? FOR UPDATE");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $o = $stmt->get_result()->fetch_assoc();
    if ($o && in_array($o["status"], ["reserved", "awaiting"], true)) {
        $u = $conn->prepare("UPDATE art_orders SET status = 'cancelled' WHERE id = ?");
        $u->bind_param("i", $id);
        $u->execute();
        $w = $conn->prepare("UPDATE art_works SET status = 'available' WHERE code = ? AND status = 'reserved'");
        $w->bind_param("s", $o["work_code"]);
        $w->execute();
    }
    $conn->commit();
}

function art_statuses()
{
    global $conn;
    $out = [];
    foreach ($conn->query("SELECT code, status FROM art_works")->fetch_all(MYSQLI_ASSOC) as $r) {
        $out[$r["code"]] = $r["status"];
    }
    return $out;
}

// ---------- collector session ----------
function art_client()
{
    global $conn;
    if (empty($_SESSION["art_client_id"])) return null;
    $stmt = $conn->prepare("SELECT * FROM art_clients WHERE id = ?");
    $stmt->bind_param("i", $_SESSION["art_client_id"]);
    $stmt->execute();
    return $stmt->get_result()->fetch_assoc() ?: null;
}

function art_csrf()
{
    if (empty($_SESSION["art_csrf"])) $_SESSION["art_csrf"] = bin2hex(random_bytes(16));
    return $_SESSION["art_csrf"];
}

function art_check_csrf()
{
    if (!hash_equals(art_csrf(), (string)($_POST["csrf"] ?? ""))) {
        http_response_code(400);
        die("Bad request");
    }
}

function art_status_label($status)
{
    $l = [
        "available" => t("Доступна", "Available"),
        "reserved"  => t("Забронирована", "Reserved"),
        "awaiting"  => t("Оплата проверяется", "Payment being verified"),
        "sold"      => t("Продано", "Sold"),
        "cancelled" => t("Отменено", "Cancelled"),
    ];
    return $l[$status] ?? $status;
}

// ---------- page frame ----------
function art_head($title)
{
    $lang = art_lang();
    $self = strtok($_SERVER["REQUEST_URI"] ?? "", "?");
    $q = $_GET; unset($q["lang"]);
    $qs = http_build_query($q);
    $link = function ($l) use ($self, $qs) { return e($self . "?" . ($qs ? $qs . "&" : "") . "lang=" . $l); };
    ?><!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex">
<title><?= e($title) ?> · De Maison Art Unique</title>
<link href="https://fonts.googleapis.com/css2?family=Archivo+Narrow:wght@400;500;600&family=Inter:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
  :root{--bg:#050505;--ink:#f3f1ec;--muted:#8d8a84;--line:rgba(243,241,236,.14);--bronze:#b8743a;--amber:#d9822b;--ok:#6fbf73;--bad:#e06c5a}
  *{box-sizing:border-box}
  body{margin:0;background:var(--bg);color:var(--ink);font:300 15px/1.6 Inter,"Helvetica Neue",Arial,sans-serif}
  a{color:inherit}
  .wrap{max-width:860px;margin:0 auto;padding:0 22px}
  .cap{font:500 11px/1.3 "Archivo Narrow",Inter,sans-serif;letter-spacing:.14em;text-transform:uppercase}
  .top{border-bottom:1px solid var(--line)}
  .top .wrap{display:flex;justify-content:space-between;align-items:center;height:62px;gap:12px}
  .top a{text-decoration:none}
  .top nav{display:flex;gap:16px;align-items:center}
  .brand b{display:block;font:600 15px "Archivo Narrow",sans-serif;letter-spacing:.12em;text-transform:uppercase}
  .brand span{color:var(--muted)}
  h1{font:500 clamp(28px,5vw,44px)/1.1 "Archivo Narrow",sans-serif;letter-spacing:.02em;text-transform:uppercase;margin:38px 0 8px}
  h2{font:500 20px "Archivo Narrow",sans-serif;letter-spacing:.06em;text-transform:uppercase;margin:30px 0 12px}
  .muted{color:var(--muted)}
  .box{border:1px solid var(--line);border-radius:14px;padding:20px;margin:16px 0;background:rgba(243,241,236,.02)}
  label{display:block;margin:12px 0 4px;font-size:13px;color:var(--muted)}
  input,select{width:100%;padding:11px 12px;border-radius:10px;border:1px solid var(--line);background:#0d0d0d;color:var(--ink);font:inherit}
  .btn{display:inline-block;border:0;cursor:pointer;background:var(--ink);color:#000;font:600 13px "Archivo Narrow",sans-serif;letter-spacing:.1em;text-transform:uppercase;border-radius:999px;padding:12px 24px;text-decoration:none;margin-top:16px}
  .btn.ghost{background:transparent;color:var(--ink);border:1px solid var(--line)}
  .btn.bronze{background:var(--bronze);color:#fff}
  .msg{padding:12px 14px;border-radius:10px;margin:14px 0;border:1px solid var(--line)}
  .msg.err{border-color:var(--bad);color:#ffb4a8}
  .msg.ok{border-color:var(--ok);color:#bfe7c1}
  .grid2{display:grid;grid-template-columns:1fr 1fr;gap:18px}
  @media (max-width:700px){.grid2{grid-template-columns:1fr}}
  .work{display:grid;grid-template-columns:200px 1fr;gap:20px;align-items:start}
  .work img{width:100%;border-radius:10px}
  @media (max-width:600px){.work{grid-template-columns:1fr}}
  .price{font:500 28px "Archivo Narrow",sans-serif}
  .badge{display:inline-block;padding:3px 10px;border-radius:999px;border:1px solid var(--line);font-size:12px}
  .badge.sold{border-color:var(--bad);color:#ffb4a8}.badge.reserved,.badge.awaiting{border-color:var(--amber);color:#ffc98f}.badge.available{border-color:var(--ok);color:#bfe7c1}
  table{width:100%;border-collapse:collapse;font-size:14px}
  td,th{padding:10px 8px;border-bottom:1px solid var(--line);text-align:left;vertical-align:top}
  .pay{font-size:22px;font-weight:500;letter-spacing:.03em}
  footer{border-top:1px solid var(--line);margin-top:50px;padding:22px 0;color:var(--muted)}
</style>
</head>
<body>
<header class="top"><div class="wrap">
  <a class="brand" href="aiganym.html#works"><b>De Maison Art Unique</b><span class="cap">Art Museum Sisters Asset</span></a>
  <nav class="cap">
    <a href="art-account.php"><?= t("кабинет", "my account") ?></a>
    <a href="<?= $link("ru") ?>"<?= $lang === "ru" ? ' style="color:var(--amber)"' : "" ?>>RU</a>
    <a href="<?= $link("en") ?>"<?= $lang === "en" ? ' style="color:var(--amber)"' : "" ?>>EN</a>
  </nav>
</div></header>
<main class="wrap">
<?php
}

function art_foot()
{
    ?>
</main>
<footer><div class="wrap cap">© 2026 Art Museum Sisters Asset · De Maison Art Unique · <a href="aiganym.html">Aiganym Aset</a></div></footer>
</body>
</html>
<?php
}

art_lang();
art_setup();
