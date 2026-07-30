<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/logger.php';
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

$action = trim($_REQUEST['action'] ?? '');
$db     = Database::getConnection();

match ($action) {
    'list'    => listYears($db),
    'get'     => getYear($db),
    'save'    => saveYear($db),
    'delete'  => softDeleteYear($db),
    'restore' => restoreYear($db),
    default   => exit(json_encode(['status' => 'error', 'message' => 'Invalid action.'])),
};

// ── Helpers ──────────────────────────────────────────────────
function respond(string $status, string $message, array $extra = []): void
{
    exit(json_encode(array_merge(['status' => $status, 'message' => $message], $extra)));
}

// ── List ──────────────────────────────────────────────────────
function listYears(PDO $db): void
{
    $active = isset($_GET['trash']) && $_GET['trash'] === '1' ? 0 : 1;

    $stmt = $db->prepare(
        "SELECT
            a.id,
            a.admission_year,
            a.active,
            COALESCE(uc.name, 'System') AS created_by_name,
            COALESCE(uu.name, '—')      AS updated_by_name
         FROM mst_batch_year a
         LEFT JOIN mst_users uc ON uc.id = a.created_by
         LEFT JOIN mst_users uu ON uu.id = a.updated_by
         WHERE a.active = :active
         ORDER BY a.admission_year DESC"
    );
    $stmt->execute([':active' => $active]);
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── Get single ────────────────────────────────────────────────
function getYear(PDO $db): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare(
        "SELECT id, admission_year FROM mst_batch_year WHERE id = ?"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) { respond('error', 'Record not found.'); }
    exit(json_encode(['status' => 'success', 'data' => $row]));
}

// ── Save (Insert / Update) ────────────────────────────────────
function saveYear(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id             = (int)trim($_POST['id']             ?? 0);
    $admissionYear  = trim($_POST['admission_year']      ?? '');
    $userId         = (int)($_SESSION['user_id']         ?? 0);

    // ── Validation ─────────────────────────────────────────
    $errors = [];
    if ($admissionYear === '') {
        $errors['admission_year'] = 'Admission year is required.';
    } elseif (mb_strlen($admissionYear) > 20) {
        $errors['admission_year'] = 'Max 20 characters.';
    } elseif (!preg_match('/^\d{4}(-\d{2,4})?$/', $admissionYear)) {
        $errors['admission_year'] = 'Format must be YYYY or YYYY-YY (e.g. 2025 or 2025-26).';
    }

    if (!empty($errors)) {
        exit(json_encode(['status' => 'validation', 'errors' => $errors]));
    }

    // ── Duplicate check ─────────────────────────────────────
    $dup = $db->prepare(
        "SELECT id FROM mst_batch_year WHERE admission_year = ? AND id != ?"
    );
    $dup->execute([$admissionYear, $id]);
    if ($dup->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'admission_year' => 'This admission year already exists.',
        ]]));
    }

    if ($id > 0) {
        $stmt = $db->prepare(
            "UPDATE mst_batch_year
                SET admission_year = ?, updated_by = ?
              WHERE id = ?"
        );
        $stmt->execute([$admissionYear, $userId, $id]);
        EventLogger::log('audit', 'Updated Admission Year', 'admission_year',
            "Updated admission year: {$admissionYear} (ID:{$id})");
        respond('success', 'Admission year updated successfully.');
    } else {
        $stmt = $db->prepare(
            "INSERT INTO mst_batch_year (admission_year, created_by, updated_by)
             VALUES (?, ?, ?)"
        );
        $stmt->execute([$admissionYear, $userId, $userId]);
        $newId = (int)$db->lastInsertId();
        EventLogger::log('activity', 'Created Admission Year', 'admission_year',
            "Added admission year: {$admissionYear}");
        respond('success', 'Admission year added successfully.', ['new_id' => $newId]);
    }
}

// ── Soft Delete ───────────────────────────────────────────────
function softDeleteYear(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id     = (int)($_POST['id']     ?? 0);
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare(
        "UPDATE mst_batch_year SET active = 0, updated_by = ? WHERE id = ?"
    );
    $stmt->execute([$userId, $id]);
    EventLogger::log('audit', 'Archived Admission Year', 'admission_year',
        "Soft-deleted admission year ID:{$id}", 'warning');
    respond('success', 'Admission year archived successfully.');
}

// ── Restore ───────────────────────────────────────────────────
function restoreYear(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id     = (int)($_POST['id']     ?? 0);
    $userId = (int)($_SESSION['user_id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare(
        "UPDATE mst_batch_year SET active = 1, updated_by = ? WHERE id = ?"
    );
    $stmt->execute([$userId, $id]);
    EventLogger::log('audit', 'Restored Admission Year', 'admission_year',
        "Restored admission year ID:{$id}");
    respond('success', 'Admission year restored successfully.');
}
