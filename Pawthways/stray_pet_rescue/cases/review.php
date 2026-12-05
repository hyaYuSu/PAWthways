<?php

require __DIR__ . '/../includes/auth.php';
require_roles(['Coordinator']);

require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Open a case and use its review form.');
}

pawthways_verify_csrf();

$caseId = (int)($_POST['case_id'] ?? 0);
$decision = $_POST['decision'] ?? '';
$reason = trim($_POST['rejection_reason'] ?? '');

if ($caseId < 1 || !in_array($decision, ['Verified', 'Rejected'], true)) {
    exit('Invalid case or decision.');
}

if ($decision === 'Rejected' && $reason === '') {
    exit('Enter a reason when rejecting a case.');
}

try {
    $pdo->beginTransaction();

    $check = $pdo->prepare(
        'SELECT case_status
         FROM `RescueCase`
         WHERE case_id = ?
         FOR UPDATE'
    );
    $check->execute([$caseId]);
    $case = $check->fetch();

    if (!$case || $case['case_status'] !== 'Submitted') {
        $pdo->rollBack();
        exit('This case was already reviewed or does not exist.');
    }

    $savedReason = $decision === 'Rejected' ? $reason : null;

    $updateCase = $pdo->prepare(
        'UPDATE `RescueCase`
         SET case_status = ?, reviewer_person_id = ?, rejection_reason = ?
         WHERE case_id = ?'
    );
    $updateCase->execute([
        $decision,
        $_SESSION['person_id'],
        $savedReason,
        $caseId,
    ]);

    $history = $pdo->prepare(
        'INSERT INTO `CaseUpdate`
            (case_id, changed_by_person_id, old_status, new_status, note)
         VALUES (?, ?, ?, ?, ?)'
    );
    $history->execute([
        $caseId,
        $_SESSION['person_id'],
        'Submitted',
        $decision,
        $decision === 'Rejected' ? $reason : 'Case verified.',
    ]);

    $audit = $pdo->prepare(
        'INSERT INTO `AuditLog` (case_id, person_id, action, details)
         VALUES (?, ?, ?, ?)'
    );
    $audit->execute([
        $caseId,
        $_SESSION['person_id'],
        'CASE_REVIEWED',
        'Case status changed from Submitted to ' . $decision . '.',
    ]);

    $pdo->commit();

    $updatedKey = $decision === 'Verified' ? 'verified' : 'rejected';
    header('Location: view.php?id=' . $caseId . '&updated=' . $updatedKey);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    exit('The review could not be saved. Check your database setup.');
}
