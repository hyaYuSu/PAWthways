
<?php

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/csrf.php';
require_roles(['Coordinator', 'Volunteer', 'Administrator']);

require __DIR__ . '/../config/db.php';

$caseId = (int)($_GET['id'] ?? 0);
$role = $_SESSION['role'];
$personId = (int)$_SESSION['person_id'];

$feedbackMessages = [
    'verified' => 'Case verified successfully.',
    'rejected' => 'Case rejected. The reason has been recorded.',
    'claimed' => 'Case claimed for the rescue group.',
    'assigned' => 'Volunteer assigned successfully.',
    'picked_up' => 'Pickup has been recorded.',
    'closed' => 'Case closed and outcome recorded.',
];
$caseFeedback = $feedbackMessages[(string)($_GET['updated'] ?? '')] ?? '';
$claimErrorMessages = [
    'unavailable' => 'Another Coordinator may have claimed this case, or its status changed. Refresh the case details and choose another available case if needed.',
    'failed' => 'The case claim could not be completed. No partial claim changes were saved. Please try again or contact the system administrator.',
];
$claimError = $claimErrorMessages[(string)($_GET['claim_error'] ?? '')] ?? '';

$sql = '
    SELECT case_id, reporter_name, reporter_contact, animal_type,
           description, sighting_time, approximate_area, exact_location,
           urgency, case_status, rejection_reason, outcome, created_at, closed_at
    FROM `RescueCase`
    WHERE case_id = ?
';

$params = [$caseId];

if ($role === 'Volunteer') {
    $sql .= '
        AND EXISTS (
            SELECT 1
            FROM `Assignment` a
            WHERE a.case_id = `RescueCase`.case_id
              AND a.volunteer_person_id = ?
        )
    ';
    $params[] = $personId;
}

$statement = $pdo->prepare($sql);
$statement->execute($params);
$case = $statement->fetch();

if (!$case) {
    http_response_code(404);
    exit('Case not found, or you do not have permission to view it.');
}

$isAssignedVolunteer = false;

if ($role === 'Volunteer') {
    $checkAssignment = $pdo->prepare(
        'SELECT assignment_id
         FROM `Assignment`
         WHERE case_id = ?
           AND volunteer_person_id = ?
           AND assignment_status = ?'
    );

    $checkAssignment->execute([
        $caseId,
        $personId,
        'Active',
    ]);

    $isAssignedVolunteer = (bool)$checkAssignment->fetchColumn();
}
$canAssign = $role === 'Coordinator';

$groups = [];
$volunteers = [];
$claimedAssignment = null;

if ($canAssign && $case['case_status'] === 'Verified') {
    $groups = $pdo->query(
        'SELECT group_id, group_name
         FROM `RescueGroup`
         WHERE is_active = 1
         ORDER BY group_name'
    )->fetchAll();
}

if ($canAssign && $case['case_status'] === 'Claimed') {
    $claimedQuery = $pdo->prepare(
        "SELECT a.assignment_id, a.group_id, g.group_name
         FROM `Assignment` a
         JOIN `RescueGroup` g ON g.group_id = a.group_id
         WHERE a.case_id = ?
           AND a.assignment_status = 'Claimed'
         ORDER BY a.assigned_at DESC
         LIMIT 1"
    );
    $claimedQuery->execute([$caseId]);
    $claimedAssignment = $claimedQuery->fetch();

    if ($claimedAssignment) {
        $volunteerQuery = $pdo->prepare(
            "SELECT p.person_id, p.name, g.group_name
             FROM `Person` p
             JOIN `Role` r ON r.role_id = p.role_id
             JOIN `RescueGroup` g ON g.group_id = p.group_id
             WHERE r.role_name = 'Volunteer'
               AND p.is_active = 1
               AND p.group_id = ?
             ORDER BY p.name"
        );
        $volunteerQuery->execute([$claimedAssignment['group_id']]);
        $volunteers = $volunteerQuery->fetchAll();
    }
}


$historyQuery = $pdo->prepare(
    'SELECT u.old_status, u.new_status, u.note, u.changed_at, p.name
     FROM `CaseUpdate` u
     LEFT JOIN `Person` p
       ON p.person_id = u.changed_by_person_id
     WHERE u.case_id = ?
     ORDER BY u.changed_at, u.update_id'
);

