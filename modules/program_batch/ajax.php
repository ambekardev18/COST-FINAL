<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';
require_once ROOT_PATH . '/config/logger.php';
require_once ROOT_PATH . '/includes/ImportHelper.php';

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'template') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="program_batch_template.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Program', 'Batch Year', 'Finance Year', 'Student Count', 'Fees']);
    fputcsv($out, ['B.Tech CSE', '2025', '2025-26', '60', '75000']);
    fclose($out);
    exit;
}

header('Content-Type: application/json');

$db = Database::getConnection();

try {
    switch ($action) {
        case 'add':
            $pid = (int) ($_POST['program_id']        ?? 0);
            $ay  = (int) ($_POST['admission_year_id'] ?? 0);
            $fy  = (int) ($_POST['financial_year_id'] ?? 0);
            $sc  = (int) ($_POST['student_count']     ?? 0);
            $fe  = (float) ($_POST['fees']            ?? 0);
            $uid = (int) ($_SESSION['user_id']        ?? 0);

            if (!$pid || !$ay || !$fy || $sc < 0 || $fe < 0) {
                echo json_encode(['success' => false, 'message' => 'All fields are required.']);
                break;
            }
            $dup = $db->prepare("SELECT id FROM mst_program_batch WHERE program_id=? AND admission_year_id=? AND financial_year_id=? AND active=1");
            $dup->execute([$pid, $ay, $fy]);
            if ($dup->fetch()) {
                echo json_encode(['success' => false, 'message' => 'A batch already exists for this program + year combination.']);
                break;
            }
            $stmt = $db->prepare("INSERT INTO mst_program_batch (program_id, admission_year_id, financial_year_id, student_count, fees, active, created_by) VALUES (?,?,?,?,?,1,?)");
            $stmt->execute([$pid, $ay, $fy, $sc, $fe, $uid ?: null]);
            EventLogger::log('activity', 'Added Program Batch', 'program_batch', "program:{$pid} ay:{$ay} fy:{$fy}");
            echo json_encode(['success' => true, 'message' => 'Program Batch added successfully.']);
            break;

        case 'edit':
            $id  = (int) ($_POST['id']               ?? 0);
            $pid = (int) ($_POST['program_id']        ?? 0);
            $ay  = (int) ($_POST['admission_year_id'] ?? 0);
            $fy  = (int) ($_POST['financial_year_id'] ?? 0);
            $sc  = (int) ($_POST['student_count']     ?? 0);
            $fe  = (float) ($_POST['fees']            ?? 0);
            $uid = (int) ($_SESSION['user_id']        ?? 0);

            if (!$id || !$pid || !$ay || !$fy) {
                echo json_encode(['success' => false, 'message' => 'All fields are required.']);
                break;
            }
            $stmt = $db->prepare("UPDATE mst_program_batch SET program_id=?, admission_year_id=?, financial_year_id=?, student_count=?, fees=?, updated_by=? WHERE id=?");
            $stmt->execute([$pid, $ay, $fy, $sc, $fe, $uid ?: null, $id]);
            EventLogger::log('audit', 'Updated Program Batch', 'program_batch', "id:{$id}");
            echo json_encode(['success' => true, 'message' => 'Program Batch updated successfully.']);
            break;

        case 'delete':
            $id  = (int) ($_POST['id'] ?? 0);
            $uid = (int) ($_SESSION['user_id'] ?? 0);
            if (!$id) { echo json_encode(['success' => false, 'message' => 'Invalid ID.']); break; }
            $stmt = $db->prepare("UPDATE mst_program_batch SET active = 0, updated_by = ? WHERE id = ?");
            $stmt->execute([$uid ?: null, $id]);
            EventLogger::log('audit', 'Deleted Program Batch', 'program_batch', "id:{$id}");
            echo json_encode(['success' => true, 'message' => 'Record removed successfully.']);
            break;

        case 'import':
            echo json_encode(importProgramBatches($db));
            break;

        default:
            echo json_encode(['success' => false, 'message' => 'Unknown action.']);
    }
} catch (Throwable $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}

