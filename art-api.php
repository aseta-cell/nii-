<?php
// Prices and sale status of the artworks, for aiganym.html.
require_once __DIR__ . "/art_lib.php";

header("Content-Type: application/json; charset=utf-8");
header("Cache-Control: no-store");

$status = art_statuses();
$works = [];
foreach ($ART_WORKS as $code => $w) {
    $code = (string)$code;
    $works[$code] = [
        "usd" => $w["usd"],
        "kzt" => $w["usd"] === null ? null : art_kzt($w["usd"]),
        "collection" => $w["col"],
        "status" => $w["usd"] === null ? "not_for_sale" : ($status[$code] ?? "available"),
    ];
}

echo json_encode(["rate" => art_rate(), "works" => $works], JSON_UNESCAPED_UNICODE);
