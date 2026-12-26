<?php
// MASHSTROY Smart Conveyor on the website.
// Same data format and the same AI diagnostics rules as the
// MASHSTROY AI Control app (repo Mashstroy-hard, Diagnostics.swift).
//
// POST (from the ESP32 Main Controller), header X-Device-Token: <conveyor_token>
//   {"machine": "MS-CNV-0001", "state": "RUNNING", "trip_reason": null,
//    "speed_setpoint": 1.2, "cycles": 140, "uptime_s": 5400,
//    "snapshot": {"beltSpeed": 1.18, "current": 3.3, "voltage": 24.1, "load": 31,
//                 "airPressure": 5.1, "motorTemperature": 52, "bearing1Temperature": 41,
//                 "bearing2Temperature": 43, "vibration": 2.4, "beltOffset": 2,
//                 "throughput": 640, "motorRPM": 1120, "fan1": 1, "fan2": 1, "fan3": 1,
//                 "airCushion": 1}}
// GET  (from mashstroy.html): last state, history for charts, diagnoses, component health.
require_once __DIR__ . "/config.php";
header("Content-Type: application/json; charset=UTF-8");
header("Cache-Control: no-store");

// Normal ranges come from conveyor-profile.php (edit them there).
$P = require __DIR__ . "/conveyor-profile.php";
define("TYPICAL_CURRENT", (float)$P["current_typ"]);
define("TYPICAL_VIBRATION", (float)$P["vib_typ"]);
define("TYPICAL_AIR", (float)$P["air_typ"]);
define("MAX_CURRENT", (float)$P["current_max"]);
define("MIN_AIR", (float)$P["air_min"]);
define("MAX_MOTOR_T", (float)$P["motor_t_max"]);
define("MAX_BEARING_T", (float)$P["bearing_t_max"]);
define("MAX_VIBRATION", (float)$P["vib_max"]);
define("MAX_OFFSET", (float)$P["offset_max"]);
define("MAX_LOAD", (float)$P["load_max"]);
$CTRL = $P["controller"] ?? "ПЛК";

// key => [title, unit, min, max, digits]; tiles are shown only for keys the controller sends.
$METRICS = [
    "beltSpeed"           => ["Скорость ленты",               "м/с",    $P["speed_min"], $P["speed_max"], 2],
    "motorRPM"            => ["Обороты двигателя",            "об/мин", null, null, 0],
    "current"             => ["Ток двигателя",                "А",      0, MAX_CURRENT, 1],
    "voltage"             => ["Напряжение двигателя",         "В",      $P["voltage_min"], $P["voltage_max"], 0],
    "power"               => ["Мощность",                     "Вт",     null, null, 0],
    "load"                => ["Нагрузка на ленту",            "кг",     0, MAX_LOAD, 0],
    "airPressure"         => ["Давление подушки (начало)",    "кПа",    MIN_AIR, $P["air_max"], 2],
    "airPressure2"        => ["Давление подушки (конец)",     "кПа",    MIN_AIR, $P["air_max"], 2],
    "motorTemperature"    => ["Темп. двигателя",              "°C",     0, MAX_MOTOR_T, 0],
    "bearing1Temperature" => ["Подшипник 1 (привод)",         "°C",     0, MAX_BEARING_T, 0],
    "bearing2Temperature" => ["Подшипник 2 (привод)",         "°C",     0, MAX_BEARING_T, 0],
    "bearing3Temperature" => ["Подшипник 3 (натяжной)",       "°C",     0, MAX_BEARING_T, 0],
    "bearing4Temperature" => ["Подшипник 4 (натяжной)",       "°C",     0, MAX_BEARING_T, 0],
    "vibration"           => ["Вибрация (приводной барабан)", "мм/с",   0, MAX_VIBRATION, 2],
    "vibration2"          => ["Вибрация (натяжной барабан)",  "мм/с",   0, MAX_VIBRATION, 2],
    "beltOffset"          => ["Сход ленты",                   "мм",     -MAX_OFFSET, MAX_OFFSET, 0],
    "throughput"          => ["Производительность",           "кг/ч",   null, null, 0],
];
const STATES = ["RUNNING", "PAUSED", "STOPPED", "WARNING", "FAULT", "EMERGENCY", "OFFLINE"];
const STATE_TITLE = ["RUNNING" => "Работает", "PAUSED" => "Пауза", "STOPPED" => "Остановлен", "WARNING" => "Предупреждение",
                     "FAULT" => "Авария", "EMERGENCY" => "Аварийный стоп", "OFFLINE" => "Нет связи"];

