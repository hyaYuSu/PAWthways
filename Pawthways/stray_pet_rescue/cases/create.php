<?php

require __DIR__ . '/../includes/auth.php';
require __DIR__ . '/../includes/csrf.php';
require __DIR__ . '/../config/db.php';

function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

$animals = ['Dog', 'Cat', 'Bird', 'Reptile', 'Small mammal', 'Other'];
$urgencies = ['Low', 'Medium', 'High', 'Critical'];

$values = [
    'reporter_name' => '',
    'reporter_contact' => '',
    'animal_type' => '',
    'urgency' => '',
    'sighting_date' => '',
    'sighting_time' => '',
    'approximate_area' => '',
    'exact_location' => '',
    'description' => '',
];

$errors = [];
$formError = '';
$confirmationCode = '';

if (isset($_GET['submitted']) && (int)$_GET['submitted'] > 0) {
    $confirmationCode = 'R-' . str_pad((string)(int)$_GET['submitted'], 4, '0', STR_PAD_LEFT);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    pawthways_verify_csrf();
    foreach ($values as $field => $oldValue) {
        $values[$field] = trim($_POST[$field] ?? '');
    }

    if ($values['reporter_name'] === '') {
        $errors['reporter_name'] = 'Enter your name.';
    }

    if (!in_array($values['animal_type'], $animals, true)) {
        $errors['animal_type'] = 'Choose an animal type.';
    }

    if (!in_array($values['urgency'], $urgencies, true)) {
        $errors['urgency'] = 'Choose an urgency level.';
    }

    if ($values['sighting_date'] === '') {
        $errors['sighting_date'] = 'Enter the sighting date.';
    }

    if ($values['sighting_time'] === '') {
        $errors['sighting_time'] = 'Enter the sighting time.';
    }

    if ($values['approximate_area'] === '') {
        $errors['approximate_area'] = 'Enter the approximate area.';
    }

    if ($values['description'] === '') {
        $errors['description'] = 'Describe what you observed.';
    }

    $sightingDateTime = null;

    if (
        $values['sighting_date'] !== '' &&
        $values['sighting_time'] !== ''
    ) {
        $parsedDate = DateTime::createFromFormat(
            '!Y-m-d H:i',
            $values['sighting_date'] . ' ' . $values['sighting_time']
        );

        if (!$parsedDate) {
            $errors['sighting_date'] = 'Enter a valid date and time.';
        } else {
            $sightingDateTime = $parsedDate->format('Y-m-d H:i:s');
        }
    }

    if (count($errors) === 0) {
        $actorId = null;

        if (!empty($_SESSION['person_id'])) {
            $actorId = (int)$_SESSION['person_id'];
        }

        try {
            $pdo->beginTransaction();

            $insertCase = $pdo->prepare(
                'INSERT INTO `RescueCase`
                    (reporter_person_id, reporter_name, reporter_contact,
                     animal_type, description, sighting_time, approximate_area,
                     exact_location, urgency)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            $insertCase->execute([
                $actorId,
                $values['reporter_name'],
                $values['reporter_contact'] === ''
                    ? null
                    : $values['reporter_contact'],
                $values['animal_type'],
                $values['description'],
                $sightingDateTime,
                $values['approximate_area'],
                $values['exact_location'] === ''
                    ? null
                    : $values['exact_location'],
                $values['urgency'],
            ]);

            $caseId = (int)$pdo->lastInsertId();

            $history = $pdo->prepare(
                'INSERT INTO `CaseUpdate`
                    (case_id, changed_by_person_id, old_status, new_status, note)
                 VALUES (?, ?, NULL, ?, ?)'
            );

            $history->execute([
                $caseId,
                $actorId,
                'Submitted',
                'Public report submitted.',
            ]);

            $audit = $pdo->prepare(
                'INSERT INTO `AuditLog`
                    (case_id, person_id, action, details)
                 VALUES (?, ?, ?, ?)'
            );

            $audit->execute([
                $caseId,
                $actorId,
                'PUBLIC_CASE_CREATED',
                'A public rescue report was submitted.',
            ]);

            $pdo->commit();

            header('Location: create.php?submitted=' . $caseId);
            exit;
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $formError = 'We could not save your report. Please try again.';
        }
    }
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Report an Animal | Pawthways</title>
    <link rel="stylesheet" href="../assets/css/home.css">
</head>
<body class="homepage">

    <?php require __DIR__ . '/../includes/site_header.php'; ?>

    <main class="report-main">
        <?php if ($confirmationCode !== ''): ?>
            <section class="report-confirmation">
                <p class="eyebrow">Report received</p>
                <h1>Your report has been submitted.</h1>
                <p>
                    Thank you for helping connect an animal in need with people
                    who can help.
                </p>
                <div class="confirmation-reference">
                    Case reference: <?= e($confirmationCode) ?>
                </div>
                <a class="primary-button" href="../index.php">Back to homepage</a>
            </section>
        <?php else: ?>
            <div class="report-heading">
                <p class="eyebrow">Public report form</p>
                <h1>Report a Stray or Injured Animal</h1>
                <p>Your report helps connect animals in need with people who can help.</p>
            </div>

            <section class="report-form-wrap">
                <?php if ($formError !== ''): ?>
                    <p class="form-error"><?= e($formError) ?></p>
                <?php endif; ?>

                <form method="post" action="create.php" id="reportForm" novalidate>
<input type="hidden" name="_csrf" value="<?= e(pawthways_csrf_token()) ?>">
                    <div class="report-grid">
                        <div class="report-field">
                            <label for="reporter_name">Reporter Name *</label>
                            <input id="reporter_name" name="reporter_name"
                                   value="<?= e($values['reporter_name']) ?>"
                                   required aria-describedby="error_reporter_name">
                            <span class="field-error" id="error_reporter_name">
                                <?= e($errors['reporter_name'] ?? '') ?>
                            </span>
                        </div>

                        <div class="report-field">
                            <label for="reporter_contact">Contact Information</label>
                            <input id="reporter_contact" name="reporter_contact"
                                   value="<?= e($values['reporter_contact']) ?>"
                                   aria-describedby="error_reporter_contact">
                            <span class="field-error" id="error_reporter_contact"></span>
                        </div>

                        <div class="report-field">
                            <label for="animal_type">Animal Type *</label>
                            <select id="animal_type" name="animal_type" required
                                    aria-describedby="error_animal_type">
                                <option value="">Choose an animal type</option>
                                <?php foreach ($animals as $animal): ?>
                                    <option value="<?= e($animal) ?>"
                                        <?= $values['animal_type'] === $animal ? 'selected' : '' ?>>
                                        <?= e($animal) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="field-error" id="error_animal_type">
                                <?= e($errors['animal_type'] ?? '') ?>
                            </span>
                        </div>

                        <div class="report-field">
                            <label for="urgency">Urgency Level *</label>
                            <select id="urgency" name="urgency" required
                                    aria-describedby="error_urgency">
                                <option value="">Choose an urgency level</option>
                                <?php foreach ($urgencies as $urgency): ?>
                                    <option value="<?= e($urgency) ?>"
                                        <?= $values['urgency'] === $urgency ? 'selected' : '' ?>>
                                        <?= e($urgency) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="field-error" id="error_urgency">
                                <?= e($errors['urgency'] ?? '') ?>
                            </span>
                        </div>

                        <div class="report-field">
                            <label for="sighting_date">Sighting Date *</label>
                            <input id="sighting_date" name="sighting_date"
                                   type="date" value="<?= e($values['sighting_date']) ?>"
                                   required aria-describedby="error_sighting_date">
                            <span class="field-error" id="error_sighting_date">
                                <?= e($errors['sighting_date'] ?? '') ?>
                            </span>
                        </div>

                        <div class="report-field">
                            <label for="sighting_time">Sighting Time *</label>
                            <input id="sighting_time" name="sighting_time"
                                   type="time" value="<?= e($values['sighting_time']) ?>"
                                   required aria-describedby="error_sighting_time">
                            <span class="field-error" id="error_sighting_time">
                                <?= e($errors['sighting_time'] ?? '') ?>
                            </span>
                        </div>

                        <div class="report-field">
                            <label for="approximate_area">Approximate Area *</label>
                            <input id="approximate_area" name="approximate_area"
                                   value="<?= e($values['approximate_area']) ?>"
                                   required aria-describedby="error_approximate_area">
                            <span class="field-error" id="error_approximate_area">
                                <?= e($errors['approximate_area'] ?? '') ?>
                            </span>
                        </div>

                        <div class="report-field">
                            <label for="exact_location">Exact Location</label>
                            <input id="exact_location" name="exact_location"
                                   value="<?= e($values['exact_location']) ?>">
                        </div>

                        <div class="report-field full">
                            <label for="description">Description *</label>
                            <textarea id="description" name="description"
                                      required aria-describedby="error_description"><?= e($values['description']) ?></textarea>
                            <span class="field-error" id="error_description">
                                <?= e($errors['description'] ?? '') ?>
                            </span>
                        </div>
                    </div>

                    <p class="muted">Fields marked * are required.</p>

                    <div class="report-actions">
                        <button class="primary-button" type="submit">Submit Report</button>
                        <button class="outline-button" type="reset">Clear Form</button>
                    </div>
                </form>
            </section>
        <?php endif; ?>
    </main>

    <footer class="public-footer">
        Pawthways · Rescue · Care · Together
    </footer>

    <script>
        const reportForm = document.getElementById('reportForm');

        if (reportForm) {
            reportForm.addEventListener('submit', function (event) {
                let firstInvalid = null;

                reportForm.querySelectorAll('[required]').forEach(function (field) {
                    const error = document.getElementById('error_' + field.id);
                    const missing = field.value.trim() === '';

                    if (error) {
                        error.textContent = missing ? 'This field is required.' : '';
                    }

                    field.setAttribute('aria-invalid', missing ? 'true' : 'false');

                    if (missing && firstInvalid === null) {
                        firstInvalid = field;
                    }
                });

                if (firstInvalid) {
                    event.preventDefault();
                    firstInvalid.focus();
                }
            });

            reportForm.addEventListener('reset', function () {
                reportForm.querySelectorAll('.field-error').forEach(function (error) {
                    error.textContent = '';
                });

                reportForm.querySelectorAll('[aria-invalid]').forEach(function (field) {
                    field.removeAttribute('aria-invalid');
                });
            });
        }
    </script>
</body>
</html>