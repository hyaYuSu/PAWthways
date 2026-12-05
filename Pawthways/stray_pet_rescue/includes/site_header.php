<?php
require_once __DIR__ . '/csrf.php';
$navScript = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? '/'));
if (preg_match('#^(.*?)/(?:cases|reports|admin)/[^/]+$#', $navScript, $navMatch)) {
    $navBase = rtrim($navMatch[1], '/');
} else {
    $navBase = rtrim(str_replace('\\', '/', dirname($navScript)), '/');
}
$navHome = ($navBase === '' ? '' : $navBase) . '/index.php';
$navRole = (string)($_SESSION['role'] ?? '');
$navName = (string)($_SESSION['name'] ?? 'Staff account');
$navLoggedIn = !empty($_SESSION['person_id']);
$navPath = substr($navScript, strlen($navBase));
$navPath = $navPath === '' ? '/' : $navPath;
$navPublic = in_array($navPath, ['/index.php', '/login.php', '/about.php', '/cases/create.php', '/volunteer_signup.php'], true);

$navActive = match ($navPath) {
    '/dashboard.php' => 'dashboard',
    '/cases/index.php' => (($_GET['status'] ?? '') === 'Claimed' ? 'assignments' : 'cases'),
    '/cases/view.php' => 'cases',
    '/cases/my_assignments.php' => 'assignments',
    '/reports/index.php' => 'reports',
    '/admin/users.php' => 'people',
    '/cases/create.php' => 'report',
    '/about.php' => 'about',
    '/volunteer_signup.php' => 'volunteer',
    '/admin/volunteer_applications.php' => 'applications',
    default => '',
};

$navItems = [];
if ($navLoggedIn) {
    $navItems[] = ['Dashboard', 'dashboard.php', 'dashboard'];

    if ($navRole === 'Administrator') {
        $navItems[] = ['Rescue Cases', 'cases/index.php', 'cases'];
        $navItems[] = ['Reports', 'reports/index.php', 'reports'];
        $navItems[] = ['People & Groups', 'admin/users.php', 'people'];
        $navItems[] = ['Volunteer Applications', 'admin/volunteer_applications.php', 'applications'];
    } elseif ($navRole === 'Coordinator') {
        $navItems[] = ['Rescue Cases', 'cases/index.php', 'cases'];
        $navItems[] = ['Assignments', 'cases/index.php?status=Claimed', 'assignments'];
        $navItems[] = ['Reports', 'reports/index.php', 'reports'];
        $navItems[] = ['Volunteer Applications', 'admin/volunteer_applications.php', 'applications'];
    } elseif ($navRole === 'Volunteer') {
        $navItems[] = ['My Assignments', 'cases/my_assignments.php', 'assignments'];
    }

    $navItems[] = ['About', 'about.php', 'about'];
}

if (!function_exists('paw_nav_escape')) {
    function paw_nav_escape($value): string
    {
        return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
    }
}
$navUrl = static function (string $path) use ($navBase): string {
    return ($navBase === '' ? '' : $navBase) . '/' . ltrim($path, '/');
};
?>
<header class="site-header<?= $navPublic ? ' public-header' : '' ?>">
    <a class="brand<?= $navPublic ? ' public-brand' : '' ?>" href="<?= paw_nav_escape($navHome) ?>">Pawthways</a>
    <nav class="primary-nav<?= $navPublic ? ' public-nav' : '' ?>" aria-label="Main navigation">
        <?php if ($navPublic && !$navLoggedIn): ?>
            <a href="<?= paw_nav_escape($navUrl('cases/create.php')) ?>"<?= $navActive === 'report' ? ' aria-current="page"' : '' ?>>Report a Case</a>
            <a href="<?= paw_nav_escape($navUrl('about.php')) ?>"<?= $navActive === 'about' ? ' aria-current="page"' : '' ?>>About</a>
            <a href="<?= paw_nav_escape($navUrl('volunteer_signup.php')) ?>"<?= $navActive === 'volunteer' ? ' aria-current="page"' : '' ?>>Volunteer</a>
        <?php endif; ?>

        <?php foreach ($navItems as [$navLabel, $navTarget, $navKey]): ?>
            <a class="<?= $navLoggedIn ? 'nav-link' : '' ?><?= $navActive === $navKey ? ' active' : '' ?>"
               href="<?= paw_nav_escape($navUrl($navTarget)) ?>"<?= $navActive === $navKey ? ' aria-current="page"' : '' ?>>
                <?= paw_nav_escape($navLabel) ?>
            </a>
        <?php endforeach; ?>

        <?php if ($navLoggedIn): ?>
            <details class="profile-menu">
                <summary><?= paw_nav_escape($navName) ?></summary>
                <div class="profile-menu-content">
                    <strong class="profile-name"><?= paw_nav_escape($navName) ?></strong>
                    <span class="profile-role"><?= paw_nav_escape($navRole) ?></span>
                    <span class="profile-divider" aria-hidden="true"></span>
                    <form method="post" action="<?= paw_nav_escape($navUrl('logout.php')) ?>">
                        <input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                        <button class="logout-button" type="submit">Log out</button>
                    </form>
                </div>
            </details>
        <?php elseif ($navPublic): ?>
            <a class="login-link" href="<?= paw_nav_escape($navUrl('login.php')) ?>">Login</a>
        <?php endif; ?>
    </nav>
</header>
