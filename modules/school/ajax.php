<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/logger.php';
if (session_status() === PHP_SESSION_NONE) session_start();

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

// Only allow AJAX
if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Direct access not allowed.']));
}

$action = trim($_REQUEST['action'] ?? '');
$db     = Database::getConnection();

match ($action) {
    'list'       => listSchools($db),
    'get'        => getSchool($db),
    'save'       => saveSchool($db),
    'delete'     => softDeleteSchool($db),
    'restore'    => restoreSchool($db),
    default      => respond('error', 'Invalid action.'),
};

// ── Helpers ──────────────────────────────────────────────────
function respond(string $status, string $message, array $extra = []): void
{
    exit(json_encode(array_merge(['status' => $status, 'message' => $message], $extra)));
}

// ── List (active or trashed) ──────────────────────────────────
function listSchools(PDO $db): void
{
    $active = isset($_GET['trash']) && $_GET['trash'] === '1' ? 0 : 1;

    $stmt = $db->prepare(
        "SELECT
            s.id,
            s.school_name,
            s.short_name,
            s.active,
            DATE_FORMAT(s.created_at, '%d-%m-%Y')       AS created_date,
            DATE_FORMAT(s.updated_at, '%d %b %Y, %H:%i') AS updated_date,
            COUNT(p.id)                                  AS program_count
         FROM mst_school s
         LEFT JOIN mst_program p ON p.school_id = s.id AND p.active = 1
         WHERE s.active = :active
         GROUP BY s.id
         ORDER BY s.school_name ASC"
    );
    $stmt->execute([':active' => $active]);
    $rows = $stmt->fetchAll();

    exit(json_encode(['status' => 'success', 'data' => $rows]));
}

// ── Get single record ─────────────────────────────────────────
function getSchool(PDO $db): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare("SELECT id, school_name, short_name FROM mst_school WHERE id = ?");
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) { respond('error', 'Record not found.'); }
    exit(json_encode(['status' => 'success', 'data' => $row]));
}

// ── Save (Insert / Update) ───────────────────────────────────
function saveSchool(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id          = (int)($_POST['id']          ?? 0);
    $schoolName  = trim($_POST['school_name']   ?? '');
    $shortName   = trim($_POST['short_name']    ?? '');

    // ── Validation ─────────────────────────────────────────
    $errors = [];
    if ($schoolName === '')              { $errors['school_name'] = 'School name is required.'; }
    elseif (mb_strlen($schoolName) > 200) { $errors['school_name'] = 'Max 200 characters.'; }

    if ($shortName === '')               { $errors['short_name'] = 'Short name is required.'; }
    elseif (mb_strlen($shortName) > 50)  { $errors['short_name'] = 'Max 50 characters.'; }

    if (!empty($errors)) {
        exit(json_encode(['status' => 'validation', 'errors' => $errors]));
    }

    // ── Duplicate check ─────────────────────────────────────
    $dupSql  = "SELECT id FROM mst_school WHERE school_name = ? AND id != ?";
    $dupStmt = $db->prepare($dupSql);
    $dupStmt->execute([$schoolName, $id]);
    if ($dupStmt->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'school_name' => 'This school name already exists.',
        ]]));
    }

    if ($id > 0) {
        $stmt = $db->prepare("UPDATE mst_school SET school_name = ?, short_name = ? WHERE id = ?");
        $stmt->execute([$schoolName, $shortName, $id]);
        EventLogger::log('audit', 'Updated School', 'school', "Updated school: {$schoolName} (ID:{$id})");
        respond('success', 'School updated successfully.');
    } else {
        $stmt = $db->prepare("INSERT INTO mst_school (school_name, short_name) VALUES (?, ?)");
        $stmt->execute([$schoolName, $shortName]);
        $newId = (int)$db->lastInsertId();
        EventLogger::log('activity', 'Created School', 'school', "Added new school: {$schoolName}");
        respond('success', 'School added successfully.', ['new_id' => $newId]);
    }
}

// ── Soft Delete ───────────────────────────────────────────────
function softDeleteSchool(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    // Guard: check active programs
    $guard = $db->prepare(
        "SELECT COUNT(*) FROM mst_program WHERE school_id = ? AND active = 1"
    );
    $guard->execute([$id]);
    $count = (int)$guard->fetchColumn();

    if ($count > 0) {
        respond(
            'error',
            "Cannot delete — this school has {$count} active program(s). " .
            "Please remove or archive the programs first."
        );
    }

    $stmt = $db->prepare("UPDATE mst_school SET active = 0 WHERE id = ?");
    $stmt->execute([$id]);
    EventLogger::log('audit', 'Archived School', 'school', "Soft-deleted school ID:{$id}", 'warning');
    respond('success', 'School archived successfully.');
}

// ── Restore ───────────────────────────────────────────────────
function restoreSchool(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare("UPDATE mst_school SET active = 1 WHERE id = ?");
    $stmt->execute([$id]);
    EventLogger::log('audit', 'Restored School', 'school', "Restored school ID:{$id}");
    respond('success', 'School restored successfully.');
}
