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

$action = trim($_REQUEST['action'] ?? '');
$db     = Database::getConnection();

match ($action) {
    'list'        => listPrograms($db),
    'get'         => getProgram($db),
    'save'        => saveProgram($db),
    'delete'      => softDeleteProgram($db),
    'restore'     => restoreProgram($db),
    'get_schools' => getSchoolsDropdown($db),
    default       => respond('error', 'Invalid action.'),
};

// ── Helpers ──────────────────────────────────────────────────
function respond(string $status, string $message, array $extra = []): void
{
    exit(json_encode(array_merge(['status' => $status, 'message' => $message], $extra)));
}

// ── School dropdown ───────────────────────────────────────────
function getSchoolsDropdown(PDO $db): void
{
    $stmt = $db->query(
        "SELECT id, school_name, short_name
           FROM mst_school
          WHERE active = 1
          ORDER BY school_name ASC"
    );
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── List programs ─────────────────────────────────────────────
function listPrograms(PDO $db): void
{
    $active   = isset($_GET['trash'])     && $_GET['trash']     === '1' ? 0 : 1;
    $schoolId = isset($_GET['school_id']) && (int)$_GET['school_id'] > 0
                    ? (int)$_GET['school_id'] : null;

    $sql = "SELECT
                p.id,
                p.school_id,
                p.program_name,
                p.short_name,
                p.program_type,
                p.is_frc,
                p.duration,
                p.semesters,
                p.active,
                s.school_name,
                s.short_name  AS school_short,
                DATE_FORMAT(p.created_at, '%d-%m-%Y')        AS created_date,
                DATE_FORMAT(p.updated_at, '%d %b %Y, %H:%i') AS updated_date
            FROM mst_program p
            JOIN mst_school  s ON s.id = p.school_id
            WHERE p.active = :active";

    $params = [':active' => $active];

    if ($schoolId !== null) {
        $sql .= " AND p.school_id = :school_id";
        $params[':school_id'] = $schoolId;
    }

    $sql .= " ORDER BY s.school_name, p.program_name";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── Get single program ────────────────────────────────────────
function getProgram(PDO $db): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare(
        "SELECT id, school_id, program_name, short_name,
                program_type, is_frc, duration, semesters
           FROM mst_program WHERE id = ?"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) { respond('error', 'Record not found.'); }
    exit(json_encode(['status' => 'success', 'data' => $row]));
}

// ── Save (Insert / Update) ────────────────────────────────────
function saveProgram(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id          = (int)($_POST['id']           ?? 0);
    $schoolId    = (int)($_POST['school_id']     ?? 0);
    $programName = trim($_POST['program_name']   ?? '');
    $shortName   = trim($_POST['short_name']     ?? '');
    $programType = trim($_POST['program_type']   ?? '');
    $isFrc       = !empty($_POST['is_frc']) && $_POST['is_frc'] !== '0' ? 1 : 0;
    $duration    = (int)($_POST['duration']      ?? 0);   // int(11) in DB
    $semesters   = (int)($_POST['semesters']     ?? 0);

    $allowedTypes = ['UG', 'PG', 'Integrated', 'PhD'];

    // ── Validation ─────────────────────────────────────────
    $errors = [];

    if ($schoolId < 1)                       { $errors['school_id']    = 'Please select a school.'; }
    if ($programName === '')                  { $errors['program_name'] = 'Program name is required.'; }
    elseif (mb_strlen($programName) > 200)    { $errors['program_name'] = 'Max 200 characters.'; }
    if ($shortName === '')                    { $errors['short_name']   = 'Short name is required.'; }
    elseif (mb_strlen($shortName) > 50)       { $errors['short_name']   = 'Max 50 characters.'; }
    if (!in_array($programType, $allowedTypes, true)) { $errors['program_type'] = 'Invalid program type.'; }
    if ($duration < 1 || $duration > 10)     { $errors['duration']     = 'Duration must be 1–10 years.'; }
    if ($semesters < 0 || $semesters > 20)    { $errors['semesters']    = 'Semesters must be 0–20.'; }

    if (!empty($errors)) {
        exit(json_encode(['status' => 'validation', 'errors' => $errors]));
    }

    // ── Verify school exists and is active ──────────────────
    $chk = $db->prepare("SELECT id FROM mst_school WHERE id = ? AND active = 1");
    $chk->execute([$schoolId]);
    if (!$chk->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'school_id' => 'Selected school is inactive or does not exist.',
        ]]));
    }

    // ── Duplicate check ─────────────────────────────────────
    $dup = $db->prepare(
        "SELECT id FROM mst_program
          WHERE program_name = ? AND school_id = ? AND id != ?"
    );
    $dup->execute([$programName, $schoolId, $id]);
    if ($dup->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'program_name' => 'This program already exists under the selected school.',
        ]]));
    }

    if ($id > 0) {
        $stmt = $db->prepare(
            "UPDATE mst_program
                SET school_id = ?, program_name = ?, short_name = ?,
                    program_type = ?, is_frc = ?, duration = ?, semesters = ?
              WHERE id = ?"
        );
        $stmt->execute([$schoolId, $programName, $shortName, $programType, $isFrc, $duration, $semesters, $id]);
        EventLogger::log('audit', 'Updated Program', 'program', "Updated program: {$programName} (ID:{$id})");
        respond('success', 'Program updated successfully.');
    } else {
        $stmt = $db->prepare(
            "INSERT INTO mst_program
                (school_id, program_name, short_name, program_type, is_frc, duration, semesters)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$schoolId, $programName, $shortName, $programType, $isFrc, $duration, $semesters]);
        $newId = (int)$db->lastInsertId();
        EventLogger::log('activity', 'Created Program', 'program', "Added program: {$programName} ({$programType})");
        respond('success', 'Program added successfully.', ['new_id' => $newId]);
    }
}

// ── Soft Delete ───────────────────────────────────────────────
function softDeleteProgram(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare("UPDATE mst_program SET active = 0 WHERE id = ?");
    $stmt->execute([$id]);
    EventLogger::log('audit', 'Archived Program', 'program', "Soft-deleted program ID:{$id}", 'warning');
    respond('success', 'Program archived successfully.');
}

// ── Restore ───────────────────────────────────────────────────
function restoreProgram(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    // Ensure parent school is still active
    $chk = $db->prepare(
        "SELECT s.id FROM mst_school s
           JOIN mst_program p ON p.school_id = s.id
          WHERE p.id = ? AND s.active = 1"
    );
    $chk->execute([$id]);
    if (!$chk->fetch()) {
        respond('error', 'Cannot restore — the parent school is archived. Restore the school first.');
    }

    $stmt = $db->prepare("UPDATE mst_program SET active = 1 WHERE id = ?");
    $stmt->execute([$id]);
    respond('success', 'Program restored successfully.');
}