$historyQuery->execute([$caseId]);
$historyRows = $historyQuery->fetchAll();

function showValue($value): string
{
    return htmlspecialchars(
        (string)($value ?? 'Not provided'),
        ENT_QUOTES,
        'UTF-8'
    );
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Case R-<?= (int)$case['case_id'] ?> | Pawthways</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php
$sightingTimestamp = strtotime((string)$case['sighting_time']);
$createdTimestamp = strtotime((string)$case['created_at']);
$urgencyClass = strtolower(str_replace(' ', '-', (string)$case['urgency']));
$statusClass = strtolower(str_replace(' ', '-', (string)$case['case_status']));
?>

<?php require __DIR__ . '/../includes/site_header.php'; ?>

<main class="page case-details-page">
    <?php if ($caseFeedback !== ''): ?>
        <p class="case-feedback" role="status" aria-live="polite">
            <?= showValue($caseFeedback) ?>
        </p>
    <?php endif; ?>
    <div class="case-breadcrumb">
        <a href="index.php">Rescue Cases</a>
        <span>/</span>
        <span>Case Details</span>
    </div>

    <section class="case-detail-heading">
        <div>
            <p class="eyebrow">Rescue case</p>
            <h1>Case #R-<?= (int)$case['case_id'] ?></h1>

            <div class="case-heading-meta">
                <span class="badge urgency-<?= showValue($urgencyClass) ?>">
                    <?= showValue($case['urgency']) ?>
                </span>

                <span class="badge status-<?= showValue($statusClass) ?>">
                    <?= showValue($case['case_status']) ?>
                </span>

                <span class="reported-date">
                    Date reported:
                    <?= $createdTimestamp ? date('F j, Y', $createdTimestamp) : '—' ?>
                </span>
            </div>
        </div>

        <a class="back-link" href="index.php">&larr; Back to Rescue Cases</a>
    </section>

    <section class="case-information">
        <div class="information-column">
            <h2>Animal &amp; Sighting Information</h2>

            <dl class="detail-list">
                <div>
                    <dt>Animal Type</dt>
                    <dd><?= showValue($case['animal_type']) ?></dd>
                </div>
                <div>
                    <dt>Urgency</dt>
                    <dd><?= showValue($case['urgency']) ?></dd>
                </div>
                <div>
                    <dt>Sighting Date</dt>
                    <dd><?= $sightingTimestamp ? date('F j, Y', $sightingTimestamp) : '—' ?></dd>
                </div>
                <div>
                    <dt>Sighting Time</dt>
                    <dd><?= $sightingTimestamp ? date('g:i A', $sightingTimestamp) : '—' ?></dd>
                </div>
                <div>
                    <dt>Approximate Area</dt>
                    <dd><?= showValue($case['approximate_area']) ?></dd>
                </div>

                <?php if (
                    $role === 'Coordinator' ||
                    ($role === 'Volunteer' && $isAssignedVolunteer)
                ): ?>
                    <div>
                        <dt>Exact Location</dt>
                        <dd><?= showValue($case['exact_location']) ?></dd>
                    </div>
                <?php endif; ?>

                <div class="detail-description">
                    <dt>Description</dt>
                    <dd><?= nl2br(showValue($case['description'])) ?></dd>
                </div>
            </dl>
        </div>

        <div class="information-column">
            <h2>Reporter Information</h2>

            <dl class="detail-list">
                <div>
                    <dt>Reporter Name</dt>
                    <dd><?= showValue($case['reporter_name']) ?></dd>
                </div>
                <div>
                    <dt>Contact Information</dt>
                    <dd><?= showValue($case['reporter_contact']) ?></dd>
                </div>
                <div>
                    <dt>Date Reported</dt>
                    <dd><?= $createdTimestamp ? date('F j, Y', $createdTimestamp) : '—' ?></dd>
                </div>
                <div>
                    <dt>Current Status</dt>
                    <dd>
                        <span class="badge status-<?= showValue($statusClass) ?>">
                            <?= showValue($case['case_status']) ?>
                        </span>
                    </dd>
                </div>

                <?php if ($case['case_status'] === 'Rejected'): ?>
                    <div class="detail-description">
                        <dt>Rejection Reason</dt>
                        <dd><?= nl2br(showValue($case['rejection_reason'])) ?></dd>
                    </div>
                <?php endif; ?>

                <?php if ($case['case_status'] === 'Closed'): ?>
                    <div>
                        <dt>Outcome</dt>
                        <dd><?= showValue($case['outcome']) ?></dd>
                    </div>
                <?php endif; ?>
            </dl>
        </div>
    </section>

    <section class="case-history-section">
        <h2>Case History</h2>

        <?php if (!$historyRows): ?>
            <p class="history-empty">
                No case updates have been recorded yet.
            </p>
        <?php else: ?>
            <ol class="case-timeline">
                <?php foreach ($historyRows as $entry): ?>
                    <?php $eventTimestamp = strtotime((string)$entry['changed_at']); ?>
                    <li class="timeline-entry">
                        <h3>
                            <?php if ($entry['old_status'] === null): ?>
                                Report Submitted
                            <?php else: ?>
                                <?= showValue($entry['old_status']) ?>
                                &rarr;
                                <?= showValue($entry['new_status']) ?>
                            <?php endif; ?>
                        </h3>

                        <p class="timeline-date">
                            <?= $eventTimestamp ? date('F j, Y — g:i A', $eventTimestamp) : '—' ?>
                            <?php if (!empty($entry['name'])): ?>
                                <span>by <?= showValue($entry['name']) ?></span>
                            <?php endif; ?>
                        </p>

                        <?php if (!empty($entry['note'])): ?>
                            <p class="timeline-note"><?= showValue($entry['note']) ?></p>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <?php if ($claimError !== ''): ?>
        <dialog class="reject-dialog" id="claim-error-dialog" aria-labelledby="claim-error-title">
            <h3 id="claim-error-title">Case Could Not Be Claimed</h3>
            <p><?= showValue($claimError) ?></p>
            <div class="management-actions">
                <button class="button" type="button" id="close-claim-error">Return to Case</button>
            </div>
        </dialog>
    <?php endif; ?>
    <section class="case-management-section">
        <h2>Case Management</h2>

        <?php if (
				$role === 'Coordinator' &&
				$case['case_status'] === 'Submitted'
        ): ?>
            <div class="management-card">
                <h3>Review this case</h3>
                <p>Verify the report or reject it with a reason.</p>

                <div class="management-actions">
                    <form method="post" action="review.php" onsubmit="return confirm('Verify this case? It will be marked as verified.');">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="case_id" value="<?= (int)$case['case_id'] ?>">
                        <input type="hidden" name="decision" value="Verified">
                        <button class="button" type="submit">Verify Case</button>
                    </form>

                    <button class="button button-secondary" type="button" id="open-reject-dialog">
                        Reject Case
                    </button>
                </div>
            </div>

            <dialog class="reject-dialog" id="reject-dialog">
                <form method="post" action="review.php">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="case_id" value="<?= (int)$case['case_id'] ?>">
                    <input type="hidden" name="decision" value="Rejected">

                    <h3>Reject Case</h3>
                    <p>Enter a reason for rejecting this report.</p>

                    <label for="rejection_reason">Rejection Reason</label>
                    <textarea
                        id="rejection_reason"
                        name="rejection_reason"
                        rows="4"
                        required
                    ></textarea>

                    <div class="management-actions">
                        <button class="button" type="submit">Confirm Rejection</button>
                        <button class="button button-secondary" type="button" id="cancel-reject">
                            Cancel
                        </button>
                    </div>
                </form>
            </dialog>
        <?php endif; ?>

       <?php if ($canAssign && $case['case_status'] === 'Verified'): ?>
    <div class="management-card">
        <h3>Claim this case for a rescue group</h3>
        <p>Claiming reserves the case for the selected group. You can assign a volunteer afterward.</p>

        <?php if (!$groups): ?>
            <p class="no-actions">There are no active rescue groups available to claim this case.</p>
        <?php else: ?>
            <form class="management-form" method="post" action="claim.php" onsubmit="return confirm('Claim this case for the selected rescue group?');">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="case_id" value="<?= (int)$case['case_id'] ?>">

                <div class="management-field">
                    <label for="group_id">Rescue Group</label>
                    <select id="group_id" name="group_id" required>
                        <option value="">Choose an active group</option>
                        <?php foreach ($groups as $group): ?>
                            <option value="<?= (int)$group['group_id'] ?>">
                                <?= showValue($group['group_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button class="button" type="submit">Claim Case</button>
            </form>
        <?php endif; ?>
    </div>
<?php elseif (
    $canAssign &&
    $case['case_status'] === 'Claimed' &&
    $claimedAssignment
): ?>
    <div class="management-card">
        <h3>Assign a volunteer</h3>
        <p>Claimed by <?= showValue($claimedAssignment['group_name']) ?>. Choose a volunteer from that group.</p>

        <?php if (!$volunteers): ?>
            <p class="no-actions">This group has no active volunteers available to assign.</p>
        <?php else: ?>
            <form class="management-form" method="post" action="assign.php" onsubmit="return confirm('Assign this case to the selected volunteer?');">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                <input type="hidden" name="case_id" value="<?= (int)$case['case_id'] ?>">

                <div class="management-field">
                    <label for="volunteer_person_id">Volunteer</label>
                    <select id="volunteer_person_id" name="volunteer_person_id" required>
                        <option value="">Choose a volunteer</option>
                        <?php foreach ($volunteers as $volunteer): ?>
                            <option value="<?= (int)$volunteer['person_id'] ?>">
                                <?= showValue($volunteer['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button class="button" type="submit">Assign Volunteer</button>
            </form>
        <?php endif; ?>
    </div>
<?php endif; ?>

        <?php 
				if (
					($isAssignedVolunteer || $role === 'Coordinator') &&
					$case['case_status'] === 'Assigned'
				): ?>
            <div class="management-card">
                <h3>Pickup</h3>
                <p>Record that the animal has been picked up.</p>

                <form method="post" action="update_progress.php" onsubmit="return confirm('Confirm that the animal has been picked up?');">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="case_id" value="<?= (int)$case['case_id'] ?>">
                    <input type="hidden" name="action" value="pickup">
                    <button class="button" type="submit">Mark as Picked Up</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if ($role === 'Coordinator' && $case['case_status'] === 'Picked Up'): ?>
            <div class="management-card">
                <h3>Close Case</h3>

                <form class="management-form" method="post" action="update_progress.php" onsubmit="return confirm('Close this case with the selected outcome?');">
<input type="hidden" name="_csrf" value="<?= htmlspecialchars(pawthways_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="case_id" value="<?= (int)$case['case_id'] ?>">
                    <input type="hidden" name="action" value="close">

                    <div class="management-field">
                        <label for="outcome">Outcome</label>
                        <select id="outcome" name="outcome" required>
                            <option value="">Choose an outcome</option>
                            <option value="Reunited with owner">Reunited with owner</option>
                            <option value="Placed in foster care">Placed in foster care</option>
                            <option value="Transferred to shelter">Transferred to shelter</option>
                            <option value="Unable to locate">Unable to locate</option>
                        </select>
                    </div>

                    <button class="button" type="submit">Close Case</button>
                </form>
            </div>
        <?php endif; ?>

        <?php if (
				!(
					(
						$role === 'Coordinator' &&
						in_array(
							$case['case_status'],
							['Submitted', 'Verified', 'Assigned', 'Picked Up'],
							true
						)
					) ||
					(
						$role === 'Coordinator' &&
						$case['case_status'] === 'Claimed' &&
						$claimedAssignment
					) ||
					(
						$isAssignedVolunteer &&
						$case['case_status'] === 'Assigned'
					)
				)
		
			): ?>
			<p class="no-actions">There are no management actions available for your role and this case status.</p>
		<?php endif; ?>

    </section>
</main>

<footer class="site-footer">
    <p>Pawthways <span aria-hidden="true">&bull;</span> Rescue <span aria-hidden="true">&bull;</span> Care <span aria-hidden="true">&bull;</span> Together</p>
</footer>

<script>
    const claimErrorDialog = document.getElementById('claim-error-dialog');
    const closeClaimError = document.getElementById('close-claim-error');
    if (claimErrorDialog) {
        claimErrorDialog.showModal();
        closeClaimError?.addEventListener('click', () => claimErrorDialog.close());
    }

    const rejectDialog = document.getElementById('reject-dialog');
    const openRejectButton = document.getElementById('open-reject-dialog');
    const cancelRejectButton = document.getElementById('cancel-reject');

    if (rejectDialog && openRejectButton && cancelRejectButton) {
        openRejectButton.addEventListener('click', () => rejectDialog.showModal());
        cancelRejectButton.addEventListener('click', () => rejectDialog.close());
    }
</script>
</body>
</html>