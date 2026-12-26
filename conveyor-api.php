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

// Metrics and normal ranges: NominalProfile / supabase/seed.sql of the app.
$METRICS = [
    "beltSpeed"           => ["Скорость ленты",     "м/с",    0.2,  2.0,  2],
    "motorRPM"            => ["Обороты двигателя",  "об/мин", null, null, 0],
    "current"             => ["Ток",                "А",      2.8,  3.6,  2],
    "voltage"             => ["Напряжение",         "В",      23.0, 25.0, 1],
    "power"               => ["Мощность",           "Вт",     null, null, 0],
    "load"                => ["Нагрузка на ленту",  "кг",     0,    50,   0],
    "airPressure"         => ["Давление воздуха",   "кПа",    4.5,  6.0,  2],
    "motorTemperature"    => ["Темп. двигателя",    "°C",     0,    75,   0],
    "bearing1Temperature" => ["Подшипник #1",       "°C",     0,    65,   0],
    "bearing2Temperature" => ["Подшипник #2",       "°C",     0,    65,   0],
    "vibration"           => ["Вибрация",           "мм/с",   0,    3.5,  2],
    "throughput"          => ["Производительность", "кг/ч",   null, null, 0],
];
const TYPICAL_CURRENT = 3.2;
const TYPICAL_VIBRATION = 2.3;
const TYPICAL_AIR = 5.2;
const MAX_CURRENT = 3.6;
const MIN_AIR = 4.5;
const MAX_MOTOR_T = 75.0;
const MAX_BEARING_T = 65.0;
const MAX_VIBRATION = 3.5;
const MAX_OFFSET = 10.0;
const MAX_LOAD = 50.0;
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
        "fans" => [($s["fan1"] ?? 1) != 0, ($s["fan2"] ?? 1) != 0, ($s["fan3"] ?? 1) != 0],
        "air" => ($s["airCushion"] ?? 1) != 0,
    ];
}, $rows);
$last = end($H);
$online = (time() - $last["ts"]) < 120 && $last["state"] !== "OFFLINE";

function mean($a) { return $a ? array_sum($a) / count($a) : 0; }
function sd($a) { $n = count($a); if ($n < 2) return 0; $m = mean($a); return sqrt(array_sum(array_map(fn($x) => ($x - $m) ** 2, $a)) / ($n - 1)); }
function pct($x) { return round($x * 100) . "%"; }
function col($r, $k) { return array_map(fn($t) => (float)($t["s"][$k] ?? 0), $r); }
function f($v, $d) { return number_format($v, $d, ".", ""); }

