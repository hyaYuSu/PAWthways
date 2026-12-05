<?php
require __DIR__ . '/includes/csrf.php';
require __DIR__ . '/config/db.php';

if (!empty($_SESSION['person_id'])) {
    header('Location: dashboard.php');
    exit;
}

function volunteer_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$values = [
    'full_name' => '',
    'email' => '',
    'contact_number' => '',
    'area' => '',
    'availability' => '',
    'experience' => '',
];
$error = '';
$submitted = isset($_GET['submitted']) && $_GET['submitted'] === '1';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pawthways_verify_csrf();

    foreach ($values as $field => $unused) {
        $values[$field] = trim((string)($_POST[$field] ?? ''));
    }
    $password = (string)($_POST['password'] ?? '');
    $confirmPassword = (string)($_POST['confirm_password'] ?? '');

    if ($values['full_name'] === '' || strlen($values['full_name']) > 100) {
        $error = 'Enter your name (up to 100 characters).';
    } elseif (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 254) {
        $error = 'Enter a valid email address.';
    } elseif ($values['contact_number'] === '' || strlen($values['contact_number']) > 30) {
        $error = 'Enter a contact number (up to 30 characters).';
    } elseif ($values['area'] === '' || strlen($values['area']) > 100) {
        $error = 'Enter your area in Davao City.';
    } elseif ($values['availability'] === '' || strlen($values['availability']) > 160) {
        $error = 'Tell us when you are generally available (up to 160 characters).';
    } elseif (strlen($values['experience']) > 4000) {
        $error = 'Keep your experience note under 4,000 characters.';
    } elseif (strlen($password) < 8) {
        $error = 'Choose a password with at least 8 characters.';
    } elseif ($password !== $confirmPassword) {
        $error = 'The password and confirmation do not match.';
    } else {
        $personCheck = $pdo->prepare('SELECT person_id FROM `Person` WHERE email = ? LIMIT 1');
        $personCheck->execute([$values['email']]);
        $pendingCheck = $pdo->prepare(
            "SELECT application_id FROM `VolunteerApplication`
             WHERE email = ? AND application_status = 'Pending' LIMIT 1"
        );
        $pendingCheck->execute([$values['email']]);

        if ($personCheck->fetchColumn()) {
            $error = 'An account already uses that email. Sign in or contact a Pawthways administrator.';
        } elseif ($pendingCheck->fetchColumn()) {
            $error = 'An application using that email is already awaiting review.';
        } else {
            try {
                $insert = $pdo->prepare(
                    'INSERT INTO `VolunteerApplication`
                        (full_name, email, contact_number, area, availability,
                         experience, password_hash)
                     VALUES (?, ?, ?, ?, ?, ?, ?)'
                );
                $insert->execute([
                    $values['full_name'],
                    $values['email'],
                    $values['contact_number'],
                    $values['area'],
                    $values['availability'],
                    $values['experience'] === '' ? null : $values['experience'],
                    password_hash($password, PASSWORD_DEFAULT),
                ]);
                header('Location: volunteer_signup.php?submitted=1');
                exit;
            } catch (PDOException $exception) {
                $error = 'Your application could not be submitted. Check the details and try again.';
            }
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Volunteer with Pawthways</title>
    <link rel="stylesheet" href="assets/css/home.css">
</head>
<body>
    <?php require __DIR__ . '/includes/site_header.php'; ?>

    <main class="report-main volunteer-application-main">
        <?php if ($submitted): ?>
            <section class="report-confirmation">
                <p class="eyebrow">Application received</p>
                <h1>Thank you for applying.</h1>
                <p>A Coordinator or Administrator will review your application and group placement.</p>
                <div class="confirmation-reference">
                    Your account will be available after approval and assignment to a rescue group.
                </div>
                <a class="primary-button" href="index.php">Back to homepage</a>
            </section>
        <?php else: ?>
            <div class="report-heading">
                <p class="eyebrow">Volunteer application</p>
                <h1>Volunteer with Pawthways</h1>
                <p>Tell us a little about yourself and when you can help with rescue work in Davao City.</p>
            </div>

            <section class="report-form-wrap">
                <?php if ($error !== ''): ?>
                    <p class="form-error" role="alert"><?= volunteer_e($error) ?></p>
                <?php endif; ?>

                <form method="post" action="volunteer_signup.php" novalidate>
                    <input type="hidden" name="_csrf" value="<?= volunteer_e(pawthways_csrf_token()) ?>">
                    <div class="report-grid">
                        <div class="report-field">
                            <label for="full_name">Full Name *</label>
                            <input id="full_name" name="full_name" maxlength="100" required value="<?= volunteer_e($values['full_name']) ?>">
                        </div>
                        <div class="report-field">
                            <label for="email">Email Address *</label>
                            <input id="email" name="email" type="email" maxlength="254" required value="<?= volunteer_e($values['email']) ?>">
                        </div>
                        <div class="report-field">
                            <label for="contact_number">Contact Number *</label>
                            <input id="contact_number" name="contact_number" maxlength="30" required value="<?= volunteer_e($values['contact_number']) ?>">
                        </div>
                        <div class="report-field">
                            <label for="area">Area in Davao City *</label>
                            <input id="area" name="area" maxlength="100" required value="<?= volunteer_e($values['area']) ?>" placeholder="For example: Buhangin">
                        </div>
                        <div class="report-field full">
                            <label for="availability">Availability *</label>
                            <input id="availability" name="availability" maxlength="160" required value="<?= volunteer_e($values['availability']) ?>" placeholder="For example: Weekends, daytime">
                        </div>
                        <div class="report-field full">
                            <label for="experience">Relevant Experience or Note</label>
                            <textarea id="experience" name="experience" rows="4" maxlength="4000"><?= volunteer_e($values['experience']) ?></textarea>
                        </div>
                        <div class="report-field">
                            <label for="password">Create Password *</label>
                            <input id="password" name="password" type="password" minlength="8" required autocomplete="new-password">
                            <small>At least 8 characters. Your account stays inactive until approved.</small>
                        </div>
                        <div class="report-field">
                            <label for="confirm_password">Confirm Password *</label>
                            <input id="confirm_password" name="confirm_password" type="password" minlength="8" required autocomplete="new-password">
                        </div>
                    </div>
                    <p class="muted">Submitting this form requests a Volunteer account. It does not grant access until a Coordinator or Administrator approves your application and assigns a rescue group.</p>
                    <div class="report-actions">
                        <button class="primary-button" type="submit">Submit Application</button>
                        <a class="outline-button" href="index.php">Cancel</a>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </main>

    <footer class="public-footer">
        <strong>Pawthways &bull; Rescue &bull; Care &bull; Together</strong>
    </footer>
</body>
</html>