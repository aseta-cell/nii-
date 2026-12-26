<?php
require_once "config.php";

require_login();

$stmt = $conn->prepare("SELECT * FROM users WHERE id = ?");
$stmt->bind_param("i", $_SESSION["user_id"]);
$stmt->execute();
$user = $stmt->get_result()->fetch_assoc();

$errors = [
    "fields"   => "Please fill in the journal, title, abstract and at least one author.",
    "confirm"  => "Please confirm that the manuscript is original and that all authors agree to the submission.",
    "file"     => "Please upload the manuscript as PDF, DOC or DOCX (max 50 MB). Your other details were kept — choose the file again.",
    "toolarge" => "The file is too large for the server (max 50 MB). Your text was kept in this browser — choose a smaller file.",
];
$error = $errors[$_GET["error"] ?? ""] ?? "";

// What was typed before an error (the file has to be chosen again)
$draft = $_SESSION["submit_draft"] ?? [];
$d = fn($key) => (string)($draft[$key] ?? "");
$selected_journal = $d("journal") !== "" ? $d("journal") : ($_GET["journal"] ?? "");

$authors = $draft["authors"] ?? [];
if (!$authors) {
    $authors = [[
        "name" => $user["fullname"] ?? "", "affiliation" => $user["affiliation"] ?? "",
        "email" => $user["email"] ?? "", "orcid" => "", "corresponding" => true,
    ]];
}

$min_fee = min(array_filter(array_column($settings["plans"], "amount"), fn($a) => $a !== null) ?: [0]);
?>
<!DOCTYPE html>

<html class="light" lang="en"><head>
<meta charset="utf-8"/>
<meta content="width=device-width, initial-scale=1.0" name="viewport"/>
<title>Publish Article - NII AR-I</title>
<!-- Google Fonts -->
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&amp;family=Playfair+Display:wght@600;700&amp;family=JetBrains+Mono&amp;display=swap" rel="stylesheet"/>
<!-- Material Symbols -->
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&amp;display=swap" rel="stylesheet"/>
<!-- Tailwind CSS -->
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<script id="tailwind-config">
        tailwind.config = {
            darkMode: "class",
            theme: {
                extend: {
                    "colors": {
                        "on-tertiary-container": "#b97958",
                        "surface-container-high": "#dce9ff",
                        "on-tertiary-fixed-variant": "#6c391d",
                        "surface": "#f8f9ff",
                        "inverse-surface": "#213145",
                        "surface-variant": "#d3e4fe",
                        "surface-bright": "#f8f9ff",
                        "surface-container": "#e5eeff",
                        "surface-container-lowest": "#ffffff",
                        "on-primary-fixed": "#001b3d",
                        "error": "#ba1a1a",
                        "primary-container": "#002147",
                        "on-secondary-fixed-variant": "#2a486e",
                        "tertiary-container": "#3d1500",
                        "primary-fixed": "#d6e3ff",
                        "secondary-fixed": "#d3e3ff",
                        "outline": "#74777f",
                        "tertiary": "#180500",
                        "secondary": "#426087",
                        "on-primary": "#ffffff",
                        "surface-tint": "#465f88",
                        "secondary-fixed-dim": "#abc8f5",
                        "on-surface-variant": "#44474e",
                        "on-primary-container": "#708ab5",
                        "on-error-container": "#93000a",
                        "on-secondary": "#ffffff",
                        "on-secondary-container": "#3c5980",
                        "surface-container-highest": "#d3e4fe",
                        "inverse-on-surface": "#eaf1ff",
                        "tertiary-fixed": "#ffdbcb",
                        "on-tertiary": "#ffffff",
                        "primary-fixed-dim": "#aec7f6",
                        "background": "#f8f9ff",
                        "on-primary-fixed-variant": "#2d476f",
                        "on-error": "#ffffff",
                        "on-background": "#0b1c30",
                        "surface-container-low": "#eff4ff",
                        "tertiary-fixed-dim": "#ffb691",
                        "inverse-primary": "#aec7f6",
                        "surface-dim": "#cbdbf5",
                        "on-secondary-fixed": "#001c39",
                        "on-tertiary-fixed": "#341100",
                        "primary": "#000a1e",
                        "error-container": "#ffdad6",
                        "outline-variant": "#c4c6cf",
                        "on-surface": "#0b1c30",
                        "secondary-container": "#b3d1fe"
                    },
                    "borderRadius": {
                        "DEFAULT": "0.125rem",
                        "lg": "0.25rem",
                        "xl": "0.5rem",
                        "full": "0.75rem"
                    },
                    "spacing": {
                        "margin-mobile": "20px",
                        "stack-xl": "64px",
                        "stack-md": "16px",
                        "stack-lg": "32px",
                        "margin-desktop": "64px",
                        "container-max": "1200px",
                        "gutter": "24px",
                        "stack-sm": "8px"
                    },
                    "fontFamily": {
                        "label-caps": ["Inter"],
                        "code-sm": ["JetBrains Mono"],
                        "body-sm": ["Inter"],
                        "headline-md": ["Playfair Display"],
                        "display-lg": ["Playfair Display"],
                        "body-md": ["Inter"],
                        "display-lg-mobile": ["Playfair Display"],
                        "title-lg": ["Inter"]
                    },
                    "fontSize": {
                        "label-caps": ["12px", { "lineHeight": "16px", "letterSpacing": "0.05em", "fontWeight": "700" }],
                        "code-sm": ["13px", { "lineHeight": "20px", "fontWeight": "400" }],
                        "body-sm": ["14px", { "lineHeight": "22px", "fontWeight": "400" }],
                        "headline-md": ["30px", { "lineHeight": "38px", "fontWeight": "600" }],
                        "display-lg": ["48px", { "lineHeight": "60px", "letterSpacing": "-0.02em", "fontWeight": "700" }],
                        "body-md": ["16px", { "lineHeight": "26px", "fontWeight": "400" }],
                        "display-lg-mobile": ["32px", { "lineHeight": "40px", "fontWeight": "700" }],
                        "title-lg": ["20px", { "lineHeight": "28px", "fontWeight": "600" }]
                    }
                },
            },
        }
    </script>