$diag = [];
if (!$online) {
    $diag[] = ["risk" => "high", "component" => "Контроллер ESP32", "title" => "Нет связи с ESP32 Main Controller",
        "evidence" => ["Последние данные: " . date("d.m.Y H:i:s", $last["ts"])],
        "cause" => "Потеря Wi-Fi, питание контроллера или зависание прошивки", "probability" => 0.99,
        "checks" => ["Питание ESP32", "Уровень сигнала Wi-Fi", "Перезагрузить контроллер"],
        "action" => "Проверить установку на месте. Локальные защиты ESP32 продолжают работать без связи"];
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
        $two = $b2 > $b1 + 5; $hot = max($b1, $b2); $ev = $trend;
        if ($hot > 50) $ev[] = ($two ? "Подшипник #2" : "Подшипник #1") . ": " . (int)$hot . " °C";
        $high = $vib > 5 || $hot > MAX_BEARING_T;
        $diag[] = ["risk" => $high ? "high" : "medium", "component" => $two ? "Подшипник #2" : "Подшипник #1",
            "title" => "Возможный износ подшипника", "evidence" => $ev,
            "cause" => "Износ " . ($two ? "подшипника #2" : "подшипника #1") . ", перекос вала или повышенное сопротивление ленты",
            "probability" => min(0.95, 0.45 + $vibCh * 0.5 + max(0, $curCh) * 0.6 + ($hot > MAX_BEARING_T ? 0.1 : 0) - ($jam ? 0.2 : 0)),
            "checks" => ["Люфт и шум подшипника", "Смазка подшипника", "Соосность вала и барабана"],
            "action" => $high ? "Остановить установку в ближайшее окно и заменить подшипник" : "Осмотр в течение 14 моточасов"];
    }
    if ($r[count($r) - 1]["air"]) {
        $p = col($r, "airPressure"); $pm = mean($p); $ps = sd($p); $pd = 1 - $pm / TYPICAL_AIR;
        if ($pm < MIN_AIR || $ps > 0.2) {
            $ev = [];
            if ($pd > 0.03) $ev[] = "Давление ↓ " . pct($pd);
            if ($ps > 0.2) $ev[] = "Колебания давления ±" . f($ps, 2) . " кПа";
            $diag[] = ["risk" => $pm < 3.5 ? "high" : "medium", "component" => "Воздушная камера",
                "title" => $ps > 0.2 ? "Нестабильное давление воздушной подушки" : "Падение давления воздушной подушки",
                "evidence" => $ev, "cause" => "Возможна утечка воздушной камеры или износ уплотнения",
                "probability" => min(0.95, 0.5 + max(0, $pd) * 1.2 + min($ps / 0.2, 2) * 0.1),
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
        $diag[] = ["risk" => $motorT > 85 ? "high" : "medium", "component" => "Двигатель", "title" => "Перегрев двигателя",
            "evidence" => $ev, "cause" => "Недостаточное охлаждение, загрязнение или длительная перегрузка",
            "probability" => min(0.95, 0.6 + ($motorT - MAX_MOTOR_T) / 30),
            "checks" => ["Вентиляторы охлаждения", "Загрязнение корпуса двигателя", "Ток двигателя"],
            "action" => "Снизить нагрузку и проверить охлаждение"];
    }
    if (abs($offset) > MAX_OFFSET) {
        $side = $offset > 0 ? "правого" : "левого";
        $diag[] = ["risk" => abs($offset) > 15 ? "high" : "medium", "component" => "Лента", "title" => "Сход ленты: " . (int)abs($offset) . " мм",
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
function health($r)
{
    if (!$r) return [];
    $vibCh = max(0, mean(col($r, "vibration")) / TYPICAL_VIBRATION - 1);
    $curCh = max(0, mean(col($r, "current")) / TYPICAL_CURRENT - 1);
    $mt = mean(col($r, "motorTemperature")); $b1 = mean(col($r, "bearing1Temperature")); $b2 = mean(col($r, "bearing2Temperature"));
    $off = abs(mean(col($r, "beltOffset"))); $p = col($r, "airPressure");
    $pd = max(0, 1 - mean($p) / TYPICAL_AIR); $inst = sd($p) / 0.2;
    $cyc = (float)($r[count($r) - 1]["cycles"] ?? 0); $sh = $b2 > $b1 + 5 ? 0.8 : 0.5;
    $c = fn($v) => (int)round(min(100, max(0, $v)));
    return [
        "Двигатель" => $c(100 - $curCh * 80 - max(0, $mt - 60) * 1.2),
        "Подшипник #1" => $c(100 - $vibCh * 80 * (1 - $sh) - max(0, $b1 - 50) * 1.5),
        "Подшипник #2" => $c(100 - $vibCh * 80 * $sh - max(0, $b2 - 50) * 1.5),
        "Лента" => $c(100 - max(0, $off - 3) * 3),
        "Воздушная камера" => $c(100 - $pd * 150 - max(0, $inst - 1) * 10),
        "Актуатор пресса" => $c(100 - $cyc / 50),
    ];
}
$hl = health($r);
$hl["Контроллер ESP32"] = $online ? 100 : 0;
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
]);
