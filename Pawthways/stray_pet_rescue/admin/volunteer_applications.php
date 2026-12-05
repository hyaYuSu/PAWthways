<?php
require __DIR__ . '/../includes/auth.php';
require_roles(['Coordinator', 'Administrator']);
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/db.php';

function application_e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$error = '';
$success = isset($_GET['updated']) ? 'Application decision saved.' : '';
$roleQuery = $pdo->prepare('SELECT role_id FROM `Role` WHERE role_name = ? LIMIT 1');
$roleQuery->execute(['Volunteer']);
$volunteerRoleId = (int)$roleQuery->fetchColumn();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pawthways_verify_csrf();
    $applicationId = (int)($_POST['application_id'] ?? 0);
    $decision = (string)($_POST['decision'] ?? '');
    $groupId = (int)($_POST['group_id'] ?? 0);
    $reviewNote = trim((string)($_POST['review_note'] ?? ''));

    if ($applicationId < 1 || !in_array($decision, ['approve', 'reject'], true)) {
        $error = 'Choose a valid application decision.';
    } elseif ($decision === 'approve' && $groupId < 1) {
        $error = 'Choose an active rescue group before approving.';
    } elseif ($decision === 'reject' && $reviewNote === '') {
        $error = 'Enter a reason before rejecting the application.';
    } elseif (strlen($reviewNote) > 2000) {
        $error = 'Keep the review note under 2,000 characters.';
    } elseif ($volunteerRoleId < 1) {
        $error = 'The Volunteer role is missing from the role directory.';
    } else {
        try {
            $pdo->beginTransaction();
            $applicationQuery = $pdo->prepare(
                'SELECT application_id, full_name, email, password_hash, application_status
                 FROM `VolunteerApplication`
                 WHERE application_id = ?
                 FOR UPDATE'
            );
            $applicationQuery->execute([$applicationId]);
            $application = $applicationQuery->fetch();

            if (!$application || $application['application_status'] !== 'Pending') {
                throw new RuntimeException('This application is no longer pending review. Refresh the page.');
            }

            if ($decision === 'approve') {
                if (empty($application['password_hash'])) {
                    throw new RuntimeException('This application has no available password. Ask the applicant to submit a new application.');
                }
                $groupQuery = $pdo->prepare(
                    'SELECT group_id FROM `RescueGroup` WHERE group_id = ? AND is_active = 1'
                );
                $groupQuery->execute([$groupId]);
                if (!$groupQuery->fetchColumn()) {
                    throw new RuntimeException('Choose an active rescue group.');
                }

                $accountQuery = $pdo->prepare('SELECT person_id FROM `Person` WHERE email = ? LIMIT 1');
                $accountQuery->execute([$application['email']]);
                if ($accountQuery->fetchColumn()) {
                    throw new RuntimeException('An account now uses this email. Resolve the duplicate before approving.');
                }

                $insertPerson = $pdo->prepare(
                    'INSERT INTO `Person` (role_id, group_id, name, email, password_hash, is_active)
                     VALUES (?, ?, ?, ?, ?, 1)'
                );
                $insertPerson->execute([
                    $volunteerRoleId,
                    $groupId,
                    $application['full_name'],
                    $application['email'],
                    $application['password_hash'],
                ]);
                $newPersonId = (int)$pdo->lastInsertId();

                $updateApplication = $pdo->prepare(
                    "UPDATE `VolunteerApplication`
                     SET application_status = 'Approved', reviewed_by_person_id = ?,
                         reviewed_at = NOW(), review_note = ?, password_hash = NULL
                     WHERE application_id = ?"
                );
                $updateApplication->execute([
                    (int)$_SESSION['person_id'],
                    $reviewNote === '' ? null : $reviewNote,
                    $applicationId,
                ]);
                $audit = $pdo->prepare(
                    'INSERT INTO `AuditLog` (person_id, action, details) VALUES (?, ?, ?)'
                );
                $audit->execute([
                    (int)$_SESSION['person_id'],
                    'Volunteer Application Approved',
                    'Application #' . $applicationId . ' approved; Volunteer account #' . $newPersonId . ' assigned to group #' . $groupId . '.',
                ]);
            } else {
                $updateApplication = $pdo->prepare(
                    "UPDATE `VolunteerApplication`
                     SET application_status = 'Rejected', reviewed_by_person_id = ?,
                         reviewed_at = NOW(), review_note = ?, password_hash = NULL
                     WHERE application_id = ?"
                );
                $updateApplication->execute([
                    (int)$_SESSION['person_id'],
                    $reviewNote,
                    $applicationId,
                ]);
                $audit = $pdo->prepare(
                    'INSERT INTO `AuditLog` (person_id, action, details) VALUES (?, ?, ?)'
                );
                $audit->execute([
                    (int)$_SESSION['person_id'],
                    'Volunteer Application Rejected',
                    'Application #' . $applicationId . ' rejected. Reason: ' . $reviewNote,
                ]);
            }

            $pdo->commit();
            header('Location: volunteer_applications.php?updated=1');
            exit;
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $exception instanceof RuntimeException
                ? $exception->getMessage()
                : 'The application decision could not be saved. No account or review change was committed.';
        }
    }
}

