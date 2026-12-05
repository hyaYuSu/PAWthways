<?php

require __DIR__ . '/../includes/auth.php';
require_roles(['Coordinator']);

require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Use the assignment form on a case page.');
}

pawthways_verify_csrf();

$caseId = (int)($_POST['case_id'] ?? 0);
$volunteerId = (int)($_POST['volunteer_person_id'] ?? 0);
$coordinatorId = (int)$_SESSION['person_id'];

if ($caseId < 1 || $volunteerId < 1) {
    http_response_code(400);
    exit('Choose a valid case and volunteer.');
}

try {
    $pdo->beginTransaction();

    // Lock the case so assignment cannot race with another case update.
    $caseQuery = $pdo->prepare(
        'SELECT case_status
         FROM `RescueCase`
         WHERE case_id = ?
         FOR UPDATE'
    );
    $caseQuery->execute([$caseId]);
    $case = $caseQuery->fetch();

    if (!$case || $case['case_status'] !== 'Claimed') {
        $pdo->rollBack();
        http_response_code(409);
        exit('This case is not waiting for volunteer assignment.');
    }

    // Lock and retrieve the claim made for this case.
    $claimQuery = $pdo->prepare(
        "SELECT a.assignment_id, a.group_id, g.group_name
         FROM `Assignment` a
         JOIN `RescueGroup` g ON g.group_id = a.group_id
         WHERE a.case_id = ?
           AND a.assignment_status = 'Claimed'
           AND g.is_active = 1
         FOR UPDATE"
    );
    $claimQuery->execute([$caseId]);
    $claim = $claimQuery->fetch();

    if (!$claim) {
        $pdo->rollBack();
        http_response_code(409);
        exit('No active rescue group claim was found for this case.');
    }

    // The volunteer must be active and belong to the claiming group.
    $volunteerQuery = $pdo->prepare(
        "SELECT p.person_id, p.name
         FROM `Person` p
         JOIN `Role` r ON r.role_id = p.role_id
         WHERE p.person_id = ?
           AND p.group_id = ?
           AND p.is_active = 1
           AND r.role_name = 'Volunteer'
         FOR UPDATE"
    );
    $volunteerQuery->execute([$volunteerId, $claim['group_id']]);
    $volunteer = $volunteerQuery->fetch();

    if (!$volunteer) {
        $pdo->rollBack();
        http_response_code(400);
        exit('Choose an active volunteer from the claiming rescue group.');
    }

    $updateAssignment = $pdo->prepare(
        "UPDATE `Assignment`
         SET volunteer_person_id = ?,
             assignment_status = 'Active'
         WHERE assignment_id = ?
           AND assignment_status = 'Claimed'"
    );
    $updateAssignment->execute([$volunteerId, $claim['assignment_id']]);

    if ($updateAssignment->rowCount() !== 1) {
        $pdo->rollBack();
        http_response_code(409);
        exit('This claim has already been assigned.');
    }

    $updateCase = $pdo->prepare(
        'UPDATE `RescueCase`
         SET case_status = ?
         WHERE case_id = ?'
    );
    $updateCase->execute(['Assigned', $caseId]);

    $history = $pdo->prepare(
        'INSERT INTO `CaseUpdate`
            (case_id, changed_by_person_id, old_status, new_status, note)
         VALUES (?, ?, ?, ?, ?)'
    );
    $history->execute([
        $caseId,
        $coordinatorId,
        'Claimed',
        'Assigned',
        'Volunteer assigned: ' . $volunteer['name'],
    ]);

    $audit = $pdo->prepare(
        'INSERT INTO `AuditLog` (case_id, person_id, action, details)
         VALUES (?, ?, ?, ?)'
    );
    $audit->execute([
        $caseId,
        $coordinatorId,
        'CASE_ASSIGNED',
        'Volunteer ' . $volunteer['name'] .
            ' assigned to group ' . $claim['group_name'] . '.',
    ]);

    $pdo->commit();

    header('Location: view.php?id=' . $caseId . '&updated=assigned');
    exit;
} catch (Throwable $exception) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    http_response_code(500);
    exit('The volunteer assignment could not be saved. No assignment changes were kept.');
}