<style>
        .material-symbols-outlined {
            font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24;
        }
        .stepper-line {
            height: 1px;
            flex-grow: 1;
            background-color: #c4c6cf; /* outline-variant */
            margin: 0 12px;
        }
        .stepper-line.active {
            background-color: #000a1e; /* primary */
        }
        input:focus, textarea:focus {
            outline: none;
            border-color: #000a1e !important;
            box-shadow: none !important;
        }
    </style>
</head>
<body class="bg-background text-on-background font-body-md">
<!-- TopNavBar -->
<nav class="bg-surface border-b border-outline-variant h-20 flex justify-between items-center w-full px-margin-desktop max-w-container-max mx-auto sticky top-0 z-50">
<div class="flex items-center gap-gutter">
<span class="text-title-lg font-title-lg font-bold text-primary">NII AR-I</span>
<div class="hidden md:flex gap-stack-lg">
<a class="text-on-surface-variant font-body-md hover:text-primary transition-colors duration-200" href="about.html">About</a>
<a class="text-on-surface-variant font-body-md hover:text-primary transition-colors duration-200" href="journals.html">Journals</a>
<a class="text-primary border-b-2 border-primary font-bold font-body-md" href="publish.php">Publish</a>
<a class="text-on-surface-variant font-body-md hover:text-primary transition-colors duration-200" href="authors.html">Authors</a>
<a class="text-on-surface-variant font-body-md hover:text-primary transition-colors duration-200" href="reviewers.php">Reviewers</a>
<a class="text-on-surface-variant font-body-md hover:text-primary transition-colors duration-200" href="archive.php">Archive</a>
<a class="text-on-surface-variant font-body-md hover:text-primary transition-colors duration-200" href="patents.php">Patents</a>
</div>
</div>
 <div class="flex items-center gap-stack-md">

            <a href="archive.php" class="material-symbols-outlined hover:scale-110 transition" translate="no">
                search
            </a>

            <a href="dashboard.php"
               class="bg-primary text-white px-6 py-2 rounded-lg hover:opacity-90 transition">
                My Account
            </a>

        </div>