// ── Bulk import from CSV/XLSX ──────────────────────────────────
function importProgramBatches(PDO $db): array
{
    if (empty($_FILES['import_file'])) {
        return ['success' => false, 'message' => 'Please choose a file to upload.'];
    }

    try {
        $rows = ImportHelper::readSpreadsheet($_FILES['import_file']);
    } catch (RuntimeException $e) {
        return ['success' => false, 'message' => $e->getMessage()];
    }

    if (count($rows) < 2) {
        return ['success' => false, 'message' => 'The file has no data rows.'];
    }

    $header = ImportHelper::indexHeader($rows[0]);
    foreach (['program', 'batch year', 'finance year', 'student count', 'fees'] as $req) {
        if (!isset($header[$req])) {
            return ['success' => false, 'message' => "Missing required column: \"" . ucwords($req) . "\". Please use the template."];
        }
    }

    $progCache = [];
    $ayCache   = [];
    $fyCache   = [];
    $imported  = 0;
    $rowErrors = [];
    $created   = [];
    $uid       = (int) ($_SESSION['user_id'] ?? 0);

    $dupCheck = $db->prepare(
        "SELECT id FROM mst_program_batch WHERE program_id=? AND admission_year_id=? AND financial_year_id=? AND active=1"
    );
    $insert = $db->prepare(
        "INSERT INTO mst_program_batch (program_id, admission_year_id, financial_year_id, student_count, fees, active, created_by)
         VALUES (?, ?, ?, ?, ?, 1, ?)"
    );

    for ($i = 1; $i < count($rows); $i++) {
        $row     = $rows[$i];
        $lineNum = $i + 1;
        if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;

        $progText = ImportHelper::cell($row, $header, 'program');
        $ayText   = ImportHelper::cell($row, $header, 'batch year');
        $fyText   = ImportHelper::cell($row, $header, 'finance year');
        $students = ImportHelper::cell($row, $header, 'student count');
        $fees     = ImportHelper::cell($row, $header, 'fees');

        if ($progText === '') {
            $rowErrors[] = "Row {$lineNum}: program is required.";
            continue;
        }

        $progKey = strtolower($progText);
        if (!isset($progCache[$progKey])) {
            $stmt = $db->prepare("SELECT id FROM mst_program WHERE (short_name = ? OR program_name = ?) AND active = 1");
            $stmt->execute([$progText, $progText]);
            $progCache[$progKey] = $stmt->fetchColumn() ?: null;
        }
        $programId = $progCache[$progKey];

        if ($programId === null) {
            $stmt = $db->query("SELECT COALESCE(short_name, program_name) FROM mst_program WHERE active = 1");
            $suggestion = ImportHelper::closestMatch($progText, $stmt->fetchAll(PDO::FETCH_COLUMN));
            $msg = "Row {$lineNum}: program \"{$progText}\" not found.";
            if ($suggestion !== null) $msg .= " Did you mean \"{$suggestion}\"?";
            $rowErrors[] = $msg;
            continue;
        }

        if ($ayText === '') {
            $rowErrors[] = "Row {$lineNum}: batch year is required.";
            continue;
        }
        $ayId = ImportHelper::resolveOrCreateBatchYear($db, $ayText, $ayCache, $created);

        if ($fyText === '') {
            $rowErrors[] = "Row {$lineNum}: finance year is required.";
            continue;
        }
        $fyId = ImportHelper::resolveOrCreateFinancialYear($db, $fyText, $fyCache, $created);

        if ($students === '' || !is_numeric($students) || (int)$students < 0) {
            $rowErrors[] = "Row {$lineNum}: invalid student count \"{$students}\".";
            continue;
        }
        if ($fees === '' || !is_numeric($fees) || (float)$fees < 0) {
            $rowErrors[] = "Row {$lineNum}: invalid fees \"{$fees}\".";
            continue;
        }

        $dupCheck->execute([$programId, $ayId, $fyId]);
        if ($dupCheck->fetch()) {
            $rowErrors[] = "Row {$lineNum}: a batch already exists for \"{$progText}\" / \"{$ayText}\" / \"{$fyText}\" — skipped.";
            continue;
        }

        $insert->execute([$programId, $ayId, $fyId, (int)$students, (float)$fees, $uid ?: null]);
        $imported++;
    }

    if ($imported > 0) {
        EventLogger::log('activity', 'Imported Program Batches', 'program_batch', "Imported {$imported} row(s) from file upload.");
    }

    return [
        'success' => true,
        'message' => "Imported {$imported} of " . (count($rows) - 1) . " row(s).",
        'errors'  => $rowErrors,
        'created' => array_values(array_unique($created)),
    ];
}
