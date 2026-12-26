<?php

// Handles the manuscript form on publish.php

require_once "config.php";

require_login();

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    redirect("publish.php");
}

// The whole request was bigger than the server allows: PHP drops all fields
if (empty($_POST) && (int)($_SERVER["CONTENT_LENGTH"] ?? 0) > 0) {
    redirect("publish.php?error=toolarge");
}

$title = trim($_POST["title"] ?? "");
$journal = trim($_POST["journal"] ?? "");
$article_type = trim($_POST["article_type"] ?? "");
$topic = trim($_POST["topic"] ?? "");
$abstract = trim($_POST["abstract"] ?? "");
$keywords = trim($_POST["keywords"] ?? "");
$novelty = trim($_POST["novelty"] ?? "");
$cover_letter = trim($_POST["cover_letter"] ?? "");

// Authors: parallel arrays from the form; empty rows are skipped
$authors = [];
$names = $_POST["author_name"] ?? [];
$corresponding = (int)($_POST["corresponding"] ?? 0);
foreach ((array)$names as $i => $name) {
    $name = trim((string)$name);
    if ($name === "") {
        continue;
    }
    $authors[] = [
        "name"          => mb_substr($name, 0, 150),
        "affiliation"   => mb_substr(trim((string)($_POST["author_affiliation"][$i] ?? "")), 0, 300),
        "email"         => mb_substr(trim((string)($_POST["author_email"][$i] ?? "")), 0, 150),
        "orcid"         => mb_substr(trim((string)($_POST["author_orcid"][$i] ?? "")), 0, 19),
        "corresponding" => (int)$i === $corresponding,
    ];
}

// Keep what was typed, so an error never wipes the form
$_SESSION["submit_draft"] = [
    "title" => $title, "journal" => $journal, "article_type" => $article_type, "topic" => $topic,
    "abstract" => $abstract, "keywords" => $keywords, "novelty" => $novelty,
    "cover_letter" => $cover_letter, "authors" => $authors,
];

if ($title === "" || $journal === "" || $abstract === "" || !$authors) {
    redirect("publish.php?error=fields");
}
if (!in_array($article_type, ARTICLE_TYPES, true)) {
    $article_type = null;
}
if (empty($_POST["confirm_original"])) {
    redirect("publish.php?error=confirm");
}

$filename = save_upload("article_file", ["pdf", "doc", "docx"], 50);

if ($filename === null) {
    redirect("publish.php?error=file");
}

$authors_json = json_encode($authors, JSON_UNESCAPED_UNICODE);

$stmt = $conn->prepare("
    INSERT INTO submissions (user_id, title, article_type, topic, authors, journal, abstract, keywords, novelty, cover_letter, filename)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
");
$stmt->bind_param("issssssssss", $_SESSION["user_id"], $title, $article_type, $topic, $authors_json, $journal, $abstract, $keywords, $novelty, $cover_letter, $filename);
$stmt->execute();

unset($_SESSION["submit_draft"]);

redirect("dashboard.php?submitted=1");
