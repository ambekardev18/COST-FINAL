<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
if (session_status() === PHP_SESSION_NONE) session_start();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Direct access not allowed.']));
}

if (empty($_SESSION['user_id'])) {
    exit(json_encode(['status' => 'error', 'message' => 'Unauthorised.']));
}

$action = trim($_GET['action'] ?? '');
$db     = Database::getConnection();

match ($action) {
    'list'          => listLogs($db),
    'security_list' => listSecurityLogs($db),
    'stats'         => getStats($db),
    'clear'         => clearLogs($db),
    default         => exit(json_encode(['status' => 'error', 'message' => 'Invalid action.'])),
};

// ── List logs (filterable by type) ───────────────────────────
function listLogs(PDO $db): void
{
    $type  = $_GET['type']  ?? 'all';
    $limit = min((int)($_GET['limit'] ?? 500), 1000);

    $sql    = "SELECT id, user_name, user_email, log_type, action, module,
                      description, ip_address, status,
                      DATE_FORMAT(created_at, '%d-%m-%Y %H:%i:%s') AS created_at
                 FROM event_logs";
    $params = [];

    if ($type !== 'all') {
        $sql .= " WHERE log_type = ?";
        $params[] = $type;
    }

    $sql .= " ORDER BY id DESC LIMIT {$limit}";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── Security logs (dedicated view) ───────────────────────────
function listSecurityLogs(PDO $db): void
{
    $limit = min((int)($_GET['limit'] ?? 500), 1000);

    $sql = "SELECT id, user_id, user_name, user_email, action, description,
                   severity, score, ip_address, status,
                   DATE_FORMAT(created_at, '%d-%m-%Y %H:%i:%s') AS created_at
              FROM event_logs
             WHERE log_type = 'security'
             ORDER BY id DESC
             LIMIT {$limit}";

    $stmt = $db->query($sql);
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── Summary counts ────────────────────────────────────────────
function getStats(PDO $db): void
{
    $stmt = $db->query(
        "SELECT log_type, status, COUNT(*) as cnt
           FROM event_logs
          GROUP BY log_type, status"
    );
    $rows = $stmt->fetchAll();

    $stats = [
        'total'    => 0,
        'activity' => 0,
        'audit'    => 0,
        'login'    => 0,
        'security' => 0,
        'failed'   => 0,
        'warning'  => 0,
    ];
    foreach ($rows as $r) {
        $stats[$r['log_type']] = ($stats[$r['log_type']] ?? 0) + $r['cnt'];
        $stats['total'] += $r['cnt'];
        if ($r['status'] === 'failed')  $stats['failed']  += $r['cnt'];
        if ($r['status'] === 'warning') $stats['warning'] += $r['cnt'];
    }

    exit(json_encode(['status' => 'success', 'data' => $stats]));
}

// ── Clear logs (admin only) ───────────────────────────────────
function clearLogs(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        exit(json_encode(['status' => 'error', 'message' => 'POST required.']));
    }
    $type = trim($_POST['type'] ?? '');
    if ($type === 'all') {
        $db->exec("TRUNCATE TABLE event_logs");
    } elseif (in_array($type, ['activity','audit','login','security'], true)) {
        $stmt = $db->prepare("DELETE FROM event_logs WHERE log_type = ?");
        $stmt->execute([$type]);
    } else {
        exit(json_encode(['status' => 'error', 'message' => 'Invalid log type.']));
    }
    exit(json_encode(['status' => 'success', 'message' => 'Logs cleared successfully.']));
}
