<?php
require __DIR__ . '/../php/db.php';

$base = '../';
$active = 'admin';
$pageTitle = 'Staff Dashboard';
$loginError = '';

// ---- login / logout
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    if (isset($_POST['logout'])) {
        $_SESSION = [];
        session_destroy();
        header('Location: admin.php');
        exit;
    }
    if (isset($_POST['password'])) {
        if (password_verify($_POST['password'], ADMIN_PASSWORD_HASH)) {
            session_regenerate_id(true);
            $_SESSION['is_admin'] = true;
            header('Location: admin.php');
            exit;
        }
        $loginError = 'Wrong password.';
    }
}

if (!is_admin()) {
    $pageTitle = 'Staff Login';
    require __DIR__ . '/../includes/header.php'; ?>
    <div class="container py-5" style="max-width: 420px;">
        <h1 class="mb-4">Staff login</h1>
        <?php if ($loginError): ?><div class="alert alert-danger"><?= h($loginError) ?></div><?php endif; ?>
        <form method="post" class="form-card bg-white p-4 shadow-sm rounded-4">
            <?= csrf_field() ?>
            <label class="form-label" for="password">Password</label>
            <input class="form-control mb-3" id="password" name="password" type="password" required autofocus>
            <button class="btn btn-primary w-100" type="submit">Log in</button>
        </form>
    </div>
    <?php require __DIR__ . '/../includes/footer.php';
    exit;
}

// ---- filters
$statusFilter = in_array($_GET['status'] ?? '', STATUSES, true) ? $_GET['status'] : '';
$deptFilter = (int) ($_GET['department'] ?? 0);

$departments = fetch_all($conn, "SELECT DepartmentID, DepartmentName FROM department ORDER BY DepartmentName");

$where = [];
$types = '';
$params = [];
if ($statusFilter !== '') { $where[] = 'r.Status = ?'; $types .= 's'; $params[] = $statusFilter; }
if ($deptFilter > 0)      { $where[] = 'r.DepartmentID = ?'; $types .= 'i'; $params[] = $deptFilter; }

