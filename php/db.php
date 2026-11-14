<?php
// Database connection and small helpers shared by every page.

$configFile = __DIR__ . '/../config.php';
if (!file_exists($configFile)) {
    http_response_code(500);
    exit('config.php is missing: copy config.example.php to config.php and set your MySQL details.');
}
require_once $configFile;

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Throw exceptions on SQL errors instead of failing silently
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME);
    $conn->set_charset('utf8');
} catch (mysqli_sql_exception $e) {
    http_response_code(500);
    exit('Could not connect to the database. Check config.php and that MySQL is running.');
}

/** Escape text for safe HTML output. */
function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** CSRF token for forms that change data. */
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function csrf_check(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid form token. Please go back and try again.');
    }
}

/** Run a prepared statement and return all rows as associative arrays. */
function fetch_all(mysqli $conn, string $sql, string $types = '', array $params = []): array
{
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}

function fetch_one(mysqli $conn, string $sql, string $types = '', array $params = []): ?array
{
    $rows = fetch_all($conn, $sql, $types, $params);
    return $rows[0] ?? null;
}

/** Run a prepared INSERT/UPDATE and return the number of affected rows. */
function execute(mysqli $conn, string $sql, string $types = '', array $params = []): int
{
    $stmt = $conn->prepare($sql);
    if ($types !== '') {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    return $stmt->affected_rows;
}

/** Bootstrap badge for a request status. */
function status_badge(?string $status): string
{
    $colours = [
        'Pending' => 'secondary', 'Assigned' => 'info', 'In Progress' => 'primary',
        'Completed' => 'success', 'Cancelled' => 'dark', 'Needs Follow-up' => 'warning',
    ];
    $c = $colours[$status] ?? 'secondary';
    return '<span class="badge text-bg-' . $c . '">' . h($status ?? 'Unknown') . '</span>';
}

function is_admin(): bool
{
    return !empty($_SESSION['is_admin']);
}

function require_admin(): void
{
    if (!is_admin()) {
        header('Location: admin.php');
        exit;
    }
}

const STATUSES = ['Pending', 'Assigned', 'In Progress', 'Completed', 'Cancelled', 'Needs Follow-up'];
const PRIORITIES = ['Low', 'Medium', 'High', 'Emergency'];

// Which issues can be reported for each kind of asset, and which department handles them
const ASSET_RULES = [
    'Road'            => ['department' => 3, 'issues' => ['Pothole', 'Road Damage']],
    'Streetlight'     => ['department' => 2, 'issues' => ['Streetlight Failure', 'Streetlight Damage']],
    'Traffic Light'   => ['department' => 2, 'issues' => ['Traffic Light Failure']],
    'Electrical Box'  => ['department' => 2, 'issues' => ['Electrical Fault']],
    'Water Pipe'      => ['department' => 1, 'issues' => ['Burst Water Pipe', 'Water Leak']],
    'Drainage System' => ['department' => 4, 'issues' => ['Blocked Drain']],
];
