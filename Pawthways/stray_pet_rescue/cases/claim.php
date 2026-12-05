<?php

require __DIR__ . '/../includes/auth.php';
require_roles(['Coordinator']);

require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use the claim form on the case page.');
}

pawthways_verify_csrf();

$caseId = (int)($_POST['case_id'] ?? 0);
$groupId = (int)($_POST['group_id'] ?? 0);
$coordinatorId = (int)$_SESSION['person_id'];

if ($caseId < 1 || $groupId < 1) {
    http_response_code(400);
    exit('Choose a valid case and rescue group.');
}

try {
    $pdo->beginTransaction();

    // Lock the case so concurrent claim attempts cannot both succeed.
    $caseQuery = $pdo->prepare(
        'SELECT case_status
         FROM `RescueCase`
         WHERE case_id = ?
         FOR UPDATE'
    );
    $caseQuery->execute([$caseId]);
    $case = $caseQuery->fetch();

    if (!$case || $case['case_status'] !== 'Verified') {
        $pdo->rollBack();
        header('Location: view.php?id=' . $caseId . '&claim_error=unavailable');
        exit;
    }

    // Confirm the selected rescue group is active.
    $groupQuery = $pdo->prepare(
        'SELECT group_name
         FROM `RescueGroup`
         WHERE group_id = ?
           AND is_active = 1
         FOR UPDATE'
    );
    $groupQuery->execute([$groupId]);
    $groupName = $groupQuery->fetchColumn();

    if (!$groupName) {
        $pdo->rollBack();
        http_response_code(400);
        exit('Choose an active rescue group.');
    }

    // Reserve the case for the group. A volunteer is assigned later.
    $insertAssignment = $pdo->prepare(
        'INSERT INTO `Assignment`
            (case_id, group_id, assigned_by_person_id,
             volunteer_person_id, assignment_status)
         VALUES (?, ?, ?, NULL, ?)'
    );
    $insertAssignment->execute([
        $caseId,
        $groupId,
        $coordinatorId,
        'Claimed',
    ]);

    $updateCase = $pdo->prepare(
        'UPDATE `RescueCase`
         SET case_status = ?
         WHERE case_id = ?'
    );
    $updateCase->execute(['Claimed', $caseId]);

    $history = $pdo->prepare(
        'INSERT INTO `CaseUpdate`
            (case_id, changed_by_person_id, old_status, new_status, note)
         VALUES (?, ?, ?, ?, ?)'
    );
    $history->execute([
        $caseId,
        $coordinatorId,
        'Verified',
        'Claimed',
        'Claimed by rescue group: ' . $groupName,
    ]);

    $audit = $pdo->prepare(
        'INSERT INTO `AuditLog` (case_id, person_id, action, details)
         VALUES (?, ?, ?, ?)'
    );
    $audit->execute([
        $caseId,
        $coordinatorId,
        'CASE_CLAIMED',
        'Case claimed by rescue group: ' . $groupName,
    ]);

    $pdo->commit();

    header('Location: view.php?id=' . $caseId . '&updated=claimed');
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    header('Location: view.php?id=' . $caseId . '&claim_error=failed');
    exit;
}
