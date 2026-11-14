<?php
// Shared page header. Set $base ('' or '../') and $pageTitle / $active before including.
$base = $base ?? '';
$active = $active ?? '';
$links = [
    'home'    => [$base . 'index.php', 'Home'],
    'report'  => [$base . 'pages/report.php', 'Report Issue'],
    'track'   => [$base . 'pages/track.php', 'Track Request'],
    'about'   => [$base . 'pages/about.php', 'About'],
    'contact' => [$base . 'pages/contact.php', 'Contact'],
    'admin'   => [$base . 'pages/admin.php', is_admin() ? 'Admin' : 'Staff Login'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= h($pageTitle ?? 'JIMS') ?> | Johannesburg Infrastructure Maintenance System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= $base ?>assets/css/style.css">
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= $base ?>index.php">JIMS</a>
        <button class="navbar-toggler" data-bs-toggle="collapse" data-bs-target="#menu" aria-label="Menu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="menu">
            <ul class="navbar-nav ms-auto">
                <?php foreach ($links as $key => [$url, $label]): ?>
                    <li class="nav-item">
                        <a class="nav-link<?= $key === $active ? ' active' : '' ?>" href="<?= $url ?>"><?= h($label) ?></a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</nav>
