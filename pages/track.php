<?php
require __DIR__ . '/../php/db.php';

$base = '../';
$active = 'track';
$pageTitle = 'Track Request';

$requestId = (int) ($_GET['id'] ?? 0);
$phone = preg_replace('/\s+/', '', $_GET['phone'] ?? '');
$searched = $requestId > 0 && $phone !== '';
$request = null;
$assignments = $repairs = [];

if ($searched) {
    // The phone number must match, so people can only see their own requests
    $request = fetch_one($conn, "
        SELECT r.RequestID, r.RequestDate, r.IssueType, r.Description, r.PriorityLevel, r.Status,
               d.DepartmentName, d.ContactNumber, a.AssetType, l.LocationName, l.Address, l.Suburb
        FROM maintenance_request r
        JOIN citizen c    ON c.CitizenID = r.CitizenID
        JOIN department d ON d.DepartmentID = r.DepartmentID
        JOIN asset a      ON a.AssetID = r.AssetID
        JOIN location l   ON l.LocationID = a.LocationID
        WHERE r.RequestID = ? AND c.PhoneNumber = ?", 'is', [$requestId, $phone]);

    if ($request) {
        $assignments = fetch_all($conn, "
            SELECT t.FirstName, t.JobTitle, ta.AssignmentDate, ta.AssignmentStatus, ta.CompletionDate
            FROM technician_assignment ta JOIN technician t ON t.TechnicianID = ta.TechnicianID
            WHERE ta.RequestID = ? ORDER BY ta.AssignmentDate, ta.AssignmentID", 'i', [$requestId]);
        $repairs = fetch_all($conn, "
            SELECT mh.RepairDate, mh.RepairNotes, mh.CompletionStatus, t.FirstName, t.JobTitle
            FROM maintenance_history mh JOIN technician t ON t.TechnicianID = mh.TechnicianID
            WHERE mh.RequestID = ? ORDER BY mh.RepairDate, mh.RepairID", 'i', [$requestId]);
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="container py-5" style="max-width: 900px;">
    <h1 class="mb-2">Track your request</h1>
    <p class="text-muted mb-4">Enter the reference number you received and the phone number you reported with.</p>

    <form method="get" class="form-card bg-white p-4 shadow-sm rounded-4 row g-3 align-items-end">
        <div class="col-md-4">
            <label class="form-label" for="id">Reference number</label>
            <input class="form-control" id="id" name="id" type="number" min="1" required value="<?= $requestId ?: '' ?>">
        </div>
        <div class="col-md-5">
            <label class="form-label" for="phone">Phone number</label>
            <input class="form-control" id="phone" name="phone" inputmode="numeric" required value="<?= h($phone) ?>">
        </div>
        <div class="col-md-3">
            <button class="btn btn-primary w-100" type="submit">Track</button>
        </div>
    </form>

    <?php if ($searched && !$request): ?>
        <div class="alert alert-warning mt-4">No request found with that reference number and phone number.</div>
    <?php endif; ?>

    <?php if ($request): ?>
        <div class="bg-white p-4 shadow-sm rounded-4 mt-4">
            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
                <h4 class="mb-0">#<?= (int) $request['RequestID'] ?> – <?= h($request['IssueType']) ?></h4>
                <div class="fs-5"><?= status_badge($request['Status']) ?></div>
            </div>
            <dl class="row mt-3 mb-0">
                <dt class="col-sm-4">Reported on</dt><dd class="col-sm-8"><?= h($request['RequestDate']) ?></dd>
                <dt class="col-sm-4">Location</dt><dd class="col-sm-8"><?= h($request['AssetType'] . ' – ' . $request['LocationName'] . ', ' . $request['Address'] . ', ' . $request['Suburb']) ?></dd>
                <dt class="col-sm-4">Priority</dt><dd class="col-sm-8"><?= h($request['PriorityLevel']) ?></dd>
                <dt class="col-sm-4">Department</dt><dd class="col-sm-8"><?= h($request['DepartmentName']) ?> (<?= h($request['ContactNumber']) ?>)</dd>
                <dt class="col-sm-4">Description</dt><dd class="col-sm-8"><?= h($request['Description']) ?></dd>
            </dl>
        </div>

        <h5 class="mt-4">Technicians</h5>
        <?php if (!$assignments): ?>
            <p class="text-muted">No technician assigned yet.</p>
        <?php else: ?>
            <ul class="list-group mb-3">
                <?php foreach ($assignments as $a): ?>
                    <li class="list-group-item d-flex justify-content-between flex-wrap">
                        <span><?= h($a['FirstName']) ?> – <?= h($a['JobTitle']) ?></span>
                        <span class="text-muted">assigned <?= h($a['AssignmentDate']) ?> · <?= h($a['AssignmentStatus']) ?><?= $a['CompletionDate'] ? ' · done ' . h($a['CompletionDate']) : '' ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <h5 class="mt-4">Repair history</h5>
        <?php if (!$repairs): ?>
            <p class="text-muted">No repair work logged yet.</p>
        <?php else: ?>
            <ul class="list-group">
                <?php foreach ($repairs as $r): ?>
                    <li class="list-group-item">
                        <div class="d-flex justify-content-between flex-wrap">
                            <strong><?= h(substr($r['RepairDate'], 0, 10)) ?> · <?= h($r['FirstName']) ?></strong>
                            <span><?= h($r['CompletionStatus']) ?></span>
                        </div>
                        <div><?= h($r['RepairNotes']) ?></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
