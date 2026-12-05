<?php

require __DIR__ . '/includes/auth.php';
require_roles(['Coordinator', 'Volunteer', 'Administrator']);
require __DIR__ . '/config/db.php';

$name = $_SESSION['name'] ?? 'Staff member';
$role = $_SESSION['role'] ?? '';
$personId = (int)($_SESSION['person_id'] ?? 0);
$isVolunteer = $role === 'Volunteer';

function h($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function caseDate($value): string
{
    if (empty($value)) {
        return '—';
    }

    $timestamp = strtotime((string)$value);
    return $timestamp ? date('M j, Y', $timestamp) : '—';
}


if ($isVolunteer) {
    $statusQuery = $pdo->prepare(
        "SELECT c.case_status, COUNT(DISTINCT c.case_id) AS total
         FROM `RescueCase` c
         JOIN `Assignment` a ON a.case_id = c.case_id
         WHERE a.volunteer_person_id = ?
         GROUP BY c.case_status"
    );
    $statusQuery->execute([$personId]);
    $statusRows = $statusQuery->fetchAll();

    $openQuery = $pdo->prepare(
        "SELECT COUNT(DISTINCT c.case_id)
         FROM `RescueCase` c
         JOIN `Assignment` a ON a.case_id = c.case_id
         WHERE a.volunteer_person_id = ?
           AND a.assignment_status = 'Active'
           AND c.case_status NOT IN ('Closed', 'Rejected')"
    );
    $openQuery->execute([$personId]);
    $openCount = (int)$openQuery->fetchColumn();

    $pickupQuery = $pdo->prepare(
        "SELECT COUNT(DISTINCT c.case_id)
         FROM `RescueCase` c
         JOIN `Assignment` a ON a.case_id = c.case_id
         WHERE a.volunteer_person_id = ?
           AND a.assignment_status = 'Active'
           AND c.case_status = 'Assigned'"
    );
    $pickupQuery->execute([$personId]);
    $pickupCount = (int)$pickupQuery->fetchColumn();

    $progressQuery = $pdo->prepare(
        "SELECT COUNT(DISTINCT c.case_id)
         FROM `RescueCase` c
         JOIN `Assignment` a ON a.case_id = c.case_id
         WHERE a.volunteer_person_id = ?
           AND a.assignment_status = 'Active'
           AND c.case_status = 'Picked Up'"
    );
    $progressQuery->execute([$personId]);
    $progressCount = (int)$progressQuery->fetchColumn();

    $closedQuery = $pdo->prepare(
        "SELECT COUNT(DISTINCT c.case_id)
         FROM `RescueCase` c
         JOIN `Assignment` a ON a.case_id = c.case_id
         WHERE a.volunteer_person_id = ?
           AND c.case_status = 'Closed'
           AND YEAR(c.closed_at) = YEAR(CURRENT_DATE())
           AND MONTH(c.closed_at) = MONTH(CURRENT_DATE())"
    );
    $closedQuery->execute([$personId]);
    $closedCount = (int)$closedQuery->fetchColumn();

    $recentQuery = $pdo->prepare(
        "SELECT DISTINCT c.case_id, c.animal_type, c.urgency,
                c.case_status, c.approximate_area, c.created_at
         FROM `RescueCase` c
         JOIN `Assignment` a ON a.case_id = c.case_id
         WHERE a.volunteer_person_id = ?
           AND a.assignment_status = 'Active'
           AND c.case_status NOT IN ('Closed', 'Rejected')
         ORDER BY c.created_at DESC
         LIMIT 5"
    );
    $recentQuery->execute([$personId]);
    $recentCases = $recentQuery->fetchAll();

    $urgentQuery = $pdo->prepare(
        "SELECT DISTINCT c.case_id, c.animal_type, c.urgency,
                c.case_status, c.approximate_area, c.created_at
         FROM `RescueCase` c
         JOIN `Assignment` a ON a.case_id = c.case_id
         WHERE a.volunteer_person_id = ?
           AND a.assignment_status = 'Active'
           AND c.urgency IN ('High', 'Critical')
           AND c.case_status NOT IN ('Closed', 'Rejected')
         ORDER BY c.created_at DESC
         LIMIT 5"
    );
    $urgentQuery->execute([$personId]);
    $urgentCases = $urgentQuery->fetchAll();

    $statLabels = [
        'Open Cases',
        'Pickup Needed',
        'In Progress',
        'Closed This Month',
    ];
    $statValues = [$openCount, $pickupCount, $progressCount, $closedCount];
    $recentHeading = 'My Recent Assignments';
    $caseListUrl = 'cases/my_assignments.php';
} else {
    $statusRows = $pdo->query(
        "SELECT case_status, COUNT(*) AS total
         FROM `RescueCase`
         GROUP BY case_status"
    )->fetchAll();

    $openCount = (int)$pdo->query(
        "SELECT COUNT(*)
         FROM `RescueCase`
         WHERE case_status NOT IN ('Closed', 'Rejected')"
    )->fetchColumn();

    $reviewCount = (int)$pdo->query(
        "SELECT COUNT(*)
         FROM `RescueCase`
         WHERE case_status = 'Submitted'"
    )->fetchColumn();

    $assignmentCount = (int)$pdo->query(
        "SELECT COUNT(*)
         FROM `Assignment`
         WHERE assignment_status = 'Active'"
    )->fetchColumn();

    $closedCount = (int)$pdo->query(
        "SELECT COUNT(*)
         FROM `RescueCase`
         WHERE case_status = 'Closed'
           AND YEAR(closed_at) = YEAR(CURRENT_DATE())
           AND MONTH(closed_at) = MONTH(CURRENT_DATE())"
    )->fetchColumn();

    $recentCases = $pdo->query(
        "SELECT case_id, animal_type, urgency, case_status,
                approximate_area, created_at
         FROM `RescueCase`
         WHERE case_status <> 'Rejected'
         ORDER BY created_at DESC
         LIMIT 5"
    )->fetchAll();

    $urgentCases = $pdo->query(
        "SELECT case_id, animal_type, urgency, case_status,
                approximate_area, created_at
         FROM `RescueCase`
         WHERE urgency IN ('High', 'Critical')
           AND case_status NOT IN ('Closed', 'Rejected')
         ORDER BY FIELD(urgency, 'Critical', 'High'), created_at DESC
         LIMIT 5"
    )->fetchAll();

    $statLabels = [
        'Open Cases',
        'Awaiting Review',
        'Active Assignments',
        'Closed This Month',
    ];
    $statValues = [$openCount, $reviewCount, $assignmentCount, $closedCount];
    $recentHeading = 'Recent Rescue Cases';
    $caseListUrl = 'cases/index.php';
}

$statusCounts = [
    'Submitted' => 0,
    'Verified' => 0,
    'Assigned' => 0,
    'Picked Up' => 0,
	'Claimed' => 0,
    'Closed' => 0,
    'Rejected' => 0,
];

foreach ($statusRows as $row) {
    $status = $row['case_status'];
    if (array_key_exists($status, $statusCounts)) {
        $statusCounts[$status] = (int)$row['total'];
    }
}

$totalCases = array_sum($statusCounts);
$progressMaximum = max($statusCounts ?: [0]);
$progressMaximum = max(1, $progressMaximum);

$profileLinks = [
    'Coordinator' => [
        ['label' => 'Rescue Cases', 'href' => 'cases/index.php'],
        ['label' => 'Reports', 'href' => 'reports/index.php'],
    ],
    'Volunteer' => [
        ['label' => 'Rescue Cases', 'href' => 'cases/my_assignments.php'],
    ],
    'Administrator' => [
        ['label' => 'Rescue Cases', 'href' => 'cases/index.php'],
        ['label' => 'Reports', 'href' => 'reports/index.php'],
        ['label' => 'People & Groups', 'href' => 'admin/users.php'],
    ],
];

$navigation = $profileLinks[$role] ?? [];
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dashboard | Pawthways</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<?php require __DIR__ . '/includes/site_header.php'; ?>

<main class="page">
    <?php if (!empty($_SESSION['login_message'])): ?>
        <p class="login-message">
            <?= h($_SESSION['login_message']) ?>
        </p>
        <?php unset($_SESSION['login_message']); ?>
    <?php endif; ?>

    <section class="welcome-row">
        <div>
            <p class="eyebrow">Staff dashboard</p>
            <h1>Good morning, <?= h($name) ?>.</h1>
            <p class="welcome-copy">
                Here's what's happening in Davao's rescue community.
            </p>
        </div>


    </section>

    <section class="stats" aria-label="Case summary">
        <?php foreach ($statLabels as $index => $label): ?>
            <article class="stat-card">
                <p class="stat-label"><?= h($label) ?></p>
                <p class="stat-number"><?= (int)$statValues[$index] ?></p>
            </article>
        <?php endforeach; ?>
    </section>

    <div class="dashboard-grid">
        <section class="panel">
            <div class="section-heading">
                <h2><?= h($recentHeading) ?></h2>
                <a class="text-link" href="<?= h($caseListUrl) ?>">View All &rarr;</a>
            </div>

            <?php if (!$recentCases): ?>
                <p class="empty-state">There are no cases to show right now.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th scope="col">Case ID</th>
                                <th scope="col">Animal Type</th>
                                <th scope="col">Urgency</th>
                                <th scope="col">Status</th>
                                <th scope="col">Area</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentCases as $case): ?>
                                <tr>
                                    <td>
                                        <a class="case-link"
                                           href="cases/view.php?id=<?= (int)$case['case_id'] ?>">
                                            #<?= (int)$case['case_id'] ?>
                                        </a>
                                    </td>
                                    <td><?= h($case['animal_type']) ?></td>
                                    <td>
                                        <span class="badge urgency-<?= h(strtolower((string)$case['urgency'])) ?>">
                                            <?= h($case['urgency']) ?>
                                        </span>
                                    </td>
                                    <td>
                                        <span class="badge status-badge">
                                            <?= h($case['case_status']) ?>
                                        </span>
                                    </td>
                                    <td><?= h($case['approximate_area']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="panel status-panel">
            <div class="section-heading">
                <h2>Case Status Overview</h2>
            </div>

            <?php if ($totalCases === 0): ?>
                <p class="empty-state">No case status totals are available yet.</p>
            <?php else: ?>
                <div class="status-list">
                    <?php foreach ($statusCounts as $status => $total): ?>
                        <?php
                        $percent = (int)round(($total / $progressMaximum) * 100);
                        ?>
                        <div class="status-item">
                            <div class="status-label">
                                <span><?= h($status) ?></span>
                                <strong><?= (int)$total ?></strong>
                            </div>
                            <div
                                class="status-track"
                                role="progressbar"
                                aria-label="<?= h($status) ?> cases"
                                aria-valuenow="<?= (int)$total ?>"
                                aria-valuemin="0"
                                aria-valuemax="<?= (int)$progressMaximum ?>"
                            >
                                <span style="width: <?= $percent ?>%"></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <section class="panel urgent-panel">
        <div class="section-heading">
            <h2>Urgent Cases</h2>
            <a class="text-link" href="<?= h($caseListUrl) ?>">View All &rarr;</a>
        </div>

        <?php if (!$urgentCases): ?>
            <p class="empty-state">There are no urgent open cases right now.</p>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Case ID</th>
                            <th scope="col">Animal Type</th>
                            <th scope="col">Urgency</th>
                            <th scope="col">Status</th>
                            <th scope="col">Area</th>
                            <th scope="col">Date Reported</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($urgentCases as $case): ?>
                            <tr>
                                <td>
                                    <a class="case-link"
                                       href="cases/view.php?id=<?= (int)$case['case_id'] ?>">
                                        #<?= (int)$case['case_id'] ?>
                                    </a>
                                </td>
                                <td><?= h($case['animal_type']) ?></td>
                                <td>
                                    <span class="badge urgency-<?= h(strtolower((string)$case['urgency'])) ?>">
                                        <?= h($case['urgency']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge status-badge">
                                        <?= h($case['case_status']) ?>
                                    </span>
                                </td>
                                <td><?= h($case['approximate_area']) ?></td>
                                <td><?= h(caseDate($case['created_at'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</main>

<footer class="site-footer">
    <p>Pawthways <span aria-hidden="true">&bull;</span> Rescue <span aria-hidden="true">&bull;</span> Care <span aria-hidden="true">&bull;</span> Together</p>
</footer>
</body>
</html>
