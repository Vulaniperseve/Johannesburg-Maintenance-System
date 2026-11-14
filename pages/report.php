<?php
require __DIR__ . '/../php/db.php';

$base = '../';
$active = 'report';
$pageTitle = 'Report Issue';

$assets = fetch_all($conn, "
    SELECT a.AssetID, a.AssetType, a.ConditionStatus, l.LocationName, l.Address, l.Suburb
    FROM asset a JOIN location l ON l.LocationID = a.LocationID
    ORDER BY l.Suburb, l.LocationName, a.AssetType");

$errors = [];
$old = $_POST;
$created = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();

    $firstName = trim($_POST['first_name'] ?? '');
    $lastName  = trim($_POST['last_name'] ?? '');
    $phone     = preg_replace('/\s+/', '', $_POST['phone'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $assetId   = (int) ($_POST['asset_id'] ?? 0);
    $issueType = $_POST['issue_type'] ?? '';
    $priority  = $_POST['priority'] ?? '';
    $description = trim($_POST['description'] ?? '');

    // ---- validation (the same rules are shown in the form)
    if (!preg_match("/^[A-Za-z' -]{2,50}$/", $firstName)) $errors[] = 'First name: letters only (2–50).';
    if (!preg_match("/^[A-Za-z' -]{2,50}$/", $lastName))  $errors[] = 'Last name: letters only (2–50).';
    if (!preg_match('/^0\d{9}$/', $phone))                 $errors[] = 'Phone number: 10 digits starting with 0.';
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) $errors[] = 'Email address is not valid.';
    if (!in_array($priority, PRIORITIES, true))             $errors[] = 'Choose a priority.';
    if (mb_strlen($description) < 10)                       $errors[] = 'Please describe the problem (at least 10 characters).';

    $asset = fetch_one($conn, "SELECT AssetID, AssetType, LocationID FROM asset WHERE AssetID = ?", 'i', [$assetId]);
    if (!$asset) {
        $errors[] = 'Choose the asset that needs repair.';
    } else {
        $rule = ASSET_RULES[$asset['AssetType']] ?? null;
        if (!$rule || !in_array($issueType, $rule['issues'], true)) {
            $errors[] = 'Choose an issue type that matches the selected asset.';
        }
    }

    // ---- save: citizen + request in one transaction
    if (!$errors) {
        $conn->begin_transaction();
        try {
            $citizen = fetch_one($conn, "SELECT CitizenID FROM citizen WHERE PhoneNumber = ? FOR UPDATE", 's', [$phone]);
            if ($citizen) {
                // A returning citizen is recognised by their phone number
                $citizenId = (int) $citizen['CitizenID'];
            } else {
                if ($email !== '' && fetch_one($conn, "SELECT CitizenID FROM citizen WHERE Email = ?", 's', [$email])) {
                    throw new RuntimeException('This email is already registered with a different phone number.');
                }
                execute($conn,
                    "INSERT INTO citizen (FirstName, LastName, PhoneNumber, Email, LocationID) VALUES (?, ?, ?, ?, ?)",
                    'ssssi', [$firstName, $lastName, $phone, $email !== '' ? $email : null, $asset['LocationID']]);
                $citizenId = $conn->insert_id;
            }

            // The department is chosen from the asset type
            $departmentId = ASSET_RULES[$asset['AssetType']]['department'];
            execute($conn,
                "INSERT INTO maintenance_request (CitizenID, AssetID, DepartmentID, RequestDate, IssueType, Description, PriorityLevel, Status)
                 VALUES (?, ?, ?, CURDATE(), ?, ?, ?, 'Pending')",
                'iiisss', [$citizenId, $assetId, $departmentId, $issueType, $description, $priority]);
            $created = $conn->insert_id;
            $conn->commit();
            $old = [];
        } catch (mysqli_sql_exception $e) {
            // (caught first: mysqli_sql_exception is itself a RuntimeException)
            $conn->rollback();
            // 1062 = duplicate key: same person, same asset, same issue, same day
            $errors[] = $e->getCode() === 1062
                ? 'You have already reported this issue for this asset today. Use Track Request to follow it.'
                : 'Could not save the request. Please try again.';
        } catch (RuntimeException $e) {
            $conn->rollback();
            $errors[] = $e->getMessage();
        }
    }
}

require __DIR__ . '/../includes/header.php';
?>

<div class="container py-5" style="max-width: 820px;">
    <h1 class="mb-2">Report an infrastructure issue</h1>
    <p class="text-muted mb-4">Potholes, streetlights, water leaks, blocked drains and more. The request goes straight to the right department.</p>

    <?php if ($created): ?>
        <div class="alert alert-success">
            <h5 class="alert-heading">Request submitted</h5>
            Your reference number is <strong>#<?= (int) $created ?></strong>.
            Use it with your phone number on the <a href="track.php?id=<?= (int) $created ?>">Track Request</a> page.
        </div>
    <?php endif; ?>

    <?php if ($errors): ?>
        <div class="alert alert-danger"><ul class="mb-0"><?php foreach ($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?></ul></div>
    <?php endif; ?>

    <form method="post" class="form-card bg-white p-4 shadow-sm rounded-4" novalidate>
        <?= csrf_field() ?>
        <h5 class="mb-3">Your details</h5>
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="first_name">First name</label>
                <input class="form-control" id="first_name" name="first_name" required value="<?= h($old['first_name'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="last_name">Last name</label>
                <input class="form-control" id="last_name" name="last_name" required value="<?= h($old['last_name'] ?? '') ?>">
            </div>
            <div class="col-md-6">
                <label class="form-label" for="phone">Phone number</label>
                <input class="form-control" id="phone" name="phone" inputmode="numeric" placeholder="0712345678" required value="<?= h($old['phone'] ?? '') ?>">
                <div class="form-text">Needed to track your request.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="email">Email (optional)</label>
                <input class="form-control" id="email" name="email" type="email" value="<?= h($old['email'] ?? '') ?>">
            </div>
        </div>

        <h5 class="mt-4 mb-3">The problem</h5>
        <div class="row g-3">
            <div class="col-12">
                <label class="form-label" for="asset_id">Asset and location</label>
                <select class="form-select" id="asset_id" name="asset_id" required>
                    <option value="">Choose…</option>
                    <?php foreach ($assets as $a): ?>
                        <option value="<?= (int) $a['AssetID'] ?>"
                                data-type="<?= h($a['AssetType']) ?>"
                                <?= (int) ($old['asset_id'] ?? 0) === (int) $a['AssetID'] ? 'selected' : '' ?>>
                            <?= h($a['AssetType'] . ' – ' . $a['LocationName'] . ', ' . $a['Address'] . ' (' . $a['Suburb'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="issue_type">Issue type</label>
                <select class="form-select" id="issue_type" name="issue_type" required data-selected="<?= h($old['issue_type'] ?? '') ?>">
                    <option value="">Choose the asset first</option>
                </select>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="priority">Priority</label>
                <select class="form-select" id="priority" name="priority" required>
                    <?php foreach (PRIORITIES as $p): ?>
                        <option <?= ($old['priority'] ?? 'Medium') === $p ? 'selected' : '' ?>><?= h($p) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <label class="form-label" for="description">Description</label>
                <textarea class="form-control" id="description" name="description" rows="4" required
                          placeholder="What is wrong, and exactly where?"><?= h($old['description'] ?? '') ?></textarea>
            </div>
        </div>

        <button class="btn btn-warning btn-lg mt-4" type="submit">Submit request</button>
    </form>
</div>

<script>
    // Issue types allowed for each asset type (the server checks the same rules)
    window.ISSUES_BY_ASSET = <?= json_encode(array_map(fn($r) => $r['issues'], ASSET_RULES)) ?>;
</script>

<?php require __DIR__ . '/../includes/footer.php'; ?>
