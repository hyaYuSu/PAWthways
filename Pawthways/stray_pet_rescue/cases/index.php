<?php

require __DIR__ . '/../includes/auth.php';
require_roles(['Coordinator', 'Volunteer', 'Administrator']);

require __DIR__ . '/../config/db.php';

$allowedStatuses = [
    'Submitted',
    'Verified',
    'Claimed',
    'Rejected',
    'Assigned',
    'Picked Up',
    'Closed',
];

$allowedAnimals = [
    'Dog',
    'Cat',
    'Bird',
    'Reptile',
    'Small mammal',
    'Other',
];

$role = $_SESSION['role'];
$personId = (int)$_SESSION['person_id'];

$isMyAssignments = !empty($myAssignmentsRoute);
if ($isMyAssignments && $role !== 'Volunteer') {
    http_response_code(403);
    exit('Only Volunteers can view My Assignments.');
}
$listRoute = $isMyAssignments ? 'my_assignments.php' : 'index.php';

$searchTerm = trim((string)($_GET['q'] ?? ''));
$searchTerm = substr($searchTerm, 0, 100);

$status = (string)($_GET['status'] ?? '');
$animalType = (string)($_GET['animal_type'] ?? '');
$page = max(1, (int)($_GET['page'] ?? 1));

if (!in_array($status, $allowedStatuses, true)) {
    $status = '';
}

if (!in_array($animalType, $allowedAnimals, true)) {
    $animalType = '';
}

$perPage = 10;
$where = [];
$params = [];

if ($role === 'Volunteer') {
    $where[] = 'EXISTS (
        SELECT 1
        FROM `Assignment` a
        WHERE a.case_id = c.case_id
          AND a.volunteer_person_id = ?
    )';
    $params[] = $personId;
}

if ($searchTerm !== '') {
    $where[] = '(
        CAST(c.case_id AS CHAR) LIKE ?
        OR c.animal_type LIKE ?
        OR c.approximate_area LIKE ?
    )';

    $searchPattern = '%' . $searchTerm . '%';
    $params[] = $searchPattern;
    $params[] = $searchPattern;
    $params[] = $searchPattern;
}

if ($status !== '') {
    $where[] = 'c.case_status = ?';
    $params[] = $status;
}

if ($animalType !== '') {
    $where[] = 'c.animal_type = ?';
    $params[] = $animalType;
}

$whereSql = $where
    ? ' WHERE ' . implode(' AND ', $where)
    : '';

$countQuery = $pdo->prepare(
    'SELECT COUNT(*)
     FROM `RescueCase` c' . $whereSql
);
$countQuery->execute($params);
$totalCases = (int)$countQuery->fetchColumn();

$totalPages = max(1, (int)ceil($totalCases / $perPage));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$caseQuery = $pdo->prepare(
    'SELECT c.case_id, c.animal_type, c.urgency, c.case_status,
            c.approximate_area, c.created_at
     FROM `RescueCase` c'
     . $whereSql .
    ' ORDER BY c.created_at DESC
      LIMIT ' . (int)$perPage . '
      OFFSET ' . (int)$offset
);
$caseQuery->execute($params);
$cases = $caseQuery->fetchAll();

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $isMyAssignments ? 'My Assignments' : 'Rescue Cases' ?> | Pawthways</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php require __DIR__ . '/../includes/site_header.php'; ?>

