<?php

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/csrf.php';
require_login();

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

if (($_SESSION['role'] ?? '') !== 'Administrator') {
    http_response_code(403);
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>Access Restricted | Pawthways</title>
        <link rel="stylesheet" href="../assets/css/style.css">
    </head>
    <body>
        <?php require __DIR__ . '/../includes/site_header.php'; ?>
        <main class="page directory-page">
            <section class="directory-empty">
                <h1>Access Restricted</h1>
                <p>You do not have permission to manage staff accounts.</p>
                <p><a class="text-link" href="../dashboard.php">Return to Dashboard</a></p>
            </section>
        </main>
    </body>
    </html>
    <?php
    exit;
}

require __DIR__ . '/../config/db.php';

$error = '';
$success = isset($_GET['saved']) ? 'Changes saved.' : '';
$activeTab = ($_GET['tab'] ?? 'groups') === 'staff' ? 'staff' : 'groups';

function redirectToTab(string $tab): void
{
    header('Location: users.php?saved=1&tab=' . urlencode($tab));
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pawthways_verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $password = $_POST['password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';
        $roleId = (int)($_POST['role_id'] ?? 0);
        $groupId = ($_POST['group_id'] ?? '') === ''
            ? null
            : (int)$_POST['group_id'];

        $roleQuery = $pdo->prepare(
            'SELECT role_name FROM `Role` WHERE role_id = ?'
        );
        $roleQuery->execute([$roleId]);
        $roleName = $roleQuery->fetchColumn();

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a name and valid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'The password must be at least 8 characters.';
        } elseif ($password !== $confirmPassword) {
            $error = 'The password and confirmation do not match.';
        } elseif (!$roleName || !in_array(
            $roleName,
            ['Coordinator', 'Volunteer', 'Administrator'],
            true
        )) {
            $error = 'Choose a valid staff role.';
        } elseif ($roleName === 'Volunteer' && $groupId === null) {
            $error = 'Choose a rescue group for a Volunteer.';
        } else {
            if ($roleName === 'Volunteer') {
                $groupCheck = $pdo->prepare(
                    'SELECT group_id FROM `RescueGroup`
                     WHERE group_id = ? AND is_active = 1'
                );
                $groupCheck->execute([$groupId]);

                if (!$groupCheck->fetchColumn()) {
                    $error = 'Choose an active rescue group for a Volunteer.';
                }
            }

            if ($error === '') {
                try {
                    $insert = $pdo->prepare(
                        'INSERT INTO `Person`
                            (role_id, group_id, name, email, password_hash)
                         VALUES (?, ?, ?, ?, ?)'
                    );
                    $insert->execute([
                        $roleId,
                        $groupId,
                        $name,
                        $email,
                        password_hash($password, PASSWORD_DEFAULT),
                    ]);

                    redirectToTab('staff');
                } catch (PDOException $exception) {
                    $error = 'The account could not be created. Check whether that email is already in use.';
                    $activeTab = 'staff';
                }
            }
        }

        $activeTab = 'staff';
    } elseif ($action === 'edit_user') {
        $personId = (int)($_POST['person_id'] ?? 0);
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $roleId = (int)($_POST['role_id'] ?? 0);
        $groupId = ($_POST['group_id'] ?? '') === ''
            ? null
            : (int)$_POST['group_id'];

        $roleQuery = $pdo->prepare(
            'SELECT role_name FROM `Role` WHERE role_id = ?'
        );
        $roleQuery->execute([$roleId]);
        $newRole = $roleQuery->fetchColumn();

        $targetQuery = $pdo->prepare(
            'SELECT r.role_name, p.is_active
             FROM `Person` p
             JOIN `Role` r ON r.role_id = p.role_id
             WHERE p.person_id = ?'
        );
        $targetQuery->execute([$personId]);
        $target = $targetQuery->fetch();

        if ($personId < 1 || !$target) {
            $error = 'Staff account not found.';
        } elseif ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a staff name and valid email address.';
        } elseif (!$newRole || !in_array(
            $newRole,
            ['Coordinator', 'Volunteer', 'Administrator'],
            true
        )) {
            $error = 'Choose a valid staff role.';
        } elseif ($newRole === 'Volunteer' && $groupId === null) {
            $error = 'Choose an active rescue group for a Volunteer.';
        } else {
            if ($newRole === 'Volunteer') {
                $groupCheck = $pdo->prepare(
                    'SELECT group_id FROM `RescueGroup`
                     WHERE group_id = ? AND is_active = 1'
                );
                $groupCheck->execute([$groupId]);

                if (!$groupCheck->fetchColumn()) {
                    $error = 'Choose an active rescue group for a Volunteer.';
                }
            }

            if (
                $error === '' &&
                $target['role_name'] === 'Administrator' &&
                (int)$target['is_active'] === 1 &&
                $newRole !== 'Administrator'
            ) {
                $activeAdminCount = (int)$pdo->query(
                    'SELECT COUNT(*)
                     FROM `Person` p
                     JOIN `Role` r ON r.role_id = p.role_id
                     WHERE r.role_name = "Administrator"
                       AND p.is_active = 1'
                )->fetchColumn();

                if ($activeAdminCount <= 1) {
                    $error = 'You cannot change the role of the last active Administrator.';
                }
            }

            if ($error === '') {
                try {
                    $update = $pdo->prepare(
                        'UPDATE `Person`
                         SET name = ?, email = ?, role_id = ?, group_id = ?
                         WHERE person_id = ?'
                    );
                    $update->execute([$name, $email, $roleId, $groupId, $personId]);

                    redirectToTab('staff');
                } catch (PDOException $exception) {
                    $error = 'The account could not be updated. Check whether that email is already in use.';
                }
            }
        }

        $activeTab = 'staff';
    } elseif ($action === 'set_active') {
        $personId = (int)($_POST['person_id'] ?? 0);
        $newActive = (int)($_POST['is_active'] ?? -1);

        if (!in_array($newActive, [0, 1], true)) {
            $error = 'Choose a valid account status.';
        } elseif ($personId === (int)$_SESSION['person_id'] && $newActive === 0) {
            $error = 'You cannot deactivate your own account.';
        } else {
            $targetQuery = $pdo->prepare(
                'SELECT r.role_name, p.is_active
                 FROM `Person` p
                 JOIN `Role` r ON r.role_id = p.role_id
                 WHERE p.person_id = ?'
            );
            $targetQuery->execute([$personId]);
            $target = $targetQuery->fetch();

            if (!$target) {
                $error = 'Account not found.';
            } elseif (
                $target['role_name'] === 'Administrator' &&
                (int)$target['is_active'] === 1 &&
                $newActive === 0
            ) {
                $adminCount = (int)$pdo->query(
                    'SELECT COUNT(*)
                     FROM `Person` p
                     JOIN `Role` r ON r.role_id = p.role_id
                     WHERE r.role_name = "Administrator"
                       AND p.is_active = 1'
                )->fetchColumn();

                if ($adminCount <= 1) {
                    $error = 'You cannot deactivate the last active Administrator.';
                }
            }

            if ($error === '') {
                $update = $pdo->prepare(
                    'UPDATE `Person` SET is_active = ? WHERE person_id = ?'
                );
                $update->execute([$newActive, $personId]);

                redirectToTab('staff');
            }
        }

        $activeTab = 'staff';
    } elseif ($action === 'create_group' || $action === 'edit_group') {
        $groupId = (int)($_POST['group_id'] ?? 0);
        $groupName = trim($_POST['group_name'] ?? '');
        $contactPerson = trim($_POST['contact_person'] ?? '');
        $contactEmail = trim($_POST['contact_email'] ?? '');
        $contactPhone = trim($_POST['contact_phone'] ?? '');
        $area = trim($_POST['area'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $groupStatus = $_POST['group_status'] ?? 'Active';

        if ($action === 'edit_group' && $groupId < 1) {
            $error = 'Choose a valid rescue group.';
        } elseif (
            $groupName === '' ||
            $contactPerson === '' ||
            $contactPhone === '' ||
            $area === ''
        ) {
            $error = 'Enter the group name, contact person, phone, and area.';
        } elseif (
            $contactEmail !== '' &&
            !filter_var($contactEmail, FILTER_VALIDATE_EMAIL)
        ) {
            $error = 'Enter a valid contact email address.';
        } elseif (!in_array($groupStatus, ['Active', 'Inactive'], true)) {
            $error = 'Choose a valid group status.';
        } else {
            try {
                if ($action === 'create_group') {
                    $groupQuery = $pdo->prepare(
                        'INSERT INTO `RescueGroup`
                            (group_name, contact_person, contact_email,
                             contact_phone, area, description, is_active)
                         VALUES (?, ?, ?, ?, ?, ?, ?)'
                    );
                    $groupQuery->execute([
                        $groupName,
                        $contactPerson,
                        $contactEmail === '' ? null : $contactEmail,
                        $contactPhone,
                        $area,
                        $description === '' ? null : $description,
                        $groupStatus === 'Active' ? 1 : 0,
                    ]);
                } else {
                    $groupQuery = $pdo->prepare(
                        'UPDATE `RescueGroup`
                         SET group_name = ?, contact_person = ?,
                             contact_email = ?, contact_phone = ?,
                             area = ?, description = ?, is_active = ?
                         WHERE group_id = ?'
                    );
                    $groupQuery->execute([
                        $groupName,
                        $contactPerson,
                        $contactEmail === '' ? null : $contactEmail,
                        $contactPhone,
                        $area,
                        $description === '' ? null : $description,
                        $groupStatus === 'Active' ? 1 : 0,
                        $groupId,
                    ]);
                }

                redirectToTab('groups');
            } catch (PDOException $exception) {
                $error = 'The group could not be saved. Check whether its name is already in use.';
                $activeTab = 'groups';
            }
        }

        $activeTab = 'groups';
    } elseif ($action === 'set_group_active') {
        $groupId = (int)($_POST['group_id'] ?? 0);
        $newActive = (int)($_POST['is_active'] ?? -1);

        if ($groupId < 1 || !in_array($newActive, [0, 1], true)) {
            $error = 'Choose a valid group status.';
        } else {
            $updateGroup = $pdo->prepare(
                'UPDATE `RescueGroup` SET is_active = ? WHERE group_id = ?'
            );
            $updateGroup->execute([$newActive, $groupId]);

            redirectToTab('groups');
        }

        $activeTab = 'groups';
    }
}

$roles = $pdo->query(
    'SELECT role_id, role_name
     FROM `Role`
     WHERE role_name IN ("Coordinator", "Volunteer", "Administrator")
     ORDER BY role_name'
)->fetchAll();

$groups = $pdo->query(
    'SELECT group_id, group_name, contact_person, contact_email,
            contact_phone, area, description, is_active
     FROM `RescueGroup`
     ORDER BY group_name'
)->fetchAll();

$staffSearch = substr(trim((string)($_GET['q'] ?? '')), 0, 100);
$staffRoleFilter = (string)($_GET['role'] ?? '');
$staffStatusFilter = (string)($_GET['status'] ?? '');

$validRoles = array_column($roles, 'role_name');
if (!in_array($staffRoleFilter, $validRoles, true)) {
    $staffRoleFilter = '';
}
if (!in_array($staffStatusFilter, ['active', 'inactive'], true)) {
    $staffStatusFilter = '';
}

$staffWhere = [
    "r.role_name IN ('Coordinator', 'Volunteer', 'Administrator')"
];
$staffParams = [];

if ($staffSearch !== '') {
    $staffWhere[] = '(p.name LIKE ? OR p.email LIKE ?)';
    $searchPattern = '%' . $staffSearch . '%';
    $staffParams[] = $searchPattern;
    $staffParams[] = $searchPattern;
}
if ($staffRoleFilter !== '') {
    $staffWhere[] = 'r.role_name = ?';
    $staffParams[] = $staffRoleFilter;
}
if ($staffStatusFilter !== '') {
    $staffWhere[] = 'p.is_active = ?';
    $staffParams[] = $staffStatusFilter === 'active' ? 1 : 0;
}

$staffWhereSql = $staffWhere ? ' WHERE ' . implode(' AND ', $staffWhere) : '';

$staffQuery = $pdo->prepare(
    'SELECT p.person_id, p.name, p.email, p.is_active, p.created_at,
            p.role_id, p.group_id, r.role_name, g.group_name
     FROM `Person` p
     JOIN `Role` r ON r.role_id = p.role_id
     LEFT JOIN `RescueGroup` g ON g.group_id = p.group_id'
     . $staffWhereSql .
    ' ORDER BY p.name'
);
$staffQuery->execute($staffParams);
$users = $staffQuery->fetchAll();

$staffSummary = $pdo->query(
    'SELECT COUNT(*) AS total_staff,
            COALESCE(SUM(CASE WHEN p.is_active = 1 THEN 1 ELSE 0 END), 0)
                AS active_accounts,
            COALESCE(SUM(CASE WHEN p.is_active = 0 THEN 1 ELSE 0 END), 0)
                AS inactive_accounts
     FROM `Person` p
     JOIN `Role` r ON r.role_id = p.role_id
     WHERE r.role_name IN ("Coordinator", "Volunteer", "Administrator")'
)->fetch();

$tabUrl = 'users.php?tab=' . urlencode($activeTab);
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>People &amp; Rescue Groups | Pawthways</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
        <?php require __DIR__ . '/../includes/site_header.php'; ?>

<main class="page directory-page">
    <section class="welcome-row directory-heading">
        <div>
            <p class="eyebrow">Administrator workspace</p>
            <h1><?= $activeTab === 'staff' ? 'Staff Account Management' : 'People & Rescue Groups' ?></h1>
            <p class="welcome-copy">
                <?= $activeTab === 'staff'
                    ? 'Manage access to the Pawthways staff workspace.'
                    : 'Manage the people and organizations working together to help animals.' ?>
            </p>
        </div>

        <?php if ($activeTab === 'groups'): ?>
            <button class="button" type="button" id="open-group-dialog">Add Rescue Group</button>
        <?php else: ?>
            <button class="button" type="button" id="open-staff-dialog">Create Staff Account</button>
        <?php endif; ?>
    </section>

    <?php if ($error !== ''): ?>
        <p class="directory-message directory-error"><?= e($error) ?></p>
    <?php endif; ?>
    <?php if ($success !== ''): ?>
        <p class="directory-message directory-success"><?= e($success) ?></p>
    <?php endif; ?>

    <nav class="directory-tabs" aria-label="People and group sections">
        <a class="directory-tab <?= $activeTab === 'groups' ? 'active' : '' ?>"
           href="users.php?tab=groups">Rescue Groups</a>
        <a class="directory-tab <?= $activeTab === 'staff' ? 'active' : '' ?>"
           href="users.php?tab=staff">Staff Directory</a>
    </nav>

    <?php if ($activeTab === 'groups'): ?>
        <section class="directory-panel">
            <div class="directory-section-heading">
                <div>
                    <h2>Registered Rescue Groups</h2>
                    <p>Group records and their current contact information.</p>
                </div>
                <label class="directory-search-label" for="group-search">Search groups</label>
                <input class="directory-search" id="group-search" type="search"
                       placeholder="Search by name, contact, or area">
            </div>

            <?php if (!$groups): ?>
                <div class="directory-empty">
                    <h3>No rescue groups yet</h3>
                    <p>Add a group to start building the directory.</p>
                </div>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table directory-table" id="groups-table">
                        <thead>
                            <tr>
                                <th>Group Name</th>
                                <th>Contact Person</th>
                                <th>Contact Information</th>
                                <th>Area</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($groups as $group): ?>
                                <?php $isGroupActive = (int)$group['is_active'] === 1; ?>
                                <tr data-directory-row data-search="<?= e(strtolower(
                                    $group['group_name'] . ' ' .
                                    ($group['contact_person'] ?? '') . ' ' .
                                    ($group['contact_email'] ?? '') . ' ' .
                                    ($group['contact_phone'] ?? '') . ' ' .
                                    ($group['area'] ?? '')
                                )) ?>">
                                    <td class="directory-name"><?= e($group['group_name']) ?></td>
                                    <td><?= e($group['contact_person'] ?? '—') ?></td>
                                    <td>
                                        <?= e($group['contact_email'] ?? '') ?>
                                        <?= !empty($group['contact_phone']) ? '<br>' . e($group['contact_phone']) : '' ?>
                                    </td>
                                    <td><?= e($group['area'] ?? '—') ?></td>
                                    <td>
                                        <span class="directory-status <?= $isGroupActive ? 'is-active' : 'is-inactive' ?>">
                                            <?= $isGroupActive ? 'Active' : 'Inactive' ?>
                                        </span>
                                    </td>
                                    <td class="directory-actions">
                                        <details class="group-details">
                                            <summary>View Details</summary>
                                            <div class="group-details-popover">
                                                <strong><?= e($group['group_name']) ?></strong>
                                                <p><?= nl2br(e($group['description'] ?? 'No description provided.')) ?></p>
                                            </div>
                                        </details>
                                        <button class="directory-text-button edit-group-button"
                                            type="button"
                                            data-group-id="<?= (int)$group['group_id'] ?>"
                                            data-group-name="<?= e($group['group_name']) ?>"
                                            data-contact-person="<?= e($group['contact_person'] ?? '') ?>"
                                            data-contact-email="<?= e($group['contact_email'] ?? '') ?>"
                                            data-contact-phone="<?= e($group['contact_phone'] ?? '') ?>"
                                            data-area="<?= e($group['area'] ?? '') ?>"
                                            data-description="<?= e($group['description'] ?? '') ?>"
                                            data-status="<?= $isGroupActive ? 'Active' : 'Inactive' ?>">
                                            Edit
                                        </button>
                                        <form method="post" action="users.php?tab=groups"
                                            onsubmit="return confirm('Confirm this group status change?');">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="action" value="set_group_active">
                                            <input type="hidden" name="group_id" value="<?= (int)$group['group_id'] ?>">
                                            <input type="hidden" name="is_active" value="<?= $isGroupActive ? 0 : 1 ?>">
                                            <button class="directory-text-button" type="submit">
                                                <?= $isGroupActive ? 'Deactivate' : 'Activate' ?>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="directory-no-results" id="groups-no-results" hidden>No groups match that search.</p>
            <?php endif; ?>
        </section>

        <dialog class="group-dialog" id="group-dialog">
            <form method="post" action="users.php?tab=groups" id="group-form">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" id="group-action" value="create_group">
                <input type="hidden" name="group_id" id="group-id" value="">
                <div class="group-dialog-heading">
                    <div>
                        <p class="eyebrow">Directory record</p>
                        <h2 id="group-dialog-title">Add Rescue Group</h2>
                    </div>
                    <button class="dialog-close" type="button" id="close-group-dialog">Cancel</button>
                </div>
                <div class="group-form-grid">
                    <div><label for="group_name">Group Name</label><input id="group_name" name="group_name" maxlength="100" required></div>
                    <div><label for="contact_person">Contact Person</label><input id="contact_person" name="contact_person" maxlength="100" required></div>
                    <div><label for="contact_email">Email Address</label><input id="contact_email" name="contact_email" type="email" maxlength="254"></div>
                    <div><label for="contact_phone">Contact Number</label><input id="contact_phone" name="contact_phone" maxlength="30" required></div>
                    <div><label for="area">Area</label><input id="area" name="area" maxlength="100" required></div>
                    <div>
                        <label for="group_status">Status</label>
                        <select id="group_status" name="group_status" required>
                            <option value="Active">Active</option>
                            <option value="Inactive">Inactive</option>
                        </select>
                    </div>
                    <div class="group-description-field">
                        <label for="description">Group Description</label>
                        <textarea id="description" name="description" rows="4"></textarea>
                    </div>
                </div>
                <div class="group-dialog-actions">
                    <button class="button" type="submit" id="save-group-button">Save Group</button>
                    <button class="button button-secondary" type="button" id="cancel-group-dialog">Cancel</button>
                </div>
            </form>
        </dialog>
    <?php else: ?>
        <section class="directory-panel">
            <div class="directory-section-heading staff-management-heading">
                <div>
                    <h2>Registered Staff Accounts</h2>
                    <p>Search and manage staff workspace access.</p>
                </div>
            </div>

            <div class="staff-summary">
                <article class="staff-summary-card"><p>Total Staff</p><strong><?= (int)$staffSummary['total_staff'] ?></strong></article>
                <article class="staff-summary-card"><p>Active Accounts</p><strong><?= (int)$staffSummary['active_accounts'] ?></strong></article>
                <article class="staff-summary-card"><p>Inactive Accounts</p><strong><?= (int)$staffSummary['inactive_accounts'] ?></strong></article>
            </div>

            <form class="staff-filters" method="get" action="users.php">
                <input type="hidden" name="tab" value="staff">
                <div>
                    <label for="staff-search">Search by Staff Name or Email</label>
                    <input id="staff-search" name="q" type="search" value="<?= e($staffSearch) ?>" placeholder="Search staff">
                </div>
                <div>
                    <label for="staff-role-filter">Role</label>
                    <select id="staff-role-filter" name="role">
                        <option value="">All Roles</option>
                        <?php foreach ($roles as $roleOption): ?>
                            <option value="<?= e($roleOption['role_name']) ?>" <?= $staffRoleFilter === $roleOption['role_name'] ? 'selected' : '' ?>>
                                <?= e($roleOption['role_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="staff-status-filter">Account Status</label>
                    <select id="staff-status-filter" name="status">
                        <option value="">All Statuses</option>
                        <option value="active" <?= $staffStatusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="inactive" <?= $staffStatusFilter === 'inactive' ? 'selected' : '' ?>>Inactive</option>
                    </select>
                </div>
                <div class="staff-filter-actions">
                    <button class="button" type="submit">Search</button>
                    <a class="button button-secondary" href="users.php?tab=staff">Clear Filters</a>
                </div>
            </form>

            <div class="table-scroll">
                <table class="data-table directory-table" id="staff-table">
                    <thead>
                        <tr>
                            <th>Staff Name</th>
                            <th>Email Address</th>
                            <th>Role</th>
                            <th>Assigned Rescue Group</th>
                            <th>Date Created</th>
                            <th>Account Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $user): ?>
                            <?php $isUserActive = (int)$user['is_active'] === 1; ?>
                            <tr>
                                <td class="directory-name"><?= e($user['name']) ?></td>
                                <td><?= e($user['email']) ?></td>
                                <td><?= e($user['role_name']) ?></td>
                                <td><?= e($user['group_name'] ?? '—') ?></td>
                                <td><?= e(date('M j, Y', strtotime($user['created_at']))) ?></td>
                                <td>
                                    <span class="directory-status <?= $isUserActive ? 'is-active' : 'is-inactive' ?>">
                                        <?= $isUserActive ? 'Active' : 'Inactive' ?>
                                    </span>
                                </td>
                                <td class="directory-actions">
                                    <button class="directory-text-button edit-user-button" type="button"
                                        data-person-id="<?= (int)$user['person_id'] ?>"
                                        data-name="<?= e($user['name']) ?>"
                                        data-email="<?= e($user['email']) ?>"
                                        data-role-id="<?= (int)$user['role_id'] ?>"
                                        data-group-id="<?= (int)($user['group_id'] ?? 0) ?>">
                                        Edit
                                    </button>
                                    <details class="group-details">
                                        <summary>View Profile</summary>
                                        <div class="group-details-popover">
                                            <strong><?= e($user['name']) ?></strong>
                                            <p><?= e($user['email']) ?></p>
                                            <p><?= e($user['role_name']) ?></p>
                                            <p><?= e($user['group_name'] ?? 'No group assigned') ?></p>
                                        </div>
                                    </details>
                                    <?php if ((int)$user['person_id'] !== (int)$_SESSION['person_id']): ?>
                                        <form method="post" action="users.php?tab=staff"
                                            onsubmit="return confirm('<?= $isUserActive ? 'Deactivate this account? The staff member will lose access.' : 'Reactivate this account?' ?>');">
                                            <input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                                            <input type="hidden" name="person_id" value="<?= (int)$user['person_id'] ?>">
                                            <input type="hidden" name="is_active" value="<?= $isUserActive ? 0 : 1 ?>">
                                            <button class="directory-text-button" type="submit">
                                                <?= $isUserActive ? 'Deactivate' : 'Reactivate' ?>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="current-account-label">Current account</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!$users): ?>
                <div class="directory-empty">
                    <h3>No staff accounts found</h3>
                    <p>Change the filters or create a staff account.</p>
                </div>
            <?php endif; ?>
        </section>

        <dialog class="group-dialog" id="staff-dialog">
            <form method="post" action="users.php?tab=staff">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="create">
                <div class="group-dialog-heading">
                    <div><p class="eyebrow">Account management</p><h2>Create New Staff Account</h2></div>
                    <button class="dialog-close" type="button" id="close-staff-dialog">Cancel</button>
                </div>
                <div class="group-form-grid">
                    <div><label for="staff-name">Full Name</label><input id="staff-name" name="name" maxlength="100" required></div>
                    <div><label for="staff-email">Email Address</label><input id="staff-email" name="email" type="email" maxlength="254" required></div>
                    <div><label for="staff-password">Password</label><input id="staff-password" name="password" type="password" minlength="8" required></div>
                    <div><label for="staff-confirm-password">Confirm Password</label><input id="staff-confirm-password" name="confirm_password" type="password" minlength="8" required></div>
                    <div>
                        <label for="staff-role">Staff Role</label>
                        <select id="staff-role" name="role_id" required>
                            <option value="">Choose a role</option>
                            <?php foreach ($roles as $roleOption): ?>
                                <option value="<?= (int)$roleOption['role_id'] ?>"><?= e($roleOption['role_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="staff-group">Assigned Rescue Group</label>
                        <select id="staff-group" name="group_id">
                            <option value="">No group</option>
                            <?php foreach ($groups as $group): ?>
                                <?php if ((int)$group['is_active'] === 1): ?>
                                    <option value="<?= (int)$group['group_id'] ?>"><?= e($group['group_name']) ?></option>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="group-dialog-actions">
                    <button class="button" type="submit">Create Account</button>
                    <button class="button button-secondary" type="button" id="cancel-staff-dialog">Cancel</button>
                </div>
            </form>
        </dialog>

        <dialog class="group-dialog" id="edit-staff-dialog">
            <form method="post" action="users.php?tab=staff">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="action" value="edit_user">
                <input type="hidden" name="person_id" id="edit-person-id">
                <div class="group-dialog-heading">
                    <div><p class="eyebrow">Account management</p><h2>Edit Staff Account</h2></div>
                    <button class="dialog-close" type="button" id="close-edit-staff">Cancel</button>
                </div>
                <div class="group-form-grid">
                    <div><label for="edit-staff-name">Full Name</label><input id="edit-staff-name" name="name" maxlength="100" required></div>
                    <div><label for="edit-staff-email">Email Address</label><input id="edit-staff-email" name="email" type="email" maxlength="254" required></div>
                    <div>
                        <label for="edit-staff-role">Staff Role</label>
                        <select id="edit-staff-role" name="role_id" required>
                            <?php foreach ($roles as $roleOption): ?>
                                <option value="<?= (int)$roleOption['role_id'] ?>"><?= e($roleOption['role_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div>
                        <label for="edit-staff-group">Assigned Rescue Group</label>
                        <select id="edit-staff-group" name="group_id">
                            <option value="">No group</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?= (int)$group['group_id'] ?>"><?= e($group['group_name']) ?><?= (int)$group['is_active'] === 1 ? '' : ' (Inactive)' ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="group-dialog-actions">
                    <button class="button" type="submit">Save Changes</button>
                    <button class="button button-secondary" type="button" id="cancel-edit-staff">Cancel</button>
                </div>
            </form>
        </dialog>
    <?php endif; ?>
</main>

<footer class="site-footer">
    <p>Pawthways <span aria-hidden="true">&bull;</span> Rescue <span aria-hidden="true">&bull;</span> Care <span aria-hidden="true">&bull;</span> Together</p>
</footer>

<script>
    const groupDialog = document.getElementById('group-dialog');
    const groupForm = document.getElementById('group-form');
    const openGroupDialog = document.getElementById('open-group-dialog');

    if (groupDialog && groupForm && openGroupDialog) {
        function resetGroupForm() {
            groupForm.reset();
            document.getElementById('group-action').value = 'create_group';
            document.getElementById('group-id').value = '';
            document.getElementById('group-dialog-title').textContent = 'Add Rescue Group';
            document.getElementById('save-group-button').textContent = 'Save Group';
        }

        openGroupDialog.addEventListener('click', () => {
            resetGroupForm();
            groupDialog.showModal();
        });

        document.getElementById('close-group-dialog')?.addEventListener('click', () => groupDialog.close());
        document.getElementById('cancel-group-dialog')?.addEventListener('click', () => groupDialog.close());

        document.querySelectorAll('.edit-group-button').forEach((button) => {
            button.addEventListener('click', () => {
                resetGroupForm();
                document.getElementById('group-action').value = 'edit_group';
                document.getElementById('group-id').value = button.dataset.groupId;
                document.getElementById('group_name').value = button.dataset.groupName;
                document.getElementById('contact_person').value = button.dataset.contactPerson;
                document.getElementById('contact_email').value = button.dataset.contactEmail;
                document.getElementById('contact_phone').value = button.dataset.contactPhone;
                document.getElementById('area').value = button.dataset.area;
                document.getElementById('description').value = button.dataset.description;
                document.getElementById('group_status').value = button.dataset.status;
                document.getElementById('group-dialog-title').textContent = 'Edit Rescue Group';
                document.getElementById('save-group-button').textContent = 'Save Changes';
                groupDialog.showModal();
            });
        });

        document.getElementById('group-search')?.addEventListener('input', (event) => {
            const query = event.target.value.trim().toLowerCase();
            const rows = document.querySelectorAll('#groups-table [data-directory-row]');
            let visible = 0;

            rows.forEach((row) => {
                const match = row.dataset.search.includes(query);
                row.hidden = !match;
                if (match) visible++;
            });

            const noResults = document.getElementById('groups-no-results');
            if (noResults) noResults.hidden = visible > 0;
        });
    }

    const staffDialog = document.getElementById('staff-dialog');
    document.getElementById('open-staff-dialog')?.addEventListener('click', () => staffDialog?.showModal());
    document.getElementById('close-staff-dialog')?.addEventListener('click', () => staffDialog?.close());
    document.getElementById('cancel-staff-dialog')?.addEventListener('click', () => staffDialog?.close());

    const editStaffDialog = document.getElementById('edit-staff-dialog');
    document.querySelectorAll('.edit-user-button').forEach((button) => {
        button.addEventListener('click', () => {
            document.getElementById('edit-person-id').value = button.dataset.personId;
            document.getElementById('edit-staff-name').value = button.dataset.name;
            document.getElementById('edit-staff-email').value = button.dataset.email;
            document.getElementById('edit-staff-role').value = button.dataset.roleId;
            document.getElementById('edit-staff-group').value = button.dataset.groupId || '';
            editStaffDialog?.showModal();
        });
    });

    document.getElementById('close-edit-staff')?.addEventListener('click', () => editStaffDialog?.close());
    document.getElementById('cancel-edit-staff')?.addEventListener('click', () => editStaffDialog?.close());
</script>
</body>
</html>
