<?php
require __DIR__ . '/../php/db.php';
require_admin();

$base = '../';
$active = 'admin';
$id = (int) ($_GET['id'] ?? 0);
$message = '';
$error = '';

$request = fetch_one($conn, "
    SELECT r.*, d.DepartmentName, a.AssetType, a.ConditionStatus, l.LocationName, l.Address, l.Suburb,
           c.FirstName, c.LastName, c.PhoneNumber, c.Email
    FROM maintenance_request r
    JOIN department d ON d.DepartmentID = r.DepartmentID
    JOIN asset a      ON a.AssetID = r.AssetID
    JOIN location l   ON l.LocationID = a.LocationID
    JOIN citizen c    ON c.CitizenID = r.CitizenID
    WHERE r.RequestID = ?", 'i', [$id]);

if (!$request) {
    http_response_code(404);
    exit('Request not found. <a href="admin.php">Back</a>');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'assign') {
            $techId = (int) $_POST['technician_id'];
            // Only technicians from the request's department can be assigned
            $ok = fetch_one($conn, "SELECT 1 FROM technician WHERE TechnicianID = ? AND DepartmentID = ?", 'ii', [$techId, $request['DepartmentID']]);
            if (!$ok) throw new RuntimeException('Choose a technician from the ' . $request['DepartmentName'] . ' department.');
            // Stored procedure: inserts the assignment and sets the request to 'Assigned'
            execute($conn, "CALL assign_technician_to_request(?, ?)", 'ii', [$id, $techId]);
            $message = 'Technician assigned.';

        } elseif ($action === 'status') {
            $status = $_POST['status'] ?? '';
            if (!in_array($status, STATUSES, true)) throw new RuntimeException('Unknown status.');
            execute($conn, "UPDATE maintenance_request SET Status = ? WHERE RequestID = ?", 'si', [$status, $id]);
            $message = 'Status updated.';

        } elseif ($action === 'repair') {
            $techId = (int) $_POST['technician_id'];
            $notes = trim($_POST['notes'] ?? '');
            $cost = $_POST['cost'] === '' ? null : (float) $_POST['cost'];
            $completion = ($_POST['completion'] ?? '') === 'Completed' ? 'Completed' : 'Pending Follow-up';
            if ($notes === '') throw new RuntimeException('Write what was done.');
            if ($cost !== null && $cost < 0) throw new RuntimeException('Cost cannot be negative.');
            $assigned = fetch_one($conn, "SELECT AssignmentID FROM technician_assignment WHERE RequestID = ? AND TechnicianID = ?", 'ii', [$id, $techId]);
            if (!$assigned) throw new RuntimeException('Only an assigned technician can log a repair.');

            $conn->begin_transaction();
            // The trigger update_request_after_repair marks the request Completed when CompletionStatus = 'Completed'
            execute($conn, "INSERT INTO maintenance_history (RequestID, TechnicianID, RepairNotes, RepairCost, CompletionStatus) VALUES (?, ?, ?, ?, ?)",
                'iisds', [$id, $techId, $notes, $cost, $completion]);
            if ($completion === 'Completed') {
                execute($conn, "UPDATE technician_assignment SET AssignmentStatus = 'Completed', CompletionDate = CURDATE() WHERE RequestID = ? AND TechnicianID = ?", 'ii', [$id, $techId]);
            } else {
                execute($conn, "UPDATE technician_assignment SET AssignmentStatus = 'In Progress' WHERE RequestID = ? AND TechnicianID = ? AND AssignmentStatus = 'Assigned'", 'ii', [$id, $techId]);
                execute($conn, "UPDATE maintenance_request SET Status = 'In Progress' WHERE RequestID = ? AND Status IN ('Pending', 'Assigned')", 'i', [$id]);
            }
            $conn->commit();
            $message = 'Repair logged.';
        }
        header('Location: admin_request.php?id=' . $id . '&msg=' . urlencode($message));
        exit;
    } catch (mysqli_sql_exception $e) {
        // (caught first: mysqli_sql_exception is itself a RuntimeException)
        $conn->rollback(); // harmless when no transaction is open
        $error = $e->getCode() === 1062 ? 'That technician is already assigned to this request.' : 'Database error: ' . $e->getMessage();
    } catch (RuntimeException $e) {
        $error = $e->getMessage();
    }
}
$message = $_GET['msg'] ?? '';