$requests = fetch_all($conn, "
    SELECT r.RequestID, r.RequestDate, r.IssueType, r.PriorityLevel, r.Status,
           d.DepartmentName, l.Suburb,
           GROUP_CONCAT(DISTINCT t.FirstName ORDER BY t.FirstName SEPARATOR ', ') AS Technicians
    FROM maintenance_request r
    JOIN department d ON d.DepartmentID = r.DepartmentID
    JOIN asset a      ON a.AssetID = r.AssetID
    JOIN location l   ON l.LocationID = a.LocationID
    LEFT JOIN technician_assignment ta ON ta.RequestID = r.RequestID
    LEFT JOIN technician t ON t.TechnicianID = ta.TechnicianID
    " . ($where ? 'WHERE ' . implode(' AND ', $where) : '') . "
    GROUP BY r.RequestID
    ORDER BY FIELD(r.PriorityLevel, 'Emergency', 'High', 'Medium', 'Low'), r.RequestDate DESC", $types, $params);

// ---- dashboard numbers (counted in SQL, not PHP)
$byStatus = fetch_all($conn, "SELECT Status, COUNT(*) AS n FROM maintenance_request GROUP BY Status");
$statusCounts = array_column($byStatus, 'n', 'Status');

$pending = fetch_one($conn, "CALL count_pending_requests()");
$conn->next_result(); // a CALL returns an extra result set

$deptReport = fetch_all($conn, "
    SELECT d.DepartmentName,
           COUNT(DISTINCT r.RequestID) AS requests,
           SUM(r.Status <> 'Completed' AND r.Status <> 'Cancelled') AS open_requests,
           COALESCE(SUM(mh.RepairCost), 0) AS repair_cost
    FROM department d
    LEFT JOIN maintenance_request r ON r.DepartmentID = d.DepartmentID
    LEFT JOIN (SELECT RequestID, SUM(RepairCost) AS RepairCost FROM maintenance_history GROUP BY RequestID) mh
           ON mh.RequestID = r.RequestID
    GROUP BY d.DepartmentID
    ORDER BY requests DESC");

$turnaround = fetch_one($conn, "
    SELECT ROUND(AVG(DATEDIFF(ta.CompletionDate, r.RequestDate)), 1) AS avg_days, COUNT(*) AS jobs
    FROM technician_assignment ta JOIN maintenance_request r ON r.RequestID = ta.RequestID
    WHERE ta.CompletionDate IS NOT NULL");

require __DIR__ . '/../includes/header.php';
?>

<div class="container py-5">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
        <h1 class="mb-0">Staff dashboard</h1>
        <form method="post"><?= csrf_field() ?><button class="btn btn-outline-secondary btn-sm" name="logout" value="1">Log out</button></form>
    </div>

    <div class="row g-3 mb-4">
        <?php foreach (STATUSES as $s): ?>
            <div class="col-6 col-md-4 col-lg-2">
                <a class="stat-card d-block p-3 bg-white shadow-sm rounded-4 text-decoration-none text-reset" href="?status=<?= urlencode($s) ?>">
                    <div class="fs-3 fw-bold"><?= (int) ($statusCounts[$s] ?? 0) ?></div>
                    <div class="small text-muted"><?= h($s) ?></div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="bg-white p-4 shadow-sm rounded-4 h-100">
                <h5>Workload and cost per department</h5>
                <table class="table table-sm mb-0">
                    <thead><tr><th>Department</th><th class="text-end">Requests</th><th class="text-end">Open</th><th class="text-end">Repair cost (R)</th></tr></thead>
                    <tbody>
                    <?php foreach ($deptReport as $d): ?>
                        <tr>
                            <td><?= h($d['DepartmentName']) ?></td>
                            <td class="text-end"><?= (int) $d['requests'] ?></td>
                            <td class="text-end"><?= (int) $d['open_requests'] ?></td>
                            <td class="text-end"><?= number_format((float) $d['repair_cost'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="bg-white p-4 shadow-sm rounded-4 h-100">
                <h5>Turnaround</h5>
                <p class="mb-1"><span class="fs-3 fw-bold"><?= $turnaround['avg_days'] !== null ? h($turnaround['avg_days']) : '–' ?></span> days</p>
                <p class="small text-muted">Average time from report to completed job (<?= (int) $turnaround['jobs'] ?> completed assignments).</p>
                <p class="mb-0 small">Pending requests (stored procedure <code>count_pending_requests</code>): <strong><?= (int) $pending['TotalPendingRequests'] ?></strong></p>
            </div>
        </div>
    </div>

    <form method="get" class="row g-2 align-items-end mb-3">
        <div class="col-auto">
            <label class="form-label small" for="status">Status</label>
            <select class="form-select form-select-sm" id="status" name="status">
                <option value="">All</option>
                <?php foreach (STATUSES as $s): ?><option <?= $s === $statusFilter ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto">
            <label class="form-label small" for="department">Department</label>
            <select class="form-select form-select-sm" id="department" name="department">
                <option value="0">All</option>
                <?php foreach ($departments as $d): ?>
                    <option value="<?= (int) $d['DepartmentID'] ?>" <?= (int) $d['DepartmentID'] === $deptFilter ? 'selected' : '' ?>><?= h($d['DepartmentName']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto"><button class="btn btn-primary btn-sm">Filter</button> <a class="btn btn-link btn-sm" href="admin.php">Clear</a></div>
    </form>

    <div class="table-responsive bg-white shadow-sm rounded-4 p-2">
        <table class="table table-hover align-middle mb-0">
            <thead><tr><th>#</th><th>Date</th><th>Issue</th><th>Suburb</th><th>Department</th><th>Priority</th><th>Status</th><th>Technicians</th></tr></thead>
            <tbody>
            <?php if (!$requests): ?><tr><td colspan="8" class="text-muted">No requests match this filter.</td></tr><?php endif; ?>
            <?php foreach ($requests as $r): ?>
                <tr>
                    <td><a href="admin_request.php?id=<?= (int) $r['RequestID'] ?>"><?= (int) $r['RequestID'] ?></a></td>
                    <td><?= h($r['RequestDate']) ?></td>
                    <td><a href="admin_request.php?id=<?= (int) $r['RequestID'] ?>"><?= h($r['IssueType']) ?></a></td>
                    <td><?= h($r['Suburb']) ?></td>
                    <td><?= h($r['DepartmentName']) ?></td>
                    <td><?= h($r['PriorityLevel']) ?></td>
                    <td><?= status_badge($r['Status']) ?></td>
                    <td><?= h($r['Technicians'] ?? '–') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
