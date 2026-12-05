<?php

require __DIR__ . '/../includes/auth.php';
require_roles(['Coordinator', 'Administrator']);

require __DIR__ . '/../config/db.php';

function e($value): string
{
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function isValidReportDate(string $value): bool
{
    $date = DateTime::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value;
}


$statuses = [
    'Submitted',
    'Verified',
    'Rejected',
    'Claimed',
    'Assigned',
    'Picked Up',
    'Closed',
];

$animalTypes = [
    'Dog',
    'Cat',
    'Bird',
    'Reptile',
    'Small mammal',
    'Other',
];

$range = (string)($_GET['range'] ?? '30');
$allowedRanges = ['7', '30', '90', 'custom'];

if (!in_array($range, $allowedRanges, true)) {
    $range = '30';
}

$today = new DateTimeImmutable('today');

if ($range === 'custom') {
    $dateFrom = (string)($_GET['date_from'] ?? '');
    $dateTo = (string)($_GET['date_to'] ?? '');

    if (
        !isValidReportDate($dateFrom) ||
        !isValidReportDate($dateTo) ||
        $dateFrom > $dateTo
    ) {
        $range = '30';
        $dateFrom = $today->modify('-29 days')->format('Y-m-d');
        $dateTo = $today->format('Y-m-d');
    }
} else {
    $daysBack = match ($range) {
        '7' => 6,
        '90' => 89,
        default => 29,
    };

    $dateFrom = $today->modify("-{$daysBack} days")->format('Y-m-d');
    $dateTo = $today->format('Y-m-d');
}

$searchTerm = trim((string)($_GET['q'] ?? ''));
$searchTerm = substr($searchTerm, 0, 100);

$statusFilter = (string)($_GET['status'] ?? '');
$animalFilter = (string)($_GET['animal_type'] ?? '');

if (!in_array($statusFilter, $statuses, true)) {
    $statusFilter = '';
}

if (!in_array($animalFilter, $animalTypes, true)) {
    $animalFilter = '';
}

$where = ['DATE(c.created_at) BETWEEN ? AND ?'];
$params = [$dateFrom, $dateTo];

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

if ($statusFilter !== '') {
    $where[] = 'c.case_status = ?';
    $params[] = $statusFilter;
}

if ($animalFilter !== '') {
    $where[] = 'c.animal_type = ?';
    $params[] = $animalFilter;
}

$whereSql = ' WHERE ' . implode(' AND ', $where);

$countQuery = $pdo->prepare(
    'SELECT COUNT(*) FROM `RescueCase` c' . $whereSql
);
$countQuery->execute($params);
$totalReportCases = (int)$countQuery->fetchColumn();

$perPage = 10;
$totalPages = max(1, (int)ceil($totalReportCases / $perPage));
$page = max(1, (int)($_GET['page'] ?? 1));
$page = min($page, $totalPages);
$offset = ($page - 1) * $perPage;

$caseQuery = $pdo->prepare(
    'SELECT c.case_id, c.animal_type, c.urgency, c.case_status,
            c.approximate_area, c.created_at, c.outcome,
            g.group_name AS rescue_group,
            v.name AS volunteer_name,
            COALESCE(h.status_history, "No status history") AS status_history
     FROM `RescueCase` c
     LEFT JOIN `Assignment` a
       ON a.assignment_id = (
           SELECT MAX(a2.assignment_id)
           FROM `Assignment` a2
           WHERE a2.case_id = c.case_id
       )
     LEFT JOIN `RescueGroup` g ON g.group_id = a.group_id
     LEFT JOIN `Person` v ON v.person_id = a.volunteer_person_id
     LEFT JOIN (
         SELECT case_id,
                GROUP_CONCAT(
                    CONCAT(
                        COALESCE(old_status, "New"),
                        " to ",
                        new_status,
                        " (",
                        DATE_FORMAT(changed_at, "%b %e, %Y %l:%i %p"),
                        ")"
                    )
                    ORDER BY changed_at, update_id
                    SEPARATOR " | "
                ) AS status_history
         FROM `CaseUpdate`
         GROUP BY case_id
     ) h ON h.case_id = c.case_id'
     . $whereSql .
    ' ORDER BY c.created_at DESC
      LIMIT ' . (int)$perPage . '
      OFFSET ' . (int)$offset
);

$caseQuery->execute($params);
$cases = $caseQuery->fetchAll();

$summaryParams = [$dateFrom, $dateTo];

$statusSummaryQuery = $pdo->prepare(
    'SELECT case_status, COUNT(*) AS total
     FROM `RescueCase`
     WHERE DATE(created_at) BETWEEN ? AND ?
     GROUP BY case_status
     ORDER BY case_status'
);
$statusSummaryQuery->execute($summaryParams);
$statusSummary = $statusSummaryQuery->fetchAll();

$animalSummaryQuery = $pdo->prepare(
    'SELECT animal_type, COUNT(*) AS total
     FROM `RescueCase`
     WHERE DATE(created_at) BETWEEN ? AND ?
     GROUP BY animal_type
     ORDER BY animal_type'
);
$animalSummaryQuery->execute($summaryParams);
$animalSummary = $animalSummaryQuery->fetchAll();

$closedSummaryQuery = $pdo->prepare(
    "SELECT
        DATE_SUB(DATE(closed_at), INTERVAL WEEKDAY(closed_at) DAY) AS week_start,
        approximate_area,
        animal_type,
        outcome,
        COUNT(*) AS total
     FROM `RescueCase`
     WHERE case_status = 'Closed'
       AND DATE(closed_at) BETWEEN ? AND ?
     GROUP BY
        YEARWEEK(closed_at, 3),
        approximate_area,
        animal_type,
        outcome
     ORDER BY
        YEARWEEK(closed_at, 3),
        approximate_area,
        animal_type,
        outcome"
);
$closedSummaryQuery->execute($summaryParams);
$closedSummary = $closedSummaryQuery->fetchAll();

$martSummaryQuery = $pdo->prepare(
    'SELECT d.calendar_year, d.calendar_month, d.month_name,
            a.area_name, an.animal_type, o.outcome_name,
            SUM(f.case_count) AS total_cases,
            MAX(f.loaded_at) AS last_loaded_at
     FROM `mart_fact_closed_case` f
     JOIN `mart_dim_date` d ON d.date_key = f.date_key
     JOIN `mart_dim_area` a ON a.area_key = f.area_key
     JOIN `mart_dim_animal` an ON an.animal_key = f.animal_key
     JOIN `mart_dim_outcome` o ON o.outcome_key = f.outcome_key
     WHERE f.date_key BETWEEN ? AND ?
     GROUP BY d.calendar_year, d.calendar_month, d.month_name,
              a.area_name, an.animal_type, o.outcome_name
     ORDER BY d.calendar_year, d.calendar_month,
              a.area_name, an.animal_type, o.outcome_name'
);
$martSummaryQuery->execute($summaryParams);
$martSummary = $martSummaryQuery->fetchAll();

$martCheckQuery = $pdo->prepare(
    "SELECT
        (SELECT COUNT(*)
         FROM `RescueCase` c
         WHERE c.case_status = 'Closed'
           AND c.closed_at IS NOT NULL
           AND DATE(c.closed_at) BETWEEN ? AND ?) AS source_closed,
        (SELECT COUNT(*)
         FROM `mart_fact_closed_case` f
         WHERE f.date_key BETWEEN ? AND ?) AS mart_closed"
);
$martCheckQuery->execute([$dateFrom, $dateTo, $dateFrom, $dateTo]);
$martCheck = $martCheckQuery->fetch();

$urgentQuery = $pdo->prepare(
    "SELECT c.case_id, c.animal_type, c.urgency, c.case_status,
            c.approximate_area, c.created_at,
            TIMESTAMPDIFF(HOUR, c.created_at, NOW()) AS hours_unclaimed
     FROM `RescueCase` c
     WHERE DATE(c.created_at) BETWEEN ? AND ?
       AND c.case_status = 'Verified'
       AND c.urgency IN ('Urgent', 'High', 'Critical')
       AND c.created_at <= DATE_SUB(NOW(), INTERVAL 24 HOUR)
       AND NOT EXISTS (
           SELECT 1
           FROM `Assignment` a
           WHERE a.case_id = c.case_id
             AND a.assignment_status IN ('Claimed', 'Active')
       )
     ORDER BY c.created_at"
);
$urgentQuery->execute($summaryParams);
$urgentCases = $urgentQuery->fetchAll();

$unassignedQuery = $pdo->prepare(
    "SELECT c.case_id, c.animal_type, c.urgency, c.case_status,
            c.approximate_area, c.created_at
     FROM `RescueCase` c
     WHERE DATE(c.created_at) BETWEEN ? AND ?
       AND c.case_status = 'Verified'
       AND NOT EXISTS (
           SELECT 1
           FROM `Assignment` a
           WHERE a.case_id = c.case_id
             AND a.assignment_status = 'Active'
       )
     ORDER BY c.created_at"
);
$unassignedQuery->execute($summaryParams);
$unassignedCases = $unassignedQuery->fetchAll();
?>

<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reports &amp; Analytics | Pawthways</title>
    <link rel="stylesheet" href="../assets/css/style.css">
</head>
<body>
<?php
$statusOrder = [
    'Submitted',
    'Verified',
	'Claimed',
    'Rejected',
    'Assigned',
    'Picked Up',
    'Closed',
];

$statusTotals = array_fill_keys($statusOrder, 0);

foreach ($statusSummary as $row) {
    if (array_key_exists($row['case_status'], $statusTotals)) {
        $statusTotals[$row['case_status']] = (int)$row['total'];
    }
}

$rangeTotal = array_sum($statusTotals);
$maxStatusTotal = max(1, max($statusTotals));

$animalOrder = [
    'Dog',
    'Cat',
    'Bird',
    'Reptile',
    'Small mammal',
    'Other',
];

$animalTotals = array_fill_keys($animalOrder, 0);

foreach ($animalSummary as $row) {
    if (array_key_exists($row['animal_type'], $animalTotals)) {
        $animalTotals[$row['animal_type']] = (int)$row['total'];
    }
}

$maxAnimalTotal = max(1, max($animalTotals));
$reportName = $_SESSION['name'] ?? 'Staff member';
$reportRole = $_SESSION['role'] ?? '';
?>

<?php require __DIR__ . '/../includes/site_header.php'; ?>

<main class="page reports-page">
    <section class="welcome-row reports-heading">
        <div>
            <p class="eyebrow">Rescue activity</p>
            <h1>Reports &amp; Analytics</h1>
            <p class="welcome-copy">Monitor rescue activities and community impact.</p>
        </div>
    </section>

    <form class="report-filters" method="get" action="index.php">
        <div class="report-filter-field">
            <label for="range">Date Range</label>
            <select id="range" name="range">
                <option value="7" <?= $range === '7' ? 'selected' : '' ?>>Last 7 Days</option>
                <option value="30" <?= $range === '30' ? 'selected' : '' ?>>Last 30 Days</option>
                <option value="90" <?= $range === '90' ? 'selected' : '' ?>>Last 3 Months</option>
                <option value="custom" <?= $range === 'custom' ? 'selected' : '' ?>>Custom Date Range</option>
            </select>
        </div>

        <div class="report-filter-field">
            <label for="date_from">From</label>
            <input id="date_from" name="date_from" type="date"
                   value="<?= e($dateFrom) ?>">
        </div>

        <div class="report-filter-field">
            <label for="date_to">To</label>
            <input id="date_to" name="date_to" type="date"
                   value="<?= e($dateTo) ?>">
        </div>

        <div class="report-filter-field report-search-field">
            <label for="q">Search by Case ID or Area</label>
            <input id="q" name="q" type="search"
                   value="<?= e($searchTerm) ?>"
                   placeholder="Search cases">
        </div>

        <div class="report-filter-field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All Statuses</option>
                <?php foreach ($statuses as $option): ?>
                    <option value="<?= e($option) ?>"
                        <?= $statusFilter === $option ? 'selected' : '' ?>>
                        <?= e($option) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="report-filter-field">
            <label for="animal_type">Animal Type</label>
            <select id="animal_type" name="animal_type">
                <option value="">All Animal Types</option>
                <?php foreach ($animalTypes as $option): ?>
                    <option value="<?= e($option) ?>"
                        <?= $animalFilter === $option ? 'selected' : '' ?>>
                        <?= e($option) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div class="report-filter-actions">
            <button class="button" type="submit">Apply Filters</button>
            <a class="button button-secondary" href="index.php?range=30">Clear Filters</a>
        </div>
    </form>

    <section class="report-section">
        <div class="section-heading">
            <h2>Case Summary</h2>
            <p class="report-range"><?= e($dateFrom) ?> to <?= e($dateTo) ?></p>
        </div>

        <div class="report-stat-grid">
            <article class="report-stat-card">
                <p>Total Cases</p>
                <strong><?= (int)$rangeTotal ?></strong>
            </article>

            <?php foreach ($statusOrder as $statusName): ?>
                <article class="report-stat-card">
                    <p><?= e($statusName) ?></p>
                    <strong><?= (int)$statusTotals[$statusName] ?></strong>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <div class="report-breakdown-grid">
        <section class="report-section report-panel">
            <h2>Case Status Overview</h2>

            <div class="report-bars">
                <?php foreach ($statusOrder as $statusName): ?>
                    <?php
                    $statusCount = (int)$statusTotals[$statusName];
                    $statusPercent = (int)round(($statusCount / $maxStatusTotal) * 100);
                    ?>
                    <div class="report-bar-item">
                        <div class="report-bar-label">
                            <span><?= e($statusName) ?></span>
                            <strong><?= $statusCount ?></strong>
                        </div>
                        <div class="report-bar-track">
                            <span style="width: <?= $statusPercent ?>%"></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="report-section report-panel">
            <h2>Cases by Animal Type</h2>

            <div class="report-bars">
                <?php foreach ($animalOrder as $animalName): ?>
                    <?php
                    $animalCount = (int)$animalTotals[$animalName];
                    $animalPercent = (int)round(($animalCount / $maxAnimalTotal) * 100);
                    ?>
                    <div class="report-bar-item">
                        <div class="report-bar-label">
                            <span><?= e($animalName) ?></span>
                            <strong><?= $animalCount ?></strong>
                        </div>
                        <div class="report-bar-track">
                            <span style="width: <?= $animalPercent ?>%"></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>
    </div>
	
	<section class="report-section report-table-section">
		<h2>Closed Cases by Week, Area, Animal Type, and Outcome</h2>

		<?php if (!$closedSummary): ?>
			<p class="report-empty-inline">
				No cases were closed in this date range.
			</p>
		<?php else: ?>
			<div class="table-scroll">
				<table class="data-table report-table">
					<thead>
						<tr>
							<th scope="col">Week Starting</th>
							<th scope="col">Area</th>
							<th scope="col">Animal Type</th>
							<th scope="col">Outcome</th>
							<th scope="col">Cases</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($closedSummary as $row): ?>
							<?php $weekTimestamp = strtotime((string)$row['week_start']); ?>
							<tr>
								<td>
									<?= $weekTimestamp ? e(date('M j, Y', $weekTimestamp)) : 'â€”' ?>
								</td>
								<td><?= e($row['approximate_area']) ?></td>
								<td><?= e($row['animal_type']) ?></td>
								<td><?= e($row['outcome']) ?></td>
								<td><?= (int)$row['total'] ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>
	
	<section class="report-section report-table-section">
		<h2>Monthly Data Mart Summary</h2>
		<p class="exception-intro">
			Monthly closed-case totals loaded from the reporting data mart.
		</p>

		<?php if (!$martSummary): ?>
			<p class="report-empty-inline">
				The data mart has no closed-case records for this date range.
				Run <code>database/load_reporting_mart.sql</code> after cases are closed.
			</p>
		<?php else: ?>
			<div class="table-scroll">
				<table class="data-table report-table">
					<thead>
						<tr>
							<th scope="col">Month</th>
							<th scope="col">Area</th>
							<th scope="col">Animal Type</th>
							<th scope="col">Outcome</th>
							<th scope="col">Closed Cases</th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ($martSummary as $row): ?>
							<tr>
								<td><?= e($row['month_name']) ?> <?= (int)$row['calendar_year'] ?></td>
								<td><?= e($row['area_name']) ?></td>
								<td><?= e($row['animal_type']) ?></td>
								<td><?= e($row['outcome_name']) ?></td>
								<td><?= (int)$row['total_cases'] ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
	</section>

    <section class="report-section report-table-section">
        <h2>Data Mart Reconciliation</h2>
        <p class="exception-intro">
            Closed cases in the source database compared with mart facts for the selected closing-date range.
        </p>
        <div class="staff-summary">
            <article class="staff-summary-card">
                <p>Source Closed Cases</p>
                <strong><?= (int)$martCheck['source_closed'] ?></strong>
            </article>
            <article class="staff-summary-card">
                <p>Data Mart Facts</p>
                <strong><?= (int)$martCheck['mart_closed'] ?></strong>
            </article>
            <article class="staff-summary-card">
                <p>Reconciliation</p>
                <strong><?= (int)$martCheck['source_closed'] === (int)$martCheck['mart_closed'] ? 'Matched' : 'Review' ?></strong>
            </article>
        </div>
        <?php if ((int)$martCheck['source_closed'] !== (int)$martCheck['mart_closed']): ?>
            <p class="directory-message directory-error">
                Source and mart counts differ. Run the mart refresh script, then reload this report.
            </p>
        <?php endif; ?>
    </section>

    <section class="report-section report-table-section">
        <div class="section-heading">
            <h2>Detailed Case Report</h2>
            <p class="report-result-count">
                <?= (int)$totalReportCases ?> matching cases
            </p>
        </div>

        <?php if (!$cases): ?>
            <div class="report-empty-state">
                <h3>No cases match these filters</h3>
                <p>Adjust the search or date range and try again.</p>
            </div>
        <?php else: ?>
            <div class="table-scroll">
                <table class="data-table report-table">
                    <thead>
                        <tr>
                            <th scope="col">Case ID</th>
                            <th scope="col">Animal Type</th>
                            <th scope="col">Urgency</th>
                            <th scope="col">Status</th>
                            <th scope="col">Area</th>
                            <th scope="col">Date Reported</th>
                            <th scope="col">Closure Outcome</th>
                            <th scope="col">Rescue Group</th>
                            <th scope="col">Volunteer</th>
                            <th scope="col">Status History</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($cases as $case): ?>
                            <?php
                            $caseDate = strtotime((string)$case['created_at']);
                            $historyText = (string)($case['status_history'] ?? 'No status history');
                            $historyPreview = strlen($historyText) > 84
                                ? substr($historyText, 0, 81) . '...'
                                : $historyText;                            $urgencyClass = strtolower(str_replace(' ', '-', (string)$case['urgency']));
                            $statusClass = strtolower(str_replace(' ', '-', (string)$case['case_status']));
                            ?>
                            <tr>
                                <td>
                                    <a class="case-link"
                                       href="../cases/view.php?id=<?= (int)$case['case_id'] ?>">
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
                                    <span class="badge status-<?= e($statusClass) ?>">
                                        <?= e($case['case_status']) ?>
                                    </span>
                                </td>
                                <td><?= e($case['approximate_area']) ?></td>
                                <td><?= $caseDate ? e(date('M j, Y', $caseDate)) : '-' ?></td>
                                <td><?= e($case['outcome'] ?? '-') ?></td>
                                <td><?= e($case['rescue_group'] ?? '-') ?></td>
                                <td><?= e($case['volunteer_name'] ?? '-') ?></td>
                                <td class="report-history-cell" title="<?= e($historyText) ?>"><?= e($historyPreview) ?></td>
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

            <nav class="pagination" aria-label="Report pages">
                <?php if ($page > 1): ?>
                    <a href="index.php?<?= e(http_build_query(array_merge($_GET, ['page' => $page - 1]))) ?>">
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
                        <a href="index.php?<?= e(http_build_query(array_merge($_GET, ['page' => $pageNumber]))) ?>">
                            Page <?= $pageNumber ?>
                        </a>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if ($page < $totalPages): ?>
                    <a href="index.php?<?= e(http_build_query(array_merge($_GET, ['page' => $page + 1]))) ?>">
                        Next
                    </a>
                <?php else: ?>
                    <span class="pagination-disabled">Next</span>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    </section>

    <div class="report-exceptions-grid">
        <section class="report-section report-table-section">
            <h2>Urgent Open Cases</h2>
           <p class="exception-intro">
    Urgent verified cases that have remained unclaimed for more than 24 hours.
</p>

            <?php if (!$urgentCases): ?>
                <p class="report-empty-inline">No urgent open cases in this date range.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table report-table">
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
                            <?php foreach ($urgentCases as $case): ?>
                                <tr>
                                    <td>
                                        <a class="case-link"
                                           href="../cases/view.php?id=<?= (int)$case['case_id'] ?>">
                                            R-<?= (int)$case['case_id'] ?>
                                        </a>
                                    </td>
                                    <td><?= e($case['animal_type']) ?></td>
                                    <td><span class="badge urgency-<?= e(strtolower((string)$case['urgency'])) ?>"><?= e($case['urgency']) ?></span></td>
                                    <td><?= e($case['case_status']) ?></td>
                                    <td><?= e($case['approximate_area']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="report-section report-table-section">
            <h2>Verified Cases Without Active Assignments</h2>
            <p class="exception-intro">Verified cases that have no active assignment.</p>

            <?php if (!$unassignedCases): ?>
                <p class="report-empty-inline">No verified unassigned cases in this date range.</p>
            <?php else: ?>
                <div class="table-scroll">
                    <table class="data-table report-table">
                        <thead>
                            <tr>
                                <th scope="col">Case ID</th>
                                <th scope="col">Animal Type</th>
                                <th scope="col">Urgency</th>
                                <th scope="col">Area</th>
                                <th scope="col">Date Reported</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($unassignedCases as $case): ?>
                                <?php $caseDate = strtotime((string)$case['created_at']); ?>
                                <tr>
                                    <td>
                                        <a class="case-link"
                                           href="../cases/view.php?id=<?= (int)$case['case_id'] ?>">
                                            R-<?= (int)$case['case_id'] ?>
                                        </a>
                                    </td>
                                    <td><?= e($case['animal_type']) ?></td>
                                    <td><span class="badge urgency-<?= e(strtolower((string)$case['urgency'])) ?>"><?= e($case['urgency']) ?></span></td>
                                    <td><?= e($case['approximate_area']) ?></td>
                                    <td><?= $caseDate ? e(date('M j, Y', $caseDate)) : '-' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</main>

<footer class="site-footer">
    <p>Pawthways <span aria-hidden="true">&bull;</span> Rescue <span aria-hidden="true">&bull;</span> Care <span aria-hidden="true">&bull;</span> Together</p>
</footer>
</body>
</html>

