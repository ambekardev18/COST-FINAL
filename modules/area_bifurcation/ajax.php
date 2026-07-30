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

try {
    match ($action) {
        'list'            => listRecords($db),
        'get'             => getRecord($db),
        'save'            => saveRecord($db),
        'delete'          => deleteRecord($db),
        'get_fy_list'     => getFYList($db),
        'get_allocations' => getAllocations($db),
        'save_all'        => saveAllocations($db),
        default           => exit(json_encode(['status' => 'error', 'message' => 'Invalid action.'])),
    };
} catch (Throwable $e) {
    exit(json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]));
}

function respond(string $status, string $message, array $extra = []): void
{
    exit(json_encode(array_merge(['status' => $status, 'message' => $message], $extra)));
}

// ── List all records (optionally filtered by FY) ──────────────
function listRecords(PDO $db): void
{
    $fyId = isset($_GET['fy_id']) && (int)$_GET['fy_id'] > 0 ? (int)$_GET['fy_id'] : null;

    $sql = "SELECT a.id, a.financial_year_id, a.school_id, a.area_percentage,
                   f.finance_year, s.school_name, s.short_name
              FROM trn_area_bifurcation a
              JOIN mst_financial_year f ON f.id = a.financial_year_id
              JOIN mst_school         s ON s.id = a.school_id
             WHERE a.active = 1";
    $params = [];
    if ($fyId !== null) {
        $sql .= " AND a.financial_year_id = ?";
        $params[] = $fyId;
    }
    $sql .= " ORDER BY f.finance_year DESC, s.school_name ASC";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── Get single record ─────────────────────────────────────────
function getRecord(PDO $db): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare(
        "SELECT id, financial_year_id, school_id, area_percentage
           FROM trn_area_bifurcation WHERE id = ? AND active = 1"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) { respond('error', 'Record not found.'); }
    exit(json_encode(['status' => 'success', 'data' => $row]));
}

// ── Save (insert or update) ───────────────────────────────────
function saveRecord(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id       = (int)($_POST['id']                ?? 0);
    $fyId     = (int)($_POST['financial_year_id'] ?? 0);
    $schoolId = (int)($_POST['school_id']         ?? 0);
    $pct      = trim($_POST['area_percentage']    ?? '');

    $errors = [];
    if ($fyId < 1)             { $errors['financial_year_id'] = 'Please select a financial year.'; }
    if ($schoolId < 1)         { $errors['school_id']         = 'Please select a school.'; }
    if ($pct === '' || !is_numeric($pct) || (float)$pct < 0 || (float)$pct > 100) {
        $errors['area_percentage'] = 'Area % must be between 0 and 100.';
    }
    if (!empty($errors)) {
        exit(json_encode(['status' => 'validation', 'errors' => $errors]));
    }

    $pct = (float)$pct;

    // Check duplicate school+FY (exclude current id on edit)
    $dupSql  = "SELECT id FROM trn_area_bifurcation WHERE financial_year_id = ? AND school_id = ? AND active = 1";
    $dupArgs = [$fyId, $schoolId];
    if ($id > 0) { $dupSql .= " AND id != ?"; $dupArgs[] = $id; }
    $dupStmt = $db->prepare($dupSql);
    $dupStmt->execute($dupArgs);
    if ($dupStmt->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'school_id' => 'This school already has an area allocation for the selected financial year.',
        ]]));
    }

    $uid = (int)($_SESSION['user_id'] ?? 0) ?: null;

    if ($id > 0) {
        $stmt = $db->prepare(
            "UPDATE trn_area_bifurcation
                SET financial_year_id = ?, school_id = ?, area_percentage = ?, updated_by = ?
              WHERE id = ? AND active = 1"
        );
        $stmt->execute([$fyId, $schoolId, $pct, $uid, $id]);
        EventLogger::log('audit', 'Updated Area Bifurcation', 'area_bifurcation', "Updated ID:{$id}");
        respond('success', 'Record updated successfully.');
    } else {
        $stmt = $db->prepare(
            "INSERT INTO trn_area_bifurcation (financial_year_id, school_id, area_percentage, active, created_by, updated_by)
             VALUES (?, ?, ?, 1, ?, ?)
             ON DUPLICATE KEY UPDATE area_percentage = VALUES(area_percentage), active = 1, updated_by = VALUES(updated_by)"
        );
        $stmt->execute([$fyId, $schoolId, $pct, $uid, $uid]);
        EventLogger::log('activity', 'Added Area Bifurcation', 'area_bifurcation', "FY:{$fyId} School:{$schoolId} %:{$pct}");
        respond('success', 'Record added successfully.', ['new_id' => (int)$db->lastInsertId()]);
    }
}