$groups = $pdo->query(
    'SELECT group_id, group_name FROM `RescueGroup` WHERE is_active = 1 ORDER BY group_name'
)->fetchAll();
$applications = $pdo->query(
    'SELECT a.application_id, a.full_name, a.email, a.contact_number, a.area,
            a.availability, a.experience, a.application_status, a.created_at,
            a.reviewed_at, a.review_note, reviewer.name AS reviewer_name
     FROM `VolunteerApplication` a
     LEFT JOIN `Person` reviewer ON reviewer.person_id = a.reviewed_by_person_id
     ORDER BY CASE WHEN a.application_status = \'Pending\' THEN 0 ELSE 1 END,
              a.created_at DESC'
)->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Volunteer Applications | Pawthways</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/site_header.php'; ?>
<main class="page directory-page">
    <section class="welcome-row directory-heading">
        <div>
            <p class="eyebrow">Volunteer coordination</p>
            <h1>Volunteer Applications</h1>
            <p class="welcome-copy">Review applications and connect approved volunteers with an active rescue group.</p>
        </div>
        <a class="button button-secondary" href="../dashboard.php">Back to Dashboard</a>
    </section>

    <?php if ($error !== ''): ?><p class="directory-message directory-error" role="alert"><?= application_e($error) ?></p><?php endif; ?>
    <?php if ($success !== ''): ?><p class="directory-message directory-success" role="status"><?= application_e($success) ?></p><?php endif; ?>

    <section class="directory-panel">
        <div class="directory-section-heading">
            <div>
                <h2>Applications</h2>
                <p>Approval creates an active Volunteer account using the email and password supplied by the applicant.</p>
            </div>
        </div>
        <?php if (!$applications): ?>
            <div class="directory-empty">
                <h3>No applications yet</h3>
                <p>New volunteer applications will appear here for review.</p>
            </div>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table directory-table">
                    <thead><tr>
                        <th>Applicant</th><th>Contact &amp; Area</th><th>Availability &amp; Experience</th>
                        <th>Submitted</th><th>Status</th><th>Review</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($applications as $application): ?>
                        <tr>
                            <td class="directory-name">
                                <?= application_e($application['full_name']) ?><br>
                                <span><?= application_e($application['email']) ?></span>
                            </td>
                            <td><?= application_e($application['contact_number']) ?><br><?= application_e($application['area']) ?></td>
                            <td><?= application_e($application['availability']) ?>
                                <?php if (!empty($application['experience'])): ?><br><span><?= nl2br(application_e($application['experience'])) ?></span><?php endif; ?>
                            </td>
                            <td><?= application_e(date('M j, Y', strtotime($application['created_at']))) ?></td>
                            <td><span class="directory-status <?= $application['application_status'] === 'Approved' ? 'is-active' : 'is-inactive' ?>"><?= application_e($application['application_status']) ?></span></td>
                            <td class="application-review-cell">
                                <?php if ($application['application_status'] === 'Pending'): ?>
                                    <form method="post" action="volunteer_applications.php" class="application-review-form">
                                        <input type="hidden" name="_csrf" value="<?= application_e(pawthways_csrf_token()) ?>">
                                        <input type="hidden" name="application_id" value="<?= (int)$application['application_id'] ?>">
                                        <label for="group-<?= (int)$application['application_id'] ?>">Rescue group</label>
                                        <select id="group-<?= (int)$application['application_id'] ?>" name="group_id" required>
                                            <option value="">Choose active group</option>
                                            <?php foreach ($groups as $group): ?>
                                                <option value="<?= (int)$group['group_id'] ?>"><?= application_e($group['group_name']) ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                        <label for="note-<?= (int)$application['application_id'] ?>">Review note or rejection reason</label>
                                        <textarea id="note-<?= (int)$application['application_id'] ?>" name="review_note" rows="2" maxlength="2000" placeholder="Required when rejecting"></textarea>
                                        <div class="application-review-actions">
                                            <button class="button" name="decision" value="approve" type="submit" <?= !$groups ? 'disabled' : '' ?>>Approve &amp; Assign</button>
                                            <button class="button button-secondary" name="decision" value="reject" type="submit" formnovalidate onclick="return confirm('Reject this volunteer application? The saved password will be cleared.');">Reject</button>
                                        </div>
                                    </form>
                                <?php else: ?>
                                    <span><?= application_e($application['reviewed_at'] ? date('M j, Y', strtotime($application['reviewed_at'])) : '') ?></span>
                                    <?php if (!empty($application['reviewer_name'])): ?><br><span>by <?= application_e($application['reviewer_name']) ?></span><?php endif; ?>
                                    <?php if (!empty($application['review_note'])): ?><br><span><?= nl2br(application_e($application['review_note'])) ?></span><?php endif; ?>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>
<footer class="site-footer"><p>Pawthways <span aria-hidden="true">&bull;</span> Rescue <span aria-hidden="true">&bull;</span> Care <span aria-hidden="true">&bull;</span> Together</p></footer>
</body>
</html>