<?php

require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/csrf.php';
require __DIR__ . '/config/db.php';

if (!empty($_SESSION['person_id'])) {
    header('Location: dashboard.php');
    exit;
}

$allowedRoles = ['Coordinator', 'Volunteer', 'Administrator'];
$email = '';
$selectedRole = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pawthways_verify_csrf();
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $selectedRole = trim($_POST['role'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Enter a valid email address.';
    } elseif ($password === '') {
        $error = 'Enter your password.';
    } elseif (!in_array($selectedRole, $allowedRoles, true)) {
        $error = 'Choose your staff role.';
    } else {
        $statement = $pdo->prepare(
            'SELECT p.person_id, p.name, p.email, p.password_hash,
                    p.is_active, r.role_name
             FROM `Person` p
             JOIN `Role` r ON r.role_id = p.role_id
             WHERE p.email = ?
             LIMIT 1'
        );

        $statement->execute([$email]);
        $person = $statement->fetch();

        if (
            $person &&
            (int)$person['is_active'] === 1 &&
            password_verify($password, $person['password_hash']) &&
            $person['role_name'] === $selectedRole
        ) {
            session_regenerate_id(true);

            $_SESSION['person_id'] = $person['person_id'];
            $_SESSION['name'] = $person['name'];
            $_SESSION['role'] = $person['role_name'];
            $_SESSION['login_message'] =
                'You are signed in as ' . $person['role_name'] . '.';

            header('Location: dashboard.php');
            exit;
        }

        $error = 'The email, password, or selected role is incorrect.';
    }
}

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
    <title>Staff Login | Pawthways</title>
    <link rel="stylesheet" href="assets/css/home.css">
</head>
<body>
    <?php require __DIR__ . '/includes/site_header.php'; ?>
    <main class="login-page">
        <div class="login-container">


            <section class="login-card">
                <p class="eyebrow">Staff workspace</p>
                <h1>Welcome Back</h1>
                <p class="login-intro">
                    Access your rescue management workspace.
                </p>

                <?php if ($error !== ''): ?>
                    <div class="login-error" role="alert">
                        <?= e($error) ?>
                    </div>
                <?php endif; ?>

                <form method="post" action="login.php">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <div class="login-field">
                        <label for="email">Email Address</label>
                        <input
                            id="email"
                            name="email"
                            type="email"
                            value="<?= e($email) ?>"
                            autocomplete="username"
                            required
                        >
                    </div>

                    <div class="login-field">
                        <label for="password">Password</label>
                        <div class="password-row">
                            <input
                                id="password"
                                name="password"
                                type="password"
                                autocomplete="current-password"
                                required
                            >
                            <button
                                class="password-toggle"
                                id="togglePassword"
                                type="button"
                                aria-pressed="false"
                            >Show</button>
                        </div>
                    </div>

                    <div class="login-field">
                        <label for="role">Staff Role</label>
                        <select id="role" name="role" required>
                            <option value="">Choose your role</option>
                            <?php foreach ($allowedRoles as $option): ?>
                                <option
                                    value="<?= e($option) ?>"
                                    <?= $selectedRole === $option ? 'selected' : '' ?>
                                >
                                    <?= e($option) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <button class="primary-button login-submit" type="submit">
                        Login
                    </button>
                </form>

                <a class="login-back" href="index.php">Back to Homepage</a>
            </section>
        </div>
    </main>

    <script>
        const passwordInput = document.getElementById('password');
        const toggleButton = document.getElementById('togglePassword');

        toggleButton.addEventListener('click', function () {
            const showing = passwordInput.type === 'text';
            passwordInput.type = showing ? 'password' : 'text';
            toggleButton.textContent = showing ? 'Show' : 'Hide';
            toggleButton.setAttribute('aria-pressed', String(!showing));
        });
    </script>
</body>
</html>