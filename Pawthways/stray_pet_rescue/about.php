<?php
require __DIR__ . '/includes/auth.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>About Pawthways</title>
    <link rel="stylesheet" href="assets/css/home.css">
</head>
<body>
    <?php require __DIR__ . '/includes/site_header.php'; ?>

    <main class="about-main">
        <section class="about-intro">
            <p class="eyebrow">About Pawthways</p>
            <h1>A clearer path from report to rescue.</h1>
            <p>
                Pawthways is an animal rescue and case coordination system for Davao City.
                It helps community members report animals in need and gives rescue staff
                a shared way to review, coordinate, and follow each case.
            </p>
        </section>

        <section class="about-section">
            <div class="about-section-heading">
                <p class="eyebrow">The process</p>
                <h2>How Pawthways works</h2>
            </div>
            <div class="about-steps">
                <article>
                    <span>01</span>
                    <h3>Report</h3>
                    <p>Share where an animal was seen, when it was spotted, and what kind of help it may need.</p>
                </article>
                <article>
                    <span>02</span>
                    <h3>Review</h3>
                    <p>A coordinator reviews the report, checks the details, and moves verified cases forward.</p>
                </article>
                <article>
                    <span>03</span>
                    <h3>Coordinate</h3>
                    <p>A rescue group and volunteer can coordinate the response and record the case outcome.</p>
                </article>
            </div>
        </section>

        <section class="about-details">
            <article>
                <p class="eyebrow">Our purpose</p>
                <h2>Keep rescue information organized.</h2>
                <p>
                    Reports, assignments, status changes, and outcomes belong to one case record.
                    This helps staff see what has happened and what still needs attention.
                </p>
            </article>
            <article>
                <p class="eyebrow">The community</p>
                <h2>Bring the right people together.</h2>
                <p>
                    Public reporters can submit a case without an account. Coordinators manage case
                    review and assignments, while volunteers see the cases assigned to them.
                </p>
            </article>
        </section>

        <section class="about-area">
            <p class="eyebrow">Our focus</p>
            <h2>Supporting animal rescue coordination in Davao City.</h2>
            <p>
                Pawthways is designed around local case information, including the animal's area,
                sighting details, urgency, and the steps taken by the rescue team.
            </p>
            <a class="primary-button" href="cases/create.php">Report a Case</a>
        </section>
    </main>

    <footer class="public-footer">
        <strong>Pawthways &bull; Rescue &bull; Care &bull; Together</strong>
    </footer>
</body>
</html>