</nav>
<main class="max-w-container-max mx-auto px-margin-desktop py-stack-xl">
    <form action="submit_article.php"
      method="POST"
      enctype="multipart/form-data">
<!-- Page Header & Stepper -->
<header class="mb-stack-xl">
<div class="mb-stack-lg">
<h1 class="font-headline-md text-headline-md text-primary mb-2">Submit New Manuscript</h1>
<p class="text-on-surface-variant font-body-md">Fill in the details below and upload your manuscript.</p>
<?php if ($error !== ""): ?>
<p class="mt-4 p-3 rounded-lg bg-red-50 text-red-700 font-body-md"><?= e($error) ?></p>
<?php endif; ?>
</div>
<!-- Horizontal Stepper -->
<div class="flex items-center justify-between py-stack-md overflow-x-auto no-scrollbar">
<div class="flex flex-col items-center gap-2 flex-shrink-0">
<div class="w-8 h-8 rounded-full border border-primary flex items-center justify-center bg-primary text-on-primary">
<span class="material-symbols-outlined text-body-sm" translate="no">check</span>
</div>
<span class="text-label-caps font-label-caps text-primary">Select Journal</span>
</div>
<div class="stepper-line active"></div>
<div class="flex flex-col items-center gap-2 flex-shrink-0">
<div class="w-8 h-8 rounded-full border-2 border-primary flex items-center justify-center text-primary font-bold">2</div>
<span class="text-label-caps font-label-caps text-primary">Article Info</span>
</div>
<div class="stepper-line"></div>
<div class="flex flex-col items-center gap-2 flex-shrink-0">
<div class="w-8 h-8 rounded-full border border-outline-variant flex items-center justify-center text-on-surface-variant">3</div>
<span class="text-label-caps font-label-caps text-on-surface-variant">Upload</span>
</div>
<div class="stepper-line"></div>
<div class="flex flex-col items-center gap-2 flex-shrink-0">
<div class="w-8 h-8 rounded-full border border-outline-variant flex items-center justify-center text-on-surface-variant">4</div>
<span class="text-label-caps font-label-caps text-on-surface-variant">Confirm</span>
</div>
<div class="stepper-line"></div>
<div class="flex flex-col items-center gap-2 flex-shrink-0">
<div class="w-8 h-8 rounded-full border border-outline-variant flex items-center justify-center text-on-surface-variant">5</div>
<span class="text-label-caps font-label-caps text-on-surface-variant">Payment</span>
</div>
<div class="stepper-line"></div>
<div class="flex flex-col items-center gap-2 flex-shrink-0">
<div class="w-8 h-8 rounded-full border border-outline-variant flex items-center justify-center text-on-surface-variant">6</div>
<span class="text-label-caps font-label-caps text-on-surface-variant">Submit</span>
</div>
</div>
</header>
<div class="grid grid-cols-1 lg:grid-cols-12 gap-gutter">
<!-- Left Column: Form Content -->
<div class="lg:col-span-8 space-y-stack-xl">
<!-- Section 1: Article Metadata -->
<section class="space-y-stack-md bg-surface-container-lowest p-stack-lg border border-outline-variant rounded-lg">
<h2 class="text-label-caps font-label-caps text-primary uppercase border-b border-outline-variant pb-2">Manuscript Details</h2>
<div class="space-y-stack-md">
<div class="grid grid-cols-1 md:grid-cols-2 gap-stack-md">
<div class="flex flex-col gap-1">
<label class="text-label-caps font-label-caps text-on-surface-variant" for="f-journal">Journal *</label>
<select class="w-full px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" id="f-journal" name="journal" required>
<option value="">Select a journal</option>
<?php foreach ($settings["journals"] as $journal_name): ?>
<option value="<?= e($journal_name) ?>" <?= $selected_journal === $journal_name ? "selected" : "" ?>><?= e($journal_name) ?></option>
<?php endforeach; ?>
</select>
</div>
<div class="flex flex-col gap-1">
<label class="text-label-caps font-label-caps text-on-surface-variant" for="f-type">Article type *</label>
<select class="w-full px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" id="f-type" name="article_type" required>
<option value="">Select the type</option>
<?php foreach (ARTICLE_TYPES as $t): ?>
<option value="<?= e($t) ?>" <?= $d("article_type") === $t ? "selected" : "" ?>><?= e($t) ?></option>
<?php endforeach; ?>
</select>
</div>
</div>
<div class="flex flex-col gap-1">
<label class="text-label-caps font-label-caps text-on-surface-variant" for="f-topic">Topic / subject area</label>
<input class="w-full px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" id="f-topic" name="topic" type="text" maxlength="200" value="<?= e($d("topic")) ?>" placeholder="e.g. Space engineering — lunar infrastructure and logistics"/>
</div>
<div class="flex flex-col gap-1">
<label class="text-label-caps font-label-caps text-on-surface-variant" for="f-title">Article title *</label>
<input class="w-full px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" id="f-title" name="title" type="text" maxlength="300" required value="<?= e($d("title")) ?>" placeholder="Enter the full manuscript title"/>
</div>
<div class="flex flex-col gap-1">
<label class="text-label-caps font-label-caps text-on-surface-variant" for="f-abstract">Abstract *</label>
<textarea class="w-full resize-y px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" id="f-abstract" name="abstract" required rows="8" placeholder="Background, aim, methods, results and conclusions (max 250 words)"><?= e($d("abstract")) ?></textarea>
<div class="flex justify-end"><span class="text-code-sm font-code-sm text-on-surface-variant" id="abstract-count">0 / 250 words</span></div>
</div>
<div class="flex flex-col gap-1">
<label class="text-label-caps font-label-caps text-on-surface-variant" for="f-keywords">Keywords</label>
<input class="w-full px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" id="f-keywords" name="keywords" type="text" value="<?= e($d("keywords")) ?>" placeholder="Separated by commas, e.g. lunar infrastructure, orbital tether, ISRU"/>
<p class="text-body-sm font-body-sm text-on-surface-variant italic">5–7 keywords are recommended.</p>
</div>
<div class="flex flex-col gap-1">
<label class="text-label-caps font-label-caps text-on-surface-variant" for="f-novelty">Novelty and contribution</label>
<textarea class="w-full resize-y px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" id="f-novelty" name="novelty" rows="4" placeholder="What is new in this work compared with previous studies? (research question, novelty, main contribution)"><?= e($d("novelty")) ?></textarea>
</div>
<div class="flex flex-col gap-1">
<label class="text-label-caps font-label-caps text-on-surface-variant" for="f-file">Manuscript file (PDF, DOC or DOCX, max 50 MB) *</label>
<input id="f-file" type="file" name="article_file" accept=".pdf,.doc,.docx" required class="w-full px-4 py-3 bg-transparent border border-outline-variant rounded-lg">
<p class="text-body-sm font-body-sm text-on-surface-variant italic" id="file-note">If an error occurs, your text is kept, but the file must be chosen again.</p>
</div>
</div>
</section>
<!-- Section 2: Authors -->
<section class="space-y-stack-md bg-surface-container-lowest p-stack-lg border border-outline-variant rounded-lg">
<div class="flex justify-between items-end border-b border-outline-variant pb-2">
<h2 class="text-label-caps font-label-caps text-primary uppercase">Authors *</h2>
<span class="text-body-sm font-body-sm text-on-surface-variant">in the order they appear in the article</span>
</div>
<div id="authors" class="space-y-stack-md">
<?php foreach ($authors as $i => $a): ?>
<div class="author p-stack-md bg-surface-container-low rounded-lg border border-outline-variant border-dashed">
<div class="flex items-center justify-between gap-stack-sm mb-4">
<span class="author-no bg-primary text-on-primary text-label-caps font-label-caps px-2 py-0.5 rounded">Author <?= $i + 1 ?></span>
<div class="flex items-center gap-4">
<label class="flex items-center gap-2 text-body-sm"><input type="radio" name="corresponding" value="<?= $i ?>" <?= !empty($a["corresponding"]) ? "checked" : "" ?>> Corresponding author</label>
<button type="button" class="author-remove text-body-sm text-red-700 hover:underline">Remove</button>
</div>
</div>
<div class="grid grid-cols-1 md:grid-cols-2 gap-stack-md">
<div class="flex flex-col gap-1"><label class="text-label-caps font-label-caps text-on-surface-variant">Full name *</label><input class="w-full px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" type="text" name="author_name[]" value="<?= e($a["name"] ?? "") ?>" placeholder="e.g. Aiganym Aset"/></div>
<div class="flex flex-col gap-1"><label class="text-label-caps font-label-caps text-on-surface-variant">Affiliation</label><input class="w-full px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" type="text" name="author_affiliation[]" value="<?= e($a["affiliation"] ?? "") ?>" placeholder="Organisation, city, country"/></div>
<div class="flex flex-col gap-1"><label class="text-label-caps font-label-caps text-on-surface-variant">Email</label><input class="w-full px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" type="email" name="author_email[]" value="<?= e($a["email"] ?? "") ?>"/></div>
<div class="flex flex-col gap-1"><label class="text-label-caps font-label-caps text-on-surface-variant">ORCID iD</label><input class="w-full px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" type="text" name="author_orcid[]" value="<?= e($a["orcid"] ?? "") ?>" placeholder="0000-0000-0000-0000" pattern="\d{4}-\d{4}-\d{4}-\d{3}[\dX]"/></div>
</div>
</div>
<?php endforeach; ?>
</div>
<button type="button" id="author-add" class="px-stack-md py-2 border border-outline text-primary font-label-caps text-label-caps rounded-lg hover:bg-surface-variant">+ Add author</button>
</section>
<!-- Section 3: Cover letter and declarations -->
<section class="space-y-stack-md bg-surface-container-lowest p-stack-lg border border-outline-variant rounded-lg">
<h2 class="text-label-caps font-label-caps text-primary uppercase border-b border-outline-variant pb-2">Cover letter and declarations</h2>
<div class="flex flex-col gap-1">
<label class="text-label-caps font-label-caps text-on-surface-variant" for="f-cover">Cover letter to the editor (optional)</label>
<textarea class="w-full resize-y px-4 py-3 bg-transparent border border-outline-variant rounded-lg font-body-md text-primary" id="f-cover" name="cover_letter" rows="4" placeholder="Anything the editor should know: why this journal, suggested or excluded reviewers, conflicts of interest"><?= e($d("cover_letter")) ?></textarea>
</div>
<label class="flex items-start gap-3 text-body-md"><input type="checkbox" name="confirm_original" value="1" required class="mt-1"> <span>The manuscript is original, is not under review elsewhere, and all authors agree to its submission.</span></label>
</section>
<!-- Navigation Controls -->
<div class="flex justify-between items-center pt-stack-md">
<a href="dashboard.php" class="px-stack-lg py-3 border border-outline text-primary font-label-caps text-label-caps hover:bg-surface-variant transition-all rounded-lg flex items-center gap-2">
<span class="material-symbols-outlined text-body-md" translate="no">arrow_back</span> BACK
                    </a>
