<?php
require __DIR__ . '/includes/auth.php';

$isLoggedIn = !empty($_SESSION['person_id']);
$staffName = $_SESSION['name'] ?? '';
$staffRole = $_SESSION['role'] ?? '';

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Pawthways | Stray Pet Rescue</title>
    <link rel="stylesheet" href="assets/css/home.css">
</head>
<body>
    <?php require __DIR__ . '/includes/site_header.php'; ?>

    <main>
        <section class="hero">
            <div class="hero-copy">
                <h1>Every paw<br>deserves a<br><span>safe home.</span></h1>
                <p>Report, rescue, and support animals in Davao City.</p>
                <a class="primary-button" href="cases/create.php">Report a Case</a>
            </div>
        </section>

        <section class="home-bottom">
            <div>
                <h2>How it works</h2>
                <p>Pawthways brings community reports and rescue coordination together in one place.</p>
                <a href="about.php">Learn more about Pawthways</a>
<?php if (!$isLoggedIn): ?>
                <p><a class="volunteer-link" href="volunteer_signup.php">Apply to volunteer</a></p>
                <?php endif; ?>
            </div>
        </section>
    </main>

    <footer class="public-footer">
        <strong>Pawthways &bull; Rescue &bull; Care &bull; Together</strong>
    </footer>
</body>
</html>