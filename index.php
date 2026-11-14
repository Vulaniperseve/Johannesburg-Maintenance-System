<?php
require __DIR__ . '/php/db.php';

$base = '';
$active = 'home';
$pageTitle = 'Home';

// Live numbers from the database for the home page
$stats = fetch_one($conn, "
    SELECT COUNT(*) AS total,
           SUM(Status = 'Completed') AS completed,
           SUM(Status IN ('Pending', 'Assigned', 'In Progress', 'Needs Follow-up')) AS open_requests,
           (SELECT COUNT(*) FROM technician) AS technicians
    FROM maintenance_request");

require __DIR__ . '/includes/header.php';
?>

<section class="hero">
    <div class="overlay"></div>
    <div class="container hero-content">
        <h1>Johannesburg Smart Infrastructure Management System</h1>
        <p>Connecting citizens, departments and technicians through technology to build a smarter Johannesburg.</p>
        <a href="pages/report.php" class="btn btn-warning btn-lg me-3">Report Issue</a>
        <a href="pages/track.php" class="btn btn-outline-light btn-lg">Track Request</a>
    </div>
</section>

<section class="container py-5">
    <div class="row g-4 text-center">
        <?php foreach ([
            ['Requests logged', $stats['total']],
            ['Open requests', $stats['open_requests']],
            ['Completed', $stats['completed']],
            ['Technicians', $stats['technicians']],
        ] as [$label, $value]): ?>
            <div class="col-6 col-md-3">
                <div class="stat-card p-4 bg-white shadow-sm rounded-4">
                    <div class="display-6 fw-bold text-primary"><?= (int) $value ?></div>
                    <div class="text-muted"><?= h($label) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <h2 class="text-center mt-5 mb-4">How it works</h2>
    <div class="row g-4">
        <?php foreach ([
            ['1. Report', 'Choose the damaged asset (road, streetlight, water pipe…) and describe the problem. You get a reference number.'],
            ['2. Assign', 'The right department is chosen automatically and staff assign a technician from that department.'],
            ['3. Repair', 'Technicians log the repair, notes and cost. Completing a repair closes the request automatically.'],
            ['4. Track', 'Use your reference number and phone number to see the status and repair history at any time.'],
        ] as [$title, $text]): ?>
            <div class="col-md-6 col-lg-3">
                <div class="card h-100 shadow-sm p-3">
                    <h5 class="fw-bold text-primary"><?= h($title) ?></h5>
                    <p class="mb-0"><?= h($text) ?></p>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</section>

<?php require __DIR__ . '/includes/footer.php'; ?>