<div class="flex gap-4">

<button
type="submit"
class="px-stack-lg py-3 bg-primary text-on-primary font-label-caps text-label-caps hover:opacity-90 transition-all rounded-lg flex items-center gap-2">

    SUBMIT ARTICLE

    <span class="material-symbols-outlined text-body-md" translate="no">
        upload
    </span>

</button>
</div>
</div>
</div>
<!-- Right Column: Sidebar Info -->
<div class="lg:col-span-4 space-y-gutter">
<!-- Guidelines Card -->
<div class="bg-surface-container p-stack-lg border border-outline-variant rounded-lg space-y-4">
<h3 class="text-title-lg font-title-lg text-primary flex items-center gap-2">
<span class="material-symbols-outlined text-secondary" translate="no">info</span> Guidelines
                    </h3>
<ul class="space-y-3 text-body-sm font-body-sm text-on-surface">
<li class="flex gap-2">
<span class="text-secondary font-bold">•</span>
                            Titles should be descriptive and avoid abbreviations.
                        </li>
<li class="flex gap-2">
<span class="text-secondary font-bold">•</span>
                            The abstract must not exceed 250 words and should summarize the background, methods, results, and conclusions.
                        </li>
<li class="flex gap-2">
<span class="text-secondary font-bold">•</span>
                            List every author in the order of the article; an ORCID iD is recommended for each.
                        </li>