// ── Soft-delete ───────────────────────────────────────────────
function deleteRecord(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }
    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare("UPDATE trn_area_bifurcation SET active = 0 WHERE id = ?");
    $stmt->execute([$id]);
    EventLogger::log('audit', 'Deleted Area Bifurcation', 'area_bifurcation', "Deleted ID:{$id}", 'danger');
    respond('success', 'Record deleted successfully.');
}

// ── Financial Year dropdown ───────────────────────────────────
function getFYList(PDO $db): void
{
    $stmt = $db->query(
        "SELECT id, finance_year FROM mst_financial_year
          WHERE active = 1 ORDER BY finance_year DESC"
    );
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── All active schools + their saved % for a given FY (used by report) ──
function getAllocations(PDO $db): void
{
    $fyId = (int)($_GET['fy_id'] ?? 0);
    if ($fyId < 1) { respond('error', 'Invalid financial year.'); }

    $stmt = $db->prepare(
        "SELECT s.id AS school_id, s.school_name, s.short_name,
                COALESCE(a.area_percentage, 0) AS area_percentage
           FROM mst_school s
           LEFT JOIN trn_area_bifurcation a
                  ON a.school_id = s.id AND a.financial_year_id = ? AND a.active = 1
          WHERE s.active = 1
          ORDER BY s.school_name ASC"
    );
    $stmt->execute([$fyId]);
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── Bulk save all schools' % for a FY (legacy / bulk edit) ────
function saveAllocations(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $fyId = (int)($_POST['financial_year_id'] ?? 0);
    $rows = json_decode($_POST['allocations'] ?? '[]', true);

    if ($fyId < 1) { respond('error', 'Please select a financial year.'); }
    if (!is_array($rows) || count($rows) === 0) { respond('error', 'No allocation data received.'); }

    $chkFY = $db->prepare("SELECT id FROM mst_financial_year WHERE id = ? AND active = 1");
    $chkFY->execute([$fyId]);
    if (!$chkFY->fetch()) {
        respond('error', 'Selected financial year is inactive or does not exist.');
    }

    foreach ($rows as $r) {
        $pct = (float)($r['area_percentage'] ?? -1);
        if ($pct < 0 || $pct > 100) {
            respond('error', 'Each area percentage must be between 0 and 100.');
        }
    }

    $uid = (int)($_SESSION['user_id'] ?? 0) ?: null;

    $upsert = $db->prepare(
        "INSERT INTO trn_area_bifurcation (financial_year_id, school_id, area_percentage, active, created_by, updated_by)
         VALUES (?, ?, ?, 1, ?, ?)
         ON DUPLICATE KEY UPDATE area_percentage = VALUES(area_percentage), active = 1, updated_by = VALUES(updated_by)"
    );

    $db->beginTransaction();
    try {
        foreach ($rows as $r) {
            $schoolId = (int)($r['school_id'] ?? 0);
            $pct      = (float)($r['area_percentage'] ?? 0);
            if ($schoolId < 1) continue;
            $upsert->execute([$fyId, $schoolId, $pct, $uid, $uid]);
        }
        $db->commit();
    } catch (Throwable $e) {
        $db->rollBack();
        throw $e;
    }

    EventLogger::log('activity', 'Bulk Saved Area Bifurcation', 'area_bifurcation', "Saved allocation for financial_year_id:{$fyId}");
    respond('success', 'Area allocation saved successfully.');
}
