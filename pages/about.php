<?php
require __DIR__ . '/../php/db.php';

$base = '../';
$active = 'about';
$pageTitle = 'About';

$departments = fetch_all($conn, "
    SELECT d.DepartmentName, COUNT(t.TechnicianID) AS technicians
    FROM department d LEFT JOIN technician t ON t.DepartmentID = d.DepartmentID
    GROUP BY d.DepartmentID ORDER BY d.DepartmentName");

require __DIR__ . '/../includes/header.php';
?>

<div class="container py-5" style="max-width: 900px;">
    <h1 class="mb-3">About JIMS</h1>
    <p class="lead">The Johannesburg Infrastructure Maintenance System replaces phone calls, paper forms and spreadsheets with one shared record of every maintenance request.</p>
    <p>Citizens report a problem with a specific asset – a road, streetlight, traffic light, water pipe, drain or electrical box. The system sends it to the department responsible for that kind of asset. Staff assign technicians from that department, log the work and its cost, and the citizen can follow progress with a reference number.</p>

    <h4 class="mt-5">Why a database-first design</h4>
    <ul>
        <li><strong>8 related tables</strong> (location, citizen, department, asset, technician, maintenance request, technician assignment, maintenance history) linked with foreign keys.</li>
        <li><strong>Rules enforced in the database</strong>: unique constraints stop duplicate reports, a trigger closes a request automatically when a repair is completed, and another trigger rejects a completion date earlier than the assignment date.</li>
        <li><strong>Stored procedures</strong> for assigning a technician and counting pending requests.</li>
        <li><strong>Reporting</strong>: workload, open requests and repair cost per department, and average turnaround time.</li>
    </ul>

    <h4 class="mt-5">Departments</h4>
    <div class="row g-3">
        <?php foreach ($departments as $d): ?>
            <div class="col-sm-6 col-lg-4">
                <div class="stat-card bg-white p-3 shadow-sm rounded-4 h-100">
                    <div class="fw-bold"><?= h($d['DepartmentName']) ?></div>
                    <div class="small text-muted"><?= (int) $d['technicians'] ?> technician<?= (int) $d['technicians'] === 1 ? '' : 's' ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <p class="small text-muted mt-5">This is a student portfolio project. All people and requests in the database are fictional, and it is not an official City of Johannesburg service.</p>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