</ul>
<a class="inline-block text-secondary font-label-caps text-label-caps border-b border-secondary hover:text-primary hover:border-primary transition-all" href="#">DOWNLOAD FULL AUTHOR GUIDE</a>
</div>
<!-- Submission Status Card -->
<div class="bg-surface-container-low p-stack-lg border border-outline-variant rounded-lg space-y-4">
<h3 class="text-label-caps font-label-caps text-on-surface-variant uppercase">Selected Journal</h3>
<p class="font-title-lg text-title-lg text-primary leading-tight" id="selected-journal"><?= e($selected_journal !== "" ? $selected_journal : "Not selected yet") ?></p>
<div class="pt-2 border-t border-outline-variant flex justify-between items-center gap-4">
<span class="text-body-sm font-body-sm text-on-surface-variant">Article processing charge</span>
<a href="authors.html" class="font-body-md text-primary hover:underline">from <?= e(number_format((float)$min_fee, 0)) ?> <?= e($settings["currency"]) ?> →</a>
</div>
<p class="text-body-sm font-body-sm text-on-surface-variant">Payment is requested only after the manuscript is accepted.</p>
</div>
<!-- Help Support -->
<div class="p-stack-lg border border-outline-variant rounded-lg bg-surface-container-lowest flex flex-col items-center text-center space-y-3">
<span class="material-symbols-outlined text-secondary text-[32px]" translate="no">support_agent</span>
<p class="text-body-sm font-body-sm text-on-surface">Need help with your submission?</p>
<a href="about.html" class="block text-center w-full py-2 bg-on-secondary-container text-on-secondary font-label-caps text-label-caps rounded-lg hover:opacity-90">CONTACT EDITORIAL OFFICE</a>
</div>
</div>
</div>
</form>
</main>
<!-- Footer -->
<footer class="bg-surface-container-highest border-t border-outline-variant mt-stack-xl">
<div class="w-full py-stack-xl px-margin-desktop max-w-container-max mx-auto grid grid-cols-1 md:grid-cols-3 gap-gutter">
<div class="flex flex-col gap-2">
<span class="text-label-caps font-label-caps text-primary uppercase">NII AR-I</span>
<p class="text-body-sm font-body-sm text-on-surface-variant max-w-xs">Advancing the boundaries of human knowledge through rigorous peer review and open dissemination of research.</p>
</div>
<div class="flex flex-col gap-4">
<span class="text-label-caps font-label-caps text-on-surface uppercase">Resource Links</span>
<div class="flex flex-wrap gap-x-6 gap-y-2">
<a class="text-on-surface-variant font-label-caps text-label-caps hover:text-primary" href="#">Ethics</a>
<a class="text-on-surface-variant font-label-caps text-label-caps hover:text-primary" href="#">Privacy</a>
<a class="text-on-surface-variant font-label-caps text-label-caps hover:text-primary" href="#">Contacts</a>
<a class="text-on-surface-variant font-label-caps text-label-caps hover:text-primary" href="#">Crossref</a>
<a class="text-on-surface-variant font-label-caps text-label-caps hover:text-primary" href="#">DOI</a>
<a class="text-on-surface-variant font-label-caps text-label-caps hover:text-primary" href="#">ORCID</a>
</div>
</div>
<div class="flex flex-col gap-4 items-start md:items-end">
<p class="text-body-sm font-body-sm text-on-surface-variant md:text-right">© 2026 NII AR-I. All rights reserved.</p>
<div class="flex gap-4">
<span class="material-symbols-outlined text-on-surface-variant" translate="no">language</span>
<span class="material-symbols-outlined text-on-surface-variant" translate="no">verified_user</span>
</div>
</div>
</div>
</footer>
<script>
(function () {
  var form = document.querySelector('form[enctype="multipart/form-data"]');
  var KEY = "nii_submit_draft";

  // Abstract word counter
  var abstractArea = document.getElementById("f-abstract");
  var counter = document.getElementById("abstract-count");
  function count() {
    var words = abstractArea.value.trim().split(/\s+/).filter(function (w) { return w.length > 0; }).length;
    counter.textContent = words + " / 250 words";
    counter.classList.toggle("text-error", words > 250);
  }
  abstractArea.addEventListener("input", count);

  // Selected journal in the sidebar
  var journal = document.getElementById("f-journal");
  journal.addEventListener("change", function () {
    document.getElementById("selected-journal").textContent = journal.value || "Not selected yet";
  });

  // Authors: add / remove rows and keep numbering and radio values in order
  var box = document.getElementById("authors");
  function renumber() {
    box.querySelectorAll(".author").forEach(function (row, i) {
      row.querySelector(".author-no").textContent = "Author " + (i + 1);
      row.querySelector('input[name="corresponding"]').value = i;
      row.querySelector(".author-remove").hidden = box.children.length === 1;
    });
    if (!box.querySelector('input[name="corresponding"]:checked')) {
      box.querySelector('input[name="corresponding"]').checked = true;
    }
  }
  document.getElementById("author-add").addEventListener("click", function () {
    var row = box.querySelector(".author").cloneNode(true);
    row.querySelectorAll("input").forEach(function (inp) {
      if (inp.type === "radio") inp.checked = false; else inp.value = "";
    });
    box.appendChild(row);
    renumber();
    row.querySelector('input[name="author_name[]"]').focus();
  });
  box.addEventListener("click", function (e) {
    if (e.target.classList.contains("author-remove") && box.children.length > 1) {
      e.target.closest(".author").remove();
      renumber();
    }
  });

  // Autosave typed text in this browser, so nothing is lost if the upload fails
  function save() {
    var data = {};
    form.querySelectorAll("input[name], textarea[name], select[name]").forEach(function (el) {
      if (el.type === "file" || el.type === "checkbox") return;
      if (el.type === "radio") { if (el.checked) data.corresponding = el.value; return; }
      (data[el.name] = data[el.name] || []).push(el.value);
    });
    try { localStorage.setItem(KEY, JSON.stringify(data)); } catch (err) {}
  }
  function restore() {
    var data;
    try { data = JSON.parse(localStorage.getItem(KEY) || "null"); } catch (err) { data = null; }
    if (!data) return;
    var rows = (data["author_name[]"] || []).length;
    while (box.children.length < rows) document.getElementById("author-add").click();
    Object.keys(data).forEach(function (name) {
      if (name === "corresponding") return;
      form.querySelectorAll('[name="' + name + '"]').forEach(function (el, i) {
        if (data[name][i] !== undefined && data[name][i] !== "") el.value = data[name][i];
      });
    });
    var radios = form.querySelectorAll('input[name="corresponding"]');
    if (data.corresponding && radios[data.corresponding]) radios[data.corresponding].checked = true;
  }
  // The server keeps the text after its own errors; the browser copy covers the rest
  if (/[?&]error=toolarge/.test(location.search) || !document.getElementById("f-title").value) restore();
  form.addEventListener("input", save);
  form.addEventListener("change", save);

  // Warn before sending a file the server will refuse
  form.addEventListener("submit", function (e) {
    save();
    var f = document.getElementById("f-file").files[0];
    if (f && f.size > 50 * 1024 * 1024) {
      e.preventDefault();
      alert("The file is " + Math.round(f.size / 1048576) + " MB. The limit is 50 MB — please compress the PDF.");
    }
  });

  renumber();
  count();
})();
</script>
</body></html>
