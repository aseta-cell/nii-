<?php

require_once "config.php";

require_role("editor");

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $submission_id = (int)($_POST["submission_id"] ?? 0);
    $reviewer_id = (int)($_POST["reviewer_id"] ?? 0);

    $stmt = $conn->prepare("SELECT id, fullname, email FROM users WHERE id = ? AND role = 'reviewer'");
    $stmt->bind_param("i", $reviewer_id);
    $stmt->execute();
    $rev = $stmt->get_result()->fetch_assoc();

    $stmt = $conn->prepare("SELECT user_id, authors FROM submissions WHERE id = ?");
    $stmt->bind_param("i", $submission_id);
    $stmt->execute();
    $sub = $stmt->get_result()->fetch_assoc();

    $why = ($rev && $sub) ? reviewer_conflict($rev, $sub) : "not found";
    if ($why !== "") {
        $_SESSION["assign_error"] = "Reviewer not assigned to manuscript #" . $submission_id . ": "
            . ($rev["fullname"] ?? "reviewer") . " " . $why . ". Choose an independent reviewer.";
    } else {
        $stmt = $conn->prepare("
            UPDATE submissions
            SET reviewer_id = ?, status = 'Under Review'
            WHERE id = ?
        ");
        $stmt->bind_param("ii", $reviewer_id, $submission_id);
        $stmt->execute();
    }
}

redirect("editor-dashboard.php");