<main class="page case-list-page">
    <section class="welcome-row">
        <div>
            <p class="eyebrow">Case management</p>
            <h1><?= $isMyAssignments ? 'My Assignments' : 'Rescue Cases' ?></h1>
            <p class="welcome-copy">
                <?= $isMyAssignments ? 'Manage the rescue cases assigned to you.' : 'Review and manage reported animal rescue cases.' ?>
            </p>
        </div>

        <?php if (!$isMyAssignments): ?><a class="button" href="create.php">New Rescue Report</a><?php endif; ?>
    </section>

    <form class="case-filters" method="get" action="<?= e($listRoute) ?>">
        <div class="filter-field search-field">
            <label for="q">Search cases</label>
            <input
                id="q"
                name="q"
                type="search"
                value="<?= e($searchTerm) ?>"
                placeholder="Search by Case ID, Animal Type, or Area..."
            >
        </div>

        <div class="filter-field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All Statuses</option>
                <?php foreach ($allowedStatuses as $option): ?>
                    <option value="<?= e($option) ?>"
                        <?= $status === $option ? 'selected' : '' ?>>
                        <?= e($option) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-field">
            <label for="animal_type">Animal Type</label>
            <select id="animal_type" name="animal_type">
                <option value="">All Animal Types</option>
                <?php foreach ($allowedAnimals as $option): ?>
                    <option value="<?= e($option) ?>"
                        <?= $animalType === $option ? 'selected' : '' ?>>
                        <?= e($option) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="filter-actions">
            <button class="button" type="submit">Search</button>
            <a class="button button-secondary" href="<?= e($listRoute) ?>">Clear Filters</a>
        </div>
    </form>

    <section class="panel case-table-panel" aria-label="Rescue case results">
        <?php if (!$cases): ?>
            <div class="case-empty-state">
                <h2>No rescue cases found</h2>
                <p>Try changing your search or clearing the filters.</p>
            </div>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table case-table">
                    <thead>
                        <tr>
                            <th scope="col">Case ID</th>
                            <th scope="col">Animal Type</th>
                            <th scope="col">Urgency</th>
                            <th scope="col">Status</th>
                            <th scope="col">Area</th>
                            <th scope="col">Date Reported</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cases as $case): ?>
                            <?php
                            $urgencyClass = strtolower(
                                str_replace(' ', '-', (string)$case['urgency'])
                            );
                            $statusClass = strtolower(
                                str_replace(' ', '-', (string)$case['case_status'])
                            );
                            $reportedDate = strtotime((string)$case['created_at']);
                            ?>
                            <tr>
                                <td>
                                    <a class="case-link"
                                       href="view.php?id=<?= (int)$case['case_id'] ?>">
                                        R-<?= (int)$case['case_id'] ?>
                                    </a>
                                </td>
                                <td><?= e($case['animal_type']) ?></td>
                                <td>
                                    <span class="badge urgency-<?= e($urgencyClass) ?>">
                                        <?= e($case['urgency']) ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge case-status status-<?= e($statusClass) ?>">
                                        <?= e($case['case_status']) ?>
                                    </span>
                                </td>
                                <td><?= e($case['approximate_area']) ?></td>
                                <td>
                                    <?= $reportedDate ? e(date('M j, Y', $reportedDate)) : '—' ?>
                                </td>
                                <td>
                                    <a class="view-details"
                                       href="view.php?id=<?= (int)$case['case_id'] ?>">
                                        View Details
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php
            $startPage = max(1, $page - 1);
            $endPage = min($totalPages, $startPage + 2);
            $startPage = max(1, $endPage - 2);
            ?>

            <nav class="pagination" aria-label="Case list pages">
                <?php if ($page > 1): ?>
                    <a href="<?= e($listRoute) ?>?<?= e(http_build_query(array_merge($_GET, ['page' => $page - 1]))) ?>">
                        Previous
                    </a>
                <?php else: ?>
                    <span class="pagination-disabled">Previous</span>
                <?php endif; ?>

                <?php for ($pageNumber = $startPage; $pageNumber <= $endPage; $pageNumber++): ?>
                    <?php if ($pageNumber === $page): ?>
                        <span class="pagination-current" aria-current="page">
                            Page <?= $pageNumber ?>
                        </span>
                    <?php else: ?>
                        <a href="<?= e($listRoute) ?>?<?= e(http_build_query(array_merge($_GET, ['page' => $pageNumber]))) ?>">
                            Page <?= $pageNumber ?>
                        </a>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="<?= e($listRoute) ?>?<?= e(http_build_query(array_merge($_GET, ['page' => $page + 1]))) ?>">
                        Next
                    </a>
                <?php else: ?>
                    <span class="pagination-disabled">Next</span>
                <?php endif; ?>
            </nav>

            <p class="result-count">
                Showing <?= count($cases) ?> of <?= (int)$totalCases ?> cases
            </p>
        <?php endif; ?>
    </section>
</main>

<footer class="site-footer">
    <p>Pawthways <span aria-hidden="true">&bull;</span> Rescue <span aria-hidden="true">&bull;</span> Care <span aria-hidden="true">&bull;</span> Together</p>
</footer>
</body>
</html>