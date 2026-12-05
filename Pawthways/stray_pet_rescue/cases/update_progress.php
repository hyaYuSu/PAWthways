
<?php

require __DIR__ . '/../includes/auth.php';
require_roles(['Coordinator', 'Volunteer']);

require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use a progress form on the case page.');
}

pawthways_verify_csrf();

$caseId = (int)($_POST['case_id'] ?? 0);
$action = $_POST['action'] ?? '';
$outcome = trim($_POST['outcome'] ?? '');
$role = $_SESSION['role'];
$personId = (int)$_SESSION['person_id'];

$allowedOutcomes = [
    'Reunited with owner',
    'Placed in foster care',
    'Transferred to shelter',
    'Unable to locate',
];

if ($caseId < 1 || !in_array($action, ['pickup', 'close'], true)) {
    http_response_code(400);
    exit('Invalid case or action.');
}

if ($action === 'close' && $role !== 'Coordinator') {
    http_response_code(403);
    exit('Only a Coordinator may close a case.');
}

if ($action === 'close' && !in_array($outcome, $allowedOutcomes, true)) {
    http_response_code(400);
    exit('Choose a valid outcome before closing the case.');
}

try {
    $pdo->beginTransaction();

    $sql = '
        SELECT c.case_status, a.assignment_id
        FROM `RescueCase` c
        JOIN `Assignment` a ON a.case_id = c.case_id
        WHERE c.case_id = ?
          AND a.assignment_status = ?
    ';
    $params = [$caseId, 'Active'];

    if ($role === 'Volunteer') {
        $sql .= ' AND a.volunteer_person_id = ?';
        $params[] = $personId;
    }

    $sql .= ' FOR UPDATE';

    $check = $pdo->prepare($sql);
    $check->execute($params);
    $row = $check->fetch();

    if (!$row) {
        $pdo->rollBack();
        http_response_code(403);
        exit('You are not authorized for an active assignment on this case.');
    }

    if ($action === 'pickup' && $row['case_status'] === 'Assigned') {
        $oldStatus = 'Assigned';
        $newStatus = 'Picked Up';

        $updateCase = $pdo->prepare(
            'UPDATE `RescueCase`
             SET case_status = ?
             WHERE case_id = ?'
        );
        $updateCase->execute([$newStatus, $caseId]);

        $note = 'Animal pickup recorded.';
        $auditAction = 'CASE_PICKED_UP';
        $auditDetails = 'Case marked as Picked Up.';
    } elseif (
        $action === 'close' &&
        $role === 'Coordinator' &&
        $row['case_status'] === 'Picked Up'
    ) {
        $oldStatus = 'Picked Up';
        $newStatus = 'Closed';

        $updateCase = $pdo->prepare(
            'UPDATE `RescueCase`
             SET case_status = ?, outcome = ?, closed_at = NOW()
             WHERE case_id = ?'
        );
        $updateCase->execute([$newStatus, $outcome, $caseId]);

        $completeAssignment = $pdo->prepare(
            'UPDATE `Assignment`
             SET assignment_status = ?, ended_at = NOW()
             WHERE assignment_id = ?'
        );
        $completeAssignment->execute([
            'Completed',
            $row['assignment_id'],
        ]);

        $note = 'Case closed. Outcome: ' . $outcome;
        $auditAction = 'CASE_CLOSED';
        $auditDetails = 'Case closed with outcome: ' . $outcome . '.';
    } else {
        $pdo->rollBack();
        http_response_code(409);
        exit('This case is not at the right status for that action.');
    }

    $history = $pdo->prepare(
        'INSERT INTO `CaseUpdate`
            (case_id, changed_by_person_id, old_status, new_status, note)
         VALUES (?, ?, ?, ?, ?)'
    );
    $history->execute([
        $caseId,
        $personId,
        $oldStatus,
        $newStatus,
        $note,
    ]);

    $audit = $pdo->prepare(
        'INSERT INTO `AuditLog` (case_id, person_id, action, details)
         VALUES (?, ?, ?, ?)'
    );
    $audit->execute([
        $caseId,
        $personId,
        $auditAction,
        $auditDetails,
    ]);

    $pdo->commit();

    $updatedKey = $action === 'pickup' ? 'picked_up' : 'closed';
    header('Location: view.php?id=' . $caseId . '&updated=' . $updatedKey);
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    exit('The progress update could not be saved. No changes were kept.');
}