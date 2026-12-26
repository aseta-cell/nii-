<?php
// Journal policies page: one page for all NII AR-I journals.
// Sections follow the "Website Documents for a Scholarly Journal" template.
require_once __DIR__ . "/config.php";

// ---- Values the editorial office fills in -------------------------------
// Leave a value empty ("") until it has actually been obtained or approved:
// empty values are shown as "to be announced" or hidden, never invented.
$POL = [
    "frequency"        => "",   // e.g. "4 issues per year"
    "editor_in_chief"  => "",   // e.g. "Name, degree" (each journal page lists its own board)
    "media_cert"       => "",   // media registration certificate: number and date
    "doi_prefix"       => "",   // Crossref DOI prefix once assigned, e.g. "10.xxxxx"
    "plagiarism_tool"  => "",   // name of the text-similarity service
    "preservation"     => "",   // long-term preservation service or library
    "phone"            => "",
    "contact_person"   => "",   // name, position
    "address"          => "Astana, Republic of Kazakhstan",

    // Peer-review timings (editorial policy; change if the board decides otherwise)
    "days_initial_check" => 7,
    "weeks_review"       => 4,
    "weeks_revision"     => 4,
    "days_appeal"        => 30,
    "years_keep_reports" => 5,
    "days_complaint_ack" => 5,

    // Article length (words, excluding references)
    "length" => "4,000–8,000",
    "ref_style" => "APA (7th edition)",

    // Publication schedule: one row per issue, ["No. 1", "submission deadline", "publication date"]
    "schedule" => [],
];
$email = "nii.inclusive.eng@gmail.com";
$journals = $settings["journals"];
$plan = $settings["plans"]["author"] ?? null;
$apc = ($plan && $plan["amount"]) ? $plan["amount"] . " " . $settings["currency"] : "";