$conn->query("
    CREATE TABLE IF NOT EXISTS conveyor_snapshots (
        id BIGINT AUTO_INCREMENT PRIMARY KEY,
        machine VARCHAR(64) NOT NULL,
        data TEXT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX (machine, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

function out($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

// ---------- receive a snapshot from the controller ----------
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $token = (string)($settings["conveyor_token"] ?? "");
    if ($token === "" || !hash_equals($token, (string)($_SERVER["HTTP_X_DEVICE_TOKEN"] ?? ""))) {
        out(["ok" => false, "error" => "bad token"], 403);
    }
    $in = json_decode(file_get_contents("php://input"), true);
    if (!is_array($in)) out(["ok" => false, "error" => "bad json"], 400);

    $machine = substr(preg_replace('/[^A-Za-z0-9_-]/', "", (string)($in["machine"] ?? "MS-CNV-0001")), 0, 64) ?: "MS-CNV-0001";
    $snap = [];
    foreach ((array)($in["snapshot"] ?? []) as $k => $v) {
        if (preg_match('/^[A-Za-z0-9]{1,32}$/', (string)$k) && is_numeric($v) && is_finite((float)$v)) $snap[$k] = (float)$v;
        if (count($snap) >= 40) break;
    }
    if (!isset($snap["power"]) && isset($snap["current"], $snap["voltage"])) $snap["power"] = $snap["current"] * $snap["voltage"];
    $state = strtoupper((string)($in["state"] ?? "RUNNING"));
    $row = [
        "state" => in_array($state, STATES, true) ? $state : "RUNNING",
        "trip_reason" => isset($in["trip_reason"]) ? mb_substr((string)$in["trip_reason"], 0, 120) : null,
        "speed_setpoint" => is_numeric($in["speed_setpoint"] ?? null) ? (float)$in["speed_setpoint"] : null,
        "cycles" => (int)($in["cycles"] ?? 0),
        "uptime_s" => (int)($in["uptime_s"] ?? 0),
        "snapshot" => $snap,
    ];
    $json = json_encode($row);
    $now = date("Y-m-d H:i:s"); // PHP time zone, same as used when reading
    $stmt = $conn->prepare("INSERT INTO conveyor_snapshots (machine, data, created_at) VALUES (?, ?, ?)");
    $stmt->bind_param("sss", $machine, $json, $now);
    $stmt->execute();
    if (mt_rand(1, 200) === 1) {
        $old = date("Y-m-d H:i:s", time() - 30 * 86400);
        $conn->query("DELETE FROM conveyor_snapshots WHERE created_at < '$old'");
    }
    out(["ok" => true]);
}

// ---------- read: state + history + diagnostics ----------
$machine = preg_replace('/[^A-Za-z0-9_-]/', "", (string)($_GET["machine"] ?? "MS-CNV-0001")) ?: "MS-CNV-0001";
$stmt = $conn->prepare("SELECT data, created_at FROM conveyor_snapshots WHERE machine = ? ORDER BY id DESC LIMIT 120");
$stmt->bind_param("s", $machine);
$stmt->execute();
$rows = array_reverse($stmt->get_result()->fetch_all(MYSQLI_ASSOC));

if (!$rows) out(["machine" => $machine, "last_at" => null]);

// Same fields as ConveyorTelemetry in the app.
$H = array_map(function ($r) {
    $d = json_decode($r["data"], true) ?: [];
    $s = $d["snapshot"] ?? [];
    return [
        "ts" => strtotime($r["created_at"]),
        "state" => $d["state"] ?? "RUNNING",
        "trip" => $d["trip_reason"] ?? null,
        "set" => $d["speed_setpoint"] ?? ($s["beltSpeed"] ?? 0),
        "cycles" => $d["cycles"] ?? 0,
        "uptime" => $d["uptime_s"] ?? 0,
        "s" => $s,
        // Aggregates for the rules: worst vibration, hottest bearing of each drum, lowest cushion pressure.
        // With 4 bearings: "bearing1" = drive drum (1, 2), "bearing2" = tail drum (3, 4).
        "a" => [
            "vibration" => max(array_map("floatval", array_filter([$s["vibration"] ?? null, $s["vibration2"] ?? null], fn($x) => $x !== null)) ?: [0]),
            "bearing1Temperature" => max((float)($s["bearing1Temperature"] ?? 0), isset($s["bearing3Temperature"]) ? (float)($s["bearing2Temperature"] ?? 0) : 0),
            "bearing2Temperature" => isset($s["bearing3Temperature"])
                ? max((float)$s["bearing3Temperature"], (float)($s["bearing4Temperature"] ?? 0))
                : (float)($s["bearing2Temperature"] ?? 0),
            "airPressure" => min(array_map("floatval", array_filter([$s["airPressure"] ?? null, $s["airPressure2"] ?? null], fn($x) => $x !== null)) ?: [0]),
        ],
        "drums" => isset($s["bearing3Temperature"]),
        "fans" => [($s["fan1"] ?? 1) != 0, ($s["fan2"] ?? 1) != 0, ($s["fan3"] ?? 1) != 0],
        "air" => ($s["airCushion"] ?? 1) != 0,
    ];
}, $rows);
$last = end($H);
$online = (time() - $last["ts"]) < 120 && $last["state"] !== "OFFLINE";
$DR = $last["drums"];
$BA = $DR ? "Подшипники приводного барабана" : "Подшипник #1";
$BB = $DR ? "Подшипники натяжного барабана" : "Подшипник #2";

function mean($a) { return $a ? array_sum($a) / count($a) : 0; }
function sd($a) { $n = count($a); if ($n < 2) return 0; $m = mean($a); return sqrt(array_sum(array_map(fn($x) => ($x - $m) ** 2, $a)) / ($n - 1)); }
function pct($x) { return round($x * 100) . "%"; }
function col($r, $k) { return array_map(fn($t) => (float)($t["a"][$k] ?? $t["s"][$k] ?? 0), $r); }
function f($v, $d) { return number_format($v, $d, ".", ""); }

$diag = [];
if (!$online) {
    $diag[] = ["risk" => "high", "component" => "Контроллер", "title" => "Нет связи с контроллером ($CTRL)",
        "evidence" => ["Последние данные: " . date("d.m.Y H:i:s", $last["ts"])],
        "cause" => "Нет сети или питания контроллера, сбой шлюза или программы", "probability" => 0.99,
        "checks" => ["Питание контроллера и шлюза", "Сетевой кабель и интернет на объекте", "Журнал ошибок контроллера"],
        "action" => "Проверить установку на месте. Защиты и аварийная остановка на самой машине работают без связи"];
}
if (in_array($last["state"], ["FAULT", "EMERGENCY"], true) && $last["trip"]) {
    $diag[] = ["risk" => "critical", "component" => "Установка",
        "title" => ($last["state"] === "EMERGENCY" ? "Аварийный стоп: " : "Локальная защита остановила конвейер: ") . $last["trip"],
        "evidence" => ["Состояние: " . $last["state"]], "cause" => $last["trip"], "probability" => 1,
        "checks" => ["Осмотреть установку до сброса", "Убедиться, что в опасной зоне нет людей", "Устранить причину и нажать Reset Fault"],
        "action" => "Не перезапускать до устранения причины"];
}

$moving = array_values(array_filter($H, fn($t) => in_array($t["state"], ["RUNNING", "WARNING"], true)));
$r = array_slice($moving, -10);
if (count($r) >= 3) {
    $vib = mean(col($r, "vibration")); $cur = mean(col($r, "current")); $speed = mean(col($r, "beltSpeed"));
    $setp = mean(array_map(fn($t) => (float)$t["set"], $r));
    $b1 = mean(col($r, "bearing1Temperature")); $b2 = mean(col($r, "bearing2Temperature"));
    $motorT = (float)($r[count($r) - 1]["s"]["motorTemperature"] ?? 0);
    $offset = mean(col($r, "beltOffset")); $load = mean(col($r, "load"));
    $vibCh = $vib / TYPICAL_VIBRATION - 1; $curCh = $cur / TYPICAL_CURRENT - 1;
    $drop = $setp > 0 ? 1 - $speed / $setp : 0;
    $trend = [];
    if ($vibCh > 0.05) $trend[] = "Вибрация ↑ " . pct($vibCh);
    if ($curCh > 0.05) $trend[] = "Ток двигателя ↑ " . pct($curCh);
    if ($drop > 0.05) $trend[] = "Скорость ленты ↓ " . pct($drop);

    $jam = $curCh > 0.4 && $drop > 0.15;
    if ($jam) {
        $diag[] = ["risk" => $drop > 0.3 ? "critical" : "high", "component" => "Лента", "title" => "Заклинивание ленты или материала",
            "evidence" => $trend, "cause" => "Застрявший материал, посторонний предмет или заедание барабана",
            "probability" => min(0.95, 0.55 + $drop + $curCh * 0.2),
            "checks" => ["Выход бункера и зона загрузки", "Натяжение ленты", "Приводной и натяжной барабаны"],
            "action" => "Остановить установку и освободить ленту"];
    }
    if ($vibCh > 0.25) {
        $two = $b2 > $b1 + 5 || ($DR && mean(array_map(fn($t) => (float)($t["s"]["vibration2"] ?? 0), $r)) > mean(array_map(fn($t) => (float)($t["s"]["vibration"] ?? 0), $r)) * 1.15);
        $hot = max($b1, $b2); $ev = $trend;
        if ($hot > MAX_BEARING_T - 15) $ev[] = ($two ? $BB : $BA) . ": " . (int)$hot . " °C";
        $high = $vib > MAX_VIBRATION * 1.4 || $hot > MAX_BEARING_T;
        $diag[] = ["risk" => $high ? "high" : "medium", "component" => $two ? $BB : $BA,
            "title" => "Возможный износ подшипника", "evidence" => $ev,
            "cause" => "Износ: " . mb_strtolower($two ? $BB : $BA) . ", перекос вала или повышенное сопротивление ленты",
            "probability" => min(0.95, 0.45 + $vibCh * 0.5 + max(0, $curCh) * 0.6 + ($hot > MAX_BEARING_T ? 0.1 : 0) - ($jam ? 0.2 : 0)),
            "checks" => ["Люфт и шум подшипника", "Смазка подшипника", "Соосность вала и барабана"],
            "action" => $high ? "Остановить установку в ближайшее окно и заменить подшипник" : "Осмотр в течение 14 моточасов"];
    }
    if ($r[count($r) - 1]["air"]) {
        $p = col($r, "airPressure"); $pm = mean($p); $ps = sd($p); $pd = 1 - $pm / TYPICAL_AIR;
        $unstable = TYPICAL_AIR * 0.04; // 0.2 kPa at 5.2 kPa in the app
        if ($pm < MIN_AIR || $ps > $unstable) {
            $ev = [];
            if ($pd > 0.03) $ev[] = "Давление ↓ " . pct($pd);
            if ($ps > $unstable) $ev[] = "Колебания давления ±" . f($ps, 2) . " кПа";
            $diag[] = ["risk" => $pm < MIN_AIR * 0.78 ? "high" : "medium", "component" => "Воздушная камера",
                "title" => $ps > $unstable ? "Нестабильное давление воздушной подушки" : "Падение давления воздушной подушки",
                "evidence" => $ev, "cause" => "Возможна утечка воздушной камеры или износ уплотнения",
                "probability" => min(0.95, 0.5 + max(0, $pd) * 1.2 + min($ps / $unstable, 2) * 0.1),
                "checks" => ["Уплотнения воздушной камеры", "Шланги и соединения", "Работа вентиляторов подушки"],
                "action" => "Проверить камеру на утечку в ближайшую остановку"];
        }
    }
    if (!$jam && $cur > MAX_CURRENT * 1.25) {
        $diag[] = ["risk" => "high", "component" => "Двигатель", "title" => "Перегрузка двигателя",
            "evidence" => array_merge($trend, ["Нагрузка: " . (int)$load . " кг"]),
            "cause" => "Перегруз материалом, повышенное сопротивление ленты или проблема привода",
            "probability" => min(0.95, 0.6 + ($cur / MAX_CURRENT - 1.25)),
            "checks" => ["Подачу материала", "Натяжение ленты", "Драйвер BTS7960 и проводку двигателя"],
            "action" => "Снизить подачу материала, при росте тока остановить установку и проверить привод"];
    }
    if ($motorT > MAX_MOTOR_T) {
        $ev = ["Температура двигателя: " . (int)$motorT . " °C"];
        foreach ($r[count($r) - 1]["fans"] as $i => $on) if (!$on) $ev[] = "Вентилятор " . ($i + 1) . " выключен";
        $diag[] = ["risk" => $motorT > MAX_MOTOR_T + 10 ? "high" : "medium", "component" => "Двигатель", "title" => "Перегрев двигателя",
            "evidence" => $ev, "cause" => "Недостаточное охлаждение, загрязнение или длительная перегрузка",
            "probability" => min(0.95, 0.6 + ($motorT - MAX_MOTOR_T) / 30),
            "checks" => ["Вентиляторы охлаждения", "Загрязнение корпуса двигателя", "Ток двигателя"],
            "action" => "Снизить нагрузку и проверить охлаждение"];
    }
    if (abs($offset) > MAX_OFFSET) {
        $side = $offset > 0 ? "правого" : "левого";
        $diag[] = ["risk" => abs($offset) > MAX_OFFSET * 1.5 ? "high" : "medium", "component" => "Лента", "title" => "Сход ленты: " . (int)abs($offset) . " мм",
            "evidence" => ["Смещение к " . ($offset > 0 ? "правому" : "левому") . " краю"],
            "cause" => "Перекос натяжного барабана или неравномерная загрузка",
            "probability" => min(0.95, 0.6 + (abs($offset) - MAX_OFFSET) / 20),
            "checks" => ["Центровку натяжного барабана", "Равномерность загрузки", "Состояние кромки ленты"],
            "action" => "Отрегулировать натяжной барабан со стороны $side края"];
    }
    if ($load > MAX_LOAD) {
        $diag[] = ["risk" => "medium", "component" => "Лента", "title" => "Перегруз ленты",
            "evidence" => ["Нагрузка: " . (int)$load . " кг (" . (int)($load / MAX_LOAD * 100) . "%)"],
            "cause" => "Слишком высокая подача из бункера", "probability" => 0.9,
            "checks" => ["Заслонку бункера", "Режим подачи"], "action" => "Уменьшить подачу материала"];
    }
}
$rank = ["critical" => 4, "high" => 3, "medium" => 2, "low" => 1];
usort($diag, fn($a, $b) => [$rank[$b["risk"]], $b["probability"]] <=> [$rank[$a["risk"]], $a["probability"]]);

// Component health (0…100), as healthScores() in the app.
function health($r, $BA, $BB)
{
    if (!$r) return [];
    $vibCh = max(0, mean(col($r, "vibration")) / TYPICAL_VIBRATION - 1);
    $curCh = max(0, mean(col($r, "current")) / TYPICAL_CURRENT - 1);
    $mt = mean(col($r, "motorTemperature")); $b1 = mean(col($r, "bearing1Temperature")); $b2 = mean(col($r, "bearing2Temperature"));
    $off = abs(mean(col($r, "beltOffset"))); $p = col($r, "airPressure");
    $pd = max(0, 1 - mean($p) / TYPICAL_AIR); $inst = sd($p) / (TYPICAL_AIR * 0.04);
    $cyc = (float)($r[count($r) - 1]["cycles"] ?? 0); $sh = $b2 > $b1 + 5 ? 0.8 : 0.5;
    $c = fn($v) => (int)round(min(100, max(0, $v)));
    return [
        "Двигатель" => $c(100 - $curCh * 80 - max(0, $mt - (MAX_MOTOR_T - 15)) * 1.2),
        $BA => $c(100 - $vibCh * 80 * (1 - $sh) - max(0, $b1 - (MAX_BEARING_T - 15)) * 1.5),
        $BB => $c(100 - $vibCh * 80 * $sh - max(0, $b2 - (MAX_BEARING_T - 15)) * 1.5),
        "Лента" => $c(100 - max(0, $off - MAX_OFFSET * 0.3) / MAX_OFFSET * 30),
        "Воздушная камера" => $c(100 - $pd * 150 - max(0, $inst - 1) * 10),
        "Актуатор пресса" => $c(100 - $cyc / 50),
    ];
}
$hl = health($r, $BA, $BB);
$hl["Контроллер"] = $online ? 100 : 0;
$vals = array_values($hl);
$overall = (int)min(mean($vals), min($vals) + 20);

$metrics = [];
foreach ($METRICS as $k => [$title, $unit, $min, $max, $digits]) {
    $hist = array_map(fn($t) => isset($t["s"][$k]) ? (float)$t["s"][$k] : null, array_slice($H, -60));
    $v = $last["s"][$k] ?? null;
    $st = $v === null ? "none" : (($min !== null && $v < $min) || ($max !== null && $v > $max) ? "out" : "ok");
    if (!in_array($last["state"], ["RUNNING", "WARNING"], true) && $st === "out" && in_array($k, ["beltSpeed", "current"], true)) $st = "ok";
    $metrics[] = ["key" => $k, "title" => $title, "unit" => $unit, "min" => $min, "max" => $max, "digits" => $digits,
                  "value" => $v, "state" => $st, "history" => $hist];
}

out([
    "machine" => $machine,
    "last_at" => date("Y-m-d H:i:s", $last["ts"]),
    "online" => $online,
    "state" => $last["state"],
    "state_title" => STATE_TITLE[$last["state"]] ?? $last["state"],
    "uptime_s" => $last["uptime"],
    "cycles" => $last["cycles"],
    "metrics" => $metrics,
    "diagnoses" => $diag,
    "health" => $hl,
    "overall_health" => $overall,
    "provisional" => !empty($P["provisional"]),
]);