$assignments = fetch_all($conn, "
    SELECT ta.*, t.FirstName, t.LastName, t.JobTitle
    FROM technician_assignment ta JOIN technician t ON t.TechnicianID = ta.TechnicianID
    WHERE ta.RequestID = ? ORDER BY ta.AssignmentID", 'i', [$id]);
$repairs = fetch_all($conn, "
    SELECT mh.*, t.FirstName, t.LastName
    FROM maintenance_history mh JOIN technician t ON t.TechnicianID = mh.TechnicianID
    WHERE mh.RequestID = ? ORDER BY mh.RepairDate, mh.RepairID", 'i', [$id]);
$available = fetch_all($conn, "
    SELECT t.TechnicianID, t.FirstName, t.LastName, t.JobTitle
    FROM technician t
    WHERE t.DepartmentID = ?
      AND t.TechnicianID NOT IN (SELECT TechnicianID FROM technician_assignment WHERE RequestID = ?)
    ORDER BY t.FirstName", 'ii', [$request['DepartmentID'], $id]);

$pageTitle = 'Request #' . $id;
require __DIR__ . '/../includes/header.php';
?>

<div class="container py-5" style="max-width: 1000px;">
    <a href="admin.php" class="small">&larr; All requests</a>
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-2 mb-3">
        <h1 class="mb-0">#<?= $id ?> – <?= h($request['IssueType']) ?></h1>
        <div class="fs-5"><?= status_badge($request['Status']) ?></div>
    </div>

    <?php if ($message): ?><div class="alert alert-success"><?= h($message) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger"><?= h($error) ?></div><?php endif; ?>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="bg-white p-4 shadow-sm rounded-4">
                <dl class="row mb-0">
                    <dt class="col-sm-4">Reported</dt><dd class="col-sm-8"><?= h($request['RequestDate']) ?> · <?= h($request['PriorityLevel']) ?> priority</dd>
                    <dt class="col-sm-4">Asset</dt><dd class="col-sm-8"><?= h($request['AssetType']) ?> (condition: <?= h($request['ConditionStatus']) ?>)</dd>
                    <dt class="col-sm-4">Location</dt><dd class="col-sm-8"><?= h($request['LocationName'] . ', ' . $request['Address'] . ', ' . $request['Suburb']) ?></dd>
                    <dt class="col-sm-4">Department</dt><dd class="col-sm-8"><?= h($request['DepartmentName']) ?></dd>
                    <dt class="col-sm-4">Reported by</dt><dd class="col-sm-8"><?= h($request['FirstName'] . ' ' . $request['LastName']) ?> · <?= h($request['PhoneNumber']) ?><?= $request['Email'] ? ' · ' . h($request['Email']) : '' ?></dd>
                    <dt class="col-sm-4">Description</dt><dd class="col-sm-8"><?= h($request['Description']) ?></dd>
                </dl>
            </div>

            <h5 class="mt-4">Assigned technicians</h5>
            <table class="table table-sm bg-white">
                <thead><tr><th>Technician</th><th>Assigned</th><th>Status</th><th>Completed</th></tr></thead>
                <tbody>
                <?php if (!$assignments): ?><tr><td colspan="4" class="text-muted">Nobody assigned yet.</td></tr><?php endif; ?>
                <?php foreach ($assignments as $a): ?>
                    <tr><td><?= h($a['FirstName'] . ' ' . $a['LastName']) ?><br><span class="small text-muted"><?= h($a['JobTitle']) ?></span></td>
                        <td><?= h($a['AssignmentDate']) ?></td><td><?= h($a['AssignmentStatus']) ?></td><td><?= h($a['CompletionDate'] ?? '–') ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>

            <h5 class="mt-4">Repair history</h5>
            <table class="table table-sm bg-white">
                <thead><tr><th>Date</th><th>Technician</th><th>Notes</th><th class="text-end">Cost (R)</th><th>Result</th></tr></thead>
                <tbody>
                <?php if (!$repairs): ?><tr><td colspan="5" class="text-muted">No repairs logged.</td></tr><?php endif; ?>
                <?php foreach ($repairs as $r): ?>
                    <tr><td><?= h(substr($r['RepairDate'], 0, 10)) ?></td><td><?= h($r['FirstName']) ?></td><td><?= h($r['RepairNotes']) ?></td>
                        <td class="text-end"><?= $r['RepairCost'] !== null ? number_format((float) $r['RepairCost'], 2) : '–' ?></td><td><?= h($r['CompletionStatus']) ?></td></tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <div class="col-lg-5">
            <div class="bg-white p-4 shadow-sm rounded-4 mb-3">
                <h6>Assign a technician</h6>
                <?php if (!$available): ?>
                    <p class="small text-muted mb-0">All <?= h($request['DepartmentName']) ?> technicians are already assigned.</p>
                <?php else: ?>
                    <form method="post" class="d-flex gap-2">
                        <?= csrf_field() ?><input type="hidden" name="action" value="assign">
                        <select class="form-select form-select-sm" name="technician_id">
                            <?php foreach ($available as $t): ?>
                                <option value="<?= (int) $t['TechnicianID'] ?>"><?= h($t['FirstName'] . ' ' . $t['LastName'] . ' – ' . $t['JobTitle']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button class="btn btn-primary btn-sm">Assign</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="bg-white p-4 shadow-sm rounded-4 mb-3">
                <h6>Change status</h6>
                <form method="post" class="d-flex gap-2">
                    <?= csrf_field() ?><input type="hidden" name="action" value="status">
                    <select class="form-select form-select-sm" name="status">
                        <?php foreach (STATUSES as $s): ?><option <?= $s === $request['Status'] ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?>
                    </select>
                    <button class="btn btn-primary btn-sm">Save</button>
                </form>
            </div>

            <div class="bg-white p-4 shadow-sm rounded-4">
                <h6>Log repair work</h6>
                <?php if (!$assignments): ?>
                    <p class="small text-muted mb-0">Assign a technician first.</p>
                <?php else: ?>
                    <form method="post">
                        <?= csrf_field() ?><input type="hidden" name="action" value="repair">
                        <select class="form-select form-select-sm mb-2" name="technician_id">
                            <?php foreach ($assignments as $a): ?><option value="<?= (int) $a['TechnicianID'] ?>"><?= h($a['FirstName'] . ' ' . $a['LastName']) ?></option><?php endforeach; ?>
                        </select>
                        <textarea class="form-control form-control-sm mb-2" name="notes" rows="3" placeholder="What was done?" required></textarea>
                        <div class="d-flex gap-2 mb-2">
                            <input class="form-control form-control-sm" name="cost" type="number" step="0.01" min="0" placeholder="Cost (R)">
                            <select class="form-select form-select-sm" name="completion">
                                <option>Pending Follow-up</option>
                                <option>Completed</option>
                            </select>
                        </div>
                        <button class="btn btn-success btn-sm">Save repair</button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