function v($x, $tba = "To be announced") {
    return $x !== "" ? htmlspecialchars($x) : '<span class="tba">' . $tba . '</span>';
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Journal Policies · NII AR-I</title>
<meta name="description" content="Peer review, publication ethics, author guidelines, open access, licensing, charges and contacts for the journals of NII AR-I.">
<link rel="canonical" href="https://nii-arai-publishhouse.kz/policies.php">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Playfair+Display:wght@600;700&display=swap" rel="stylesheet">
<style>
  :root{--ink:#0f172a;--muted:#475569;--line:#cbd5e1;--brand:#1e3a5f;--soft:#f1f5f9}
  *{box-sizing:border-box}
  body{margin:0;font:16px/1.7 Inter,system-ui,sans-serif;color:var(--ink);background:#f8fafc}
  header.top{background:var(--brand);color:#fff;padding:14px 20px}
  header.top a{color:#fff;text-decoration:none;font-weight:600}
  .wrap{max-width:1100px;margin:0 auto;padding:24px 16px 64px;display:grid;grid-template-columns:240px minmax(0,1fr);gap:32px}
  nav.toc{position:sticky;top:16px;align-self:start;font-size:14px}
  nav.toc a{display:block;padding:5px 10px;color:var(--muted);text-decoration:none;border-left:3px solid transparent}
  nav.toc a:hover{color:var(--brand);border-left-color:var(--brand);background:var(--soft)}
  h1{font:700 34px/1.2 "Playfair Display",serif;color:var(--brand);margin:0 0 8px}
  h2{font:700 24px/1.3 "Playfair Display",serif;color:var(--brand);margin:0 0 12px}
  h3{font-size:17px;margin:18px 0 6px}
  section{background:#fff;border:1px solid var(--line);border-radius:10px;padding:22px 24px;margin-bottom:20px;scroll-margin-top:16px}
  table{border-collapse:collapse;width:100%;font-size:15px}
  th,td{border:1px solid var(--line);padding:8px 10px;text-align:left;vertical-align:top}
  th{background:var(--soft);font-weight:600}
  ol,ul{padding-left:22px}
  .tba{color:#94a3b8;font-style:italic}
  .lead{color:var(--muted);margin:0 0 20px}
  a{color:var(--brand)}
  @media (max-width:800px){.wrap{display:block}nav.toc{position:static;margin-bottom:16px;columns:2}}
</style>
</head>
<body>
<header class="top"><a href="about.html">← NII AR-I</a> &nbsp;·&nbsp; <a href="journals.html">Journals</a></header>
<div class="wrap">
<nav class="toc" aria-label="Contents">
  <a href="#about">1. About the journals</a>
  <a href="#scope">2. Aims and scope</a>
  <a href="#board">3. Editorial boards</a>
  <a href="#review">4. Peer review</a>
  <a href="#ethics">5. Publication ethics</a>
  <a href="#plagiarism">6. Plagiarism and AI</a>
  <a href="#authors">7. Author guidelines</a>
  <a href="#open-access">8. Open access</a>
  <a href="#license">9. Copyright and licence</a>
  <a href="#charges">10. Charges</a>
  <a href="#schedule">11. Publication schedule</a>
  <a href="#archive">12. Archive</a>
  <a href="#contacts">13. Contacts</a>
</nav>
<main>
<h1>Journal Policies</h1>
<p class="lead">These policies apply to all journals published by NII AR-I.</p>

<section id="about">
<h2>1. About the journals</h2>
<table>
<tr><th style="width:38%">Journals</th><td><?php foreach ($journals as $file => $name) echo '<a href="' . htmlspecialchars($file) . '">' . htmlspecialchars($name) . '</a><br>'; ?></td></tr>
<tr><th>ISSN (print / online)</th><td><span class="tba">Pending registration</span></td></tr>
<tr><th>Publisher</th><td>LLP “Research Institute of Inclusive Engineering AR-I” (ТОО «Научно-исследовательский институт инклюзивного инжиниринга AR-I»), BIN 260740015035</td></tr>
<tr><th>Editor-in-Chief</th><td><?= $POL["editor_in_chief"] !== "" ? htmlspecialchars($POL["editor_in_chief"]) : 'Listed on each journal’s page' ?></td></tr>
<tr><th>Frequency</th><td><?= v($POL["frequency"]) ?></td></tr>
<tr><th>Languages of articles</th><td>English, Russian, Kazakh</td></tr>
<tr><th>Year founded</th><td>2026</td></tr>
<tr><th>Peer review</th><td>Double-blind, at least two reviewers</td></tr>
<tr><th>Access</th><td>Open access, CC BY 4.0 licence</td></tr>
<tr><th>DOI prefix</th><td><?= v($POL["doi_prefix"], "Pending Crossref membership") ?></td></tr>
<tr><th>Media registration certificate</th><td><?= v($POL["media_cert"]) ?></td></tr>
</table>
</section>

<section id="scope">
<h2>2. Aims and scope</h2>
<p>Each journal publishes new research results in its subject area. The journals serve researchers, engineers, university teachers and industry professionals. The detailed scope of each journal is given on its page:</p>
<ul><?php foreach ($journals as $file => $name) echo '<li><a href="' . htmlspecialchars($file) . '#aims">' . htmlspecialchars($name) . '</a></li>'; ?></ul>
<p>The journals publish research articles, reviews and short communications. Manuscripts outside the scope of a journal are returned to the authors without review.</p>
</section>

<section id="board">
<h2>3. Editorial boards</h2>
<p>The composition of each editorial board is approved by the publisher and is listed on the journal’s page, with each member’s role and affiliation. Members are listed only with their written consent.</p>
<ul><?php foreach ($journals as $file => $name) echo '<li><a href="' . htmlspecialchars($file) . '#editorial">' . htmlspecialchars($name) . '</a></li>'; ?></ul>
</section>

<section id="review">
<h2>4. Peer review process</h2>
<p>All research articles undergo double-blind peer review: authors and reviewers do not know each other’s names. At least two independent reviewers assess each article.</p>
<ol>
<li>The editorial office checks scope, formatting and text similarity. Time: up to <?= (int)$POL["days_initial_check"] ?> days.</li>
<li>The editor appoints reviewers who have no conflict of interest with the authors.</li>
<li>Reviewers assess novelty, methods, reliability of results, conclusions and clarity. Time: up to <?= (int)$POL["weeks_review"] ?> weeks.</li>
<li>The editor decides to accept, request revision, send for further review or reject.</li>
<li>Authors receive the decision and the reviewers’ comments. Time for revision: up to <?= (int)$POL["weeks_revision"] ?> weeks.</li>
<li>The Editor-in-Chief, or an editor they appoint, makes the final decision.</li>
</ol>
<p>An editor or board member who is an author of a manuscript, or who is related to or works with an author, takes no part in handling it. Another editor makes the decision and the reviewers are external to the authors’ institution.</p>
<p>Appeals may be submitted within <?= (int)$POL["days_appeal"] ?> days of the decision. They are considered by an editor who was not involved in the original decision.</p>
<p>The editorial office keeps review reports for at least <?= (int)$POL["years_keep_reports"] ?> years.</p>
</section>

<section id="ethics">
<h2>5. Publication ethics and malpractice statement</h2>
<p>The journals are guided by the principles of the <a href="https://publicationethics.org/core-practices" target="_blank" rel="noopener">Committee on Publication Ethics (COPE)</a>.</p>
<h3>Duties of authors</h3>
<ul>
<li>Submit original work that has not been published and is not under consideration elsewhere.</li>
<li>Present reliable data and provide them to the editors on request.</li>
<li>Properly cite the work of others and their own earlier work.</li>
<li>List as co-authors all those, and only those, who made a substantial contribution.</li>
<li>Disclose funding sources and conflicts of interest.</li>
<li>State ethics committee approval where research involved humans or animals.</li>
<li>Notify the editors promptly of any significant error.</li>
</ul>
<h3>Duties of editors</h3>
<ul>
<li>Evaluate manuscripts on scholarly content, regardless of the authors’ identity, origin or views.</li>
<li>Keep manuscripts confidential.</li>
<li>Withdraw from handling manuscripts where they have a conflict of interest.</li>
<li>Respond to every report of misconduct.</li>
</ul>
<h3>Duties of reviewers</h3>
<ul>
<li>Provide an objective, reasoned assessment on time.</li>
<li>Maintain confidentiality and make no use of manuscript material.</li>
<li>Report conflicts of interest and any similarity to other work.</li>
</ul>
<h3>Misconduct</h3>
<p>Misconduct includes plagiarism, falsification and fabrication of data, duplicate publication, splitting of results, unjustified authorship, and manipulation of peer review or citations.</p>
<p>Where misconduct is suspected, the editors ask the authors for an explanation, examine the evidence and, where necessary, inform the author’s institution. A manuscript is rejected; a published article is corrected or retracted.</p>
<h3>Corrections and retractions</h3>
<p>A correction is published if the error does not affect the conclusions. An article is retracted if its findings are unreliable or ethics were breached. The notice states the reason and links to the article. A retracted article remains online, marked “Retracted”.</p>
<h3>Complaints</h3>
<p>Complaints should be sent to <a href="mailto:<?= $email ?>"><?= $email ?></a>. The editorial office acknowledges receipt within <?= (int)$POL["days_complaint_ack"] ?> working days.</p>
</section>

<section id="plagiarism">
<h2>6. Plagiarism screening and use of AI</h2>
<p>Every manuscript is screened for text similarity<?= $POL["plagiarism_tool"] !== "" ? " with " . htmlspecialchars($POL["plagiarism_tool"]) : "" ?>. The editor considers the nature of any overlap, not only its percentage. Manuscripts containing unattributed text are returned or rejected.</p>
<ul>
<li>AI tools cannot be listed as authors.</li>
<li>Authors state in the article which AI tool they used and for what purpose. Basic spell-checking need not be declared.</li>
<li>Authors are fully responsible for the accuracy of text, data and references.</li>
<li>Using AI to create or alter experimental data or images of results is prohibited.</li>
<li>Reviewers and editors do not upload manuscripts to public AI services.</li>
</ul>
</section>

<section id="authors">
<h2>7. Author guidelines</h2>
<p>Manuscripts are submitted through the journal website: <a href="publish.php">Submit a manuscript</a>. File format: Word (.docx).</p>
<table>
<tr><th style="width:30%">Element</th><th>Requirement</th></tr>
<tr><td>Length</td><td><?= htmlspecialchars($POL["length"]) ?> words, excluding references</td></tr>
<tr><td>Title</td><td>Up to 20 words, in English and the language of the article</td></tr>
<tr><td>Authors</td><td>Full name, affiliation, country, email, ORCID</td></tr>
<tr><td>Abstract</td><td>150–250 words, in English and the language of the article</td></tr>
<tr><td>Keywords</td><td>5–7, in English and the language of the article</td></tr>
<tr><td>Structure</td><td>Introduction, materials and methods, results, discussion, conclusions</td></tr>
<tr><td>Figures</td><td>At least 300 dpi, with captions, cited in the text</td></tr>
<tr><td>Tables</td><td>Editable, with titles</td></tr>
<tr><td>Units</td><td>SI</td></tr>
<tr><td>References</td><td><?= htmlspecialchars($POL["ref_style"]) ?> style, in Roman script, with DOIs where available</td></tr>
</table>
<p>At the end of the article, authors state: the contribution of each author; funding; conflicts of interest; data availability; use of AI; acknowledgements, if any.</p>
<p>Cyrillic sources are transliterated into Roman script, with an English translation of the title in square brackets.</p>
<p>The manuscript is accompanied by a statement, signed by all authors, that the work is original and has not been submitted to another journal.</p>
</section>

<section id="open-access">
<h2>8. Open access policy</h2>
<p>All journals of NII AR-I are open access. All articles are freely available immediately upon publication, with no registration and no embargo. Users may read, download, copy, distribute, print, search or link to the full texts, and use them for any other lawful purpose, without asking prior permission from the publisher or the authors.</p>
</section>

<section id="license">
<h2>9. Copyright and licensing</h2>
<p>Authors retain copyright in their articles and grant the journal the right of first publication.</p>
<p>Articles are distributed under the <a href="https://creativecommons.org/licenses/by/4.0/" target="_blank" rel="noopener">Creative Commons Attribution 4.0 International licence (CC BY 4.0)</a>. It permits copying, distribution and adaptation, including for commercial purposes, provided the authors, source, licence and any changes are indicated.</p>
<p>Authors may post the published version in repositories and on personal pages with a link to the journal and the DOI.</p>
</section>

<section id="charges">
<h2>10. Article processing charges</h2>
<p>Submission and peer review are free. <?php if ($apc !== ""): ?>The charge for publishing an accepted article is <?= htmlspecialchars($apc) ?>; it is requested only after the article has been accepted. <?php endif; ?>There are no other charges.</p>
<p>Authors who cannot pay may request a full or partial waiver by email before or after acceptance. Ability to pay does not affect the publication decision: editors and reviewers do not see payment information.</p>
</section>

<section id="schedule">
<h2>11. Publication schedule</h2>
<?php if ($POL["schedule"]): ?>
<table>
<tr><th>Issue</th><th>Submission deadline</th><th>Publication date</th></tr>
<?php foreach ($POL["schedule"] as $r): ?>
<tr><td><?= htmlspecialchars($r[0]) ?></td><td><?= htmlspecialchars($r[1]) ?></td><td><?= htmlspecialchars($r[2]) ?></td></tr>
<?php endforeach; ?>
</table>
<?php else: ?>
<p><span class="tba">The schedule of issues will be announced here.</span> Manuscripts are accepted continuously.</p>
<?php endif; ?>
</section>

<section id="archive">
<h2>12. Archive and preservation</h2>
<p>The <a href="archive.php">archive page</a> contains all issues. Each article has its own page with the title, authors, abstract, keywords, dates of receipt, acceptance and publication, DOI, references and full text in PDF.</p>
<p>Long-term preservation: <?= v($POL["preservation"]) ?>.</p>
</section>

<section id="contacts">
<h2>13. Contacts</h2>
<table>
<tr><th style="width:30%">Publisher</th><td>LLP “Research Institute of Inclusive Engineering AR-I”</td></tr>
<tr><th>Address</th><td><?= htmlspecialchars($POL["address"]) ?></td></tr>
<?php if ($POL["contact_person"] !== ""): ?><tr><th>Contact person</th><td><?= htmlspecialchars($POL["contact_person"]) ?></td></tr><?php endif; ?>
<tr><th>Email</th><td><a href="mailto:<?= $email ?>"><?= $email ?></a></td></tr>
<?php if ($POL["phone"] !== ""): ?><tr><th>Telephone</th><td><?= htmlspecialchars($POL["phone"]) ?></td></tr><?php endif; ?>
<tr><th>Website</th><td><a href="https://nii-arai-publishhouse.kz/">nii-arai-publishhouse.kz</a></td></tr>
</table>
<p>Names and email addresses entered on this website are used only for the work of the journals and are not passed to third parties for other purposes.</p>
</section>
</main>
</div>
</body>
</html>
