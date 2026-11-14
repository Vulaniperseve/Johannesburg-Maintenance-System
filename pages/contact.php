<?php
require __DIR__ . '/../php/db.php';

$base = '../';
$active = 'contact';
$pageTitle = 'Contact';

$departments = fetch_all($conn, "
    SELECT d.DepartmentName, d.ContactNumber, l.LocationName, l.Address, l.Suburb
    FROM department d JOIN location l ON l.LocationID = d.LocationID
    ORDER BY d.DepartmentName");

require __DIR__ . '/../includes/header.php';
?>

<div class="container py-5" style="max-width: 900px;">
    <h1 class="mb-3">Contact a department</h1>
    <p class="text-muted">For a new problem, please use <a href="report.php">Report Issue</a> so it gets a reference number. For an existing request, have your reference number ready.</p>

    <div class="table-responsive bg-white shadow-sm rounded-4 p-2 mt-4">
        <table class="table align-middle mb-0">
            <thead><tr><th>Department</th><th>Phone</th><th>Office</th></tr></thead>
            <tbody>
            <?php foreach ($departments as $d): ?>
                <tr>
                    <td class="fw-semibold"><?= h($d['DepartmentName']) ?></td>
                    <td><?= h($d['ContactNumber']) ?></td>
                    <td><?= h($d['LocationName']) ?><br><span class="small text-muted"><?= h($d['Address'] . ', ' . $d['Suburb']) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="alert alert-danger mt-4 mb-0">
        <strong>Emergencies</strong> (burst mains, live electrical wires, flooding): call the department directly and also report it here with priority <em>Emergency</em>.
    </div>

    <p class="small text-muted mt-4">Contact details come from the project's sample data.</p>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
