<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/logger.php';
require_once ROOT_PATH . '/includes/ImportHelper.php';
if (session_status() === PHP_SESSION_NONE) session_start();

header('X-Content-Type-Options: nosniff');

$action = trim($_REQUEST['action'] ?? '');

if ($action === 'template') {
    if (empty($_SESSION['user_id'])) { http_response_code(403); exit('Unauthorised.'); }
    downloadTemplate();
    exit;
}

header('Content-Type: application/json; charset=utf-8');

if (empty($_SERVER['HTTP_X_REQUESTED_WITH']) ||
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) !== 'xmlhttprequest') {
    http_response_code(403);
    exit(json_encode(['status' => 'error', 'message' => 'Direct access not allowed.']));
}

if (empty($_SESSION['user_id'])) {
    exit(json_encode(['status' => 'error', 'message' => 'Unauthorised.']));
}

$db = Database::getConnection();

try {
    match ($action) {
        'list'                 => listExpenses($db),
        'get'                  => getExpense($db),
        'save'                 => saveExpense($db),
        'delete'               => deleteExpense($db),
        'get_fy_list'          => getFYList($db),
        'get_heads_by_fy'      => getHeadsByFY($db),
        'import'               => importExpenses($db),
        default                => exit(json_encode(['status' => 'error', 'message' => 'Invalid action.'])),
    };
} catch (Throwable $e) {
    exit(json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]));
}

// ── Template download ──────────────────────────────────────────
function downloadTemplate(): void
{
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="school_expense_template.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['School', 'Financial Year', 'Expense Head', 'Expense Item', 'Expense Date', 'Amount', 'Description']);
    fputcsv($out, ['SET', '2025-26', 'Infrastructure', 'Building rent', '2025-09-01', '150000', 'Optional notes']);
    fclose($out);
}

// ── Bulk import from CSV/XLSX ──────────────────────────────────
function importExpenses(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }
    if (empty($_FILES['import_file'])) { respond('error', 'Please choose a file to upload.'); }

    try {
        $rows = ImportHelper::readSpreadsheet($_FILES['import_file']);
    } catch (RuntimeException $e) {
        respond('error', $e->getMessage());
    }

    if (count($rows) < 2) {
        respond('error', 'The file has no data rows.');
    }

    $header = ImportHelper::indexHeader($rows[0]);
    foreach (['school', 'financial year', 'expense head', 'expense item', 'expense date', 'amount'] as $req) {
        if (!isset($header[$req])) {
            respond('error', "Missing required column: \"" . ucwords($req) . "\". Please use the template.");
        }
    }

    $schoolCache = [];
    $fyCache     = [];
    $headCache   = [];
    $imported    = 0;
    $rowErrors   = [];
    $created     = [];

    $dupCheck = $db->prepare(
        "SELECT id FROM trn_expense_school
          WHERE school_id = ? AND financial_year_id = ? AND expense_head_id = ? AND expense_item = ? AND expense_date = ? AND amount = ?"
    );
    $insert = $db->prepare(
        "INSERT INTO trn_expense_school (school_id, financial_year_id, expense_head_id, expense_item, allocation_type, expense_date, amount, description)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)"
    );

    for ($i = 1; $i < count($rows); $i++) {
        $row     = $rows[$i];
        $lineNum = $i + 1;
        if (count(array_filter($row, fn($v) => trim((string)$v) !== '')) === 0) continue;

        $schoolText = ImportHelper::cell($row, $header, 'school');
        $fyText     = ImportHelper::cell($row, $header, 'financial year');
        $headText   = ImportHelper::cell($row, $header, 'expense head');
        $item       = ImportHelper::cell($row, $header, 'expense item');
        $dateRaw    = ImportHelper::cell($row, $header, 'expense date');
        $amount     = ImportHelper::cell($row, $header, 'amount');
        $desc       = ImportHelper::cell($row, $header, 'description');

        if ($schoolText === '') {
            $rowErrors[] = "Row {$lineNum}: school is required.";
            continue;
        }

        $schoolKey = strtolower($schoolText);
        if (!isset($schoolCache[$schoolKey])) {
            $stmt = $db->prepare("SELECT id FROM mst_school WHERE short_name = ? AND active = 1");
            $stmt->execute([$schoolText]);
            $schoolCache[$schoolKey] = $stmt->fetchColumn() ?: null;
        }
        $schoolId = $schoolCache[$schoolKey];

        if ($schoolId === null) {
            $stmt = $db->query("SELECT short_name FROM mst_school WHERE active = 1");
            $suggestion = ImportHelper::closestMatch($schoolText, $stmt->fetchAll(PDO::FETCH_COLUMN));
            $msg = "Row {$lineNum}: school \"{$schoolText}\" not found.";
            if ($suggestion !== null) $msg .= " Did you mean \"{$suggestion}\"?";
            $rowErrors[] = $msg;
            continue;
        }

        if ($fyText === '') {
            $rowErrors[] = "Row {$lineNum}: financial year is required.";
            continue;
        }
        $fyId = ImportHelper::resolveOrCreateFinancialYear($db, $fyText, $fyCache, $created);

        if ($headText === '') {
            $rowErrors[] = "Row {$lineNum}: expense head is required.";
            continue;
        }
        $headId = ImportHelper::resolveOrCreateExpenseHead($db, $headText, $fyId, $headCache, $created);

        if ($item === '') {
            $rowErrors[] = "Row {$lineNum}: expense item is required.";
            continue;
        }

        $date = ImportHelper::parseDate($dateRaw);
        if ($date === null) {
            $rowErrors[] = "Row {$lineNum}: invalid expense date \"{$dateRaw}\".";
            continue;
        }

        if ($amount === '' || !is_numeric($amount) || (float)$amount <= 0) {
            $rowErrors[] = "Row {$lineNum}: invalid amount \"{$amount}\".";
            continue;
        }

        $dupCheck->execute([$schoolId, $fyId, $headId, $item, $date, (float)$amount]);
        if ($dupCheck->fetch()) {
            $rowErrors[] = "Row {$lineNum}: duplicate expense (same school, FY, head, item, date & amount) already exists — skipped.";
            continue;
        }

        $insert->execute([$schoolId, $fyId, $headId, $item, 'Student-wise', $date, (float)$amount, $desc !== '' ? $desc : null]);
        $imported++;
    }

    if ($imported > 0) {
        EventLogger::log('activity', 'Imported School Expenses', 'expense_school', "Imported {$imported} row(s) from file upload.");
    }

    respond('success', "Imported {$imported} of " . (count($rows) - 1) . " row(s).", [
        'errors'  => $rowErrors,
        'created' => array_values(array_unique($created)),
    ]);
}

function respond(string $status, string $message, array $extra = []): void
{
    exit(json_encode(array_merge(['status' => $status, 'message' => $message], $extra)));
}

function getFYList(PDO $db): void
{
    $stmt = $db->query(
        "SELECT id, finance_year FROM mst_financial_year
          WHERE active = 1 ORDER BY finance_year DESC"
    );
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

function getHeadsByFY(PDO $db): void
{
    $fyId = (int)($_GET['fy_id'] ?? 0);
    if ($fyId < 1) {
        exit(json_encode(['status' => 'success', 'data' => []]));
    }
    $stmt = $db->prepare(
        "SELECT id, expense_head FROM mst_expense_head
          WHERE financial_year_id = ? AND active = 1
          ORDER BY expense_head ASC"
    );
    $stmt->execute([$fyId]);
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

function listExpenses(PDO $db): void
{
    $fyId     = isset($_GET['fy_id'])     && (int)$_GET['fy_id']     > 0 ? (int)$_GET['fy_id']     : null;
    $headId   = isset($_GET['head_id'])   && (int)$_GET['head_id']   > 0 ? (int)$_GET['head_id']   : null;
    $schoolId = isset($_GET['school_id']) && (int)$_GET['school_id'] > 0 ? (int)$_GET['school_id'] : null;

    $sql = "SELECT
                e.id,
                e.expense_date,
                e.amount,
                e.description,
                e.financial_year_id,
                e.expense_head_id,
                e.expense_item,
                e.allocation_type,
                e.school_id,
                f.finance_year,
                h.expense_head,
                s.short_name AS school_name,
                e.expense_item AS expense_name
            FROM trn_expense_school e
            JOIN mst_financial_year f   ON f.id  = e.financial_year_id
            JOIN mst_expense_head   h   ON h.id  = e.expense_head_id
            JOIN mst_school         s   ON s.id  = e.school_id
            WHERE 1=1";

    $params = [];

    if ($fyId !== null) {
        $sql .= " AND e.financial_year_id = :fy_id";
        $params[':fy_id'] = $fyId;
    }
    if ($headId !== null) {
        $sql .= " AND e.expense_head_id = :head_id";
        $params[':head_id'] = $headId;
    }
    if ($schoolId !== null) {
        $sql .= " AND e.school_id = :school_id";
        $params[':school_id'] = $schoolId;
    }

    $sql .= " ORDER BY e.expense_date DESC, f.finance_year DESC, h.expense_head ASC";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

function getExpense(PDO $db): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare(
        "SELECT id, school_id, financial_year_id, expense_head_id, expense_item, allocation_type, expense_date, amount, description
           FROM trn_expense_school WHERE id = ?"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) { respond('error', 'Record not found.'); }
    exit(json_encode(['status' => 'success', 'data' => $row]));
}

function saveExpense(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id          = (int)($_POST['id']                ?? 0);
    $schoolId    = (int)($_POST['school_id']         ?? 0);
    $fyId        = (int)($_POST['financial_year_id'] ?? 0);
    $headId      = (int)($_POST['expense_head_id']   ?? 0);
    $expenseItem = trim($_POST['expense_item']        ?? '');
    $expenseDate = trim($_POST['expense_date']       ?? '');
    $amount      = trim($_POST['amount']             ?? '');
    $description = trim($_POST['description']        ?? '');

    $errors = [];
    if ($schoolId < 1)           { $errors['school_id']         = 'Please select a school.'; }
    if ($fyId   < 1)             { $errors['financial_year_id'] = 'Please select a financial year.'; }
    if ($headId < 1)             { $errors['expense_head_id']   = 'Please select an expense head.'; }
    if ($expenseItem === '')     { $errors['expense_item']      = 'Please enter an expense item.'; }
    if ($expenseDate === '')     { $errors['expense_date']      = 'Expense date is required.'; }
    if ($amount === '' || !is_numeric($amount) || (float)$amount <= 0) { 
        $errors['amount'] = 'Enter a valid amount greater than 0.'; 
    }

    if (!empty($errors)) {
        exit(json_encode(['status' => 'validation', 'errors' => $errors]));
    }

    $chkSchool = $db->prepare("SELECT id FROM mst_school WHERE id = ? AND active = 1");
    $chkSchool->execute([$schoolId]);
    if (!$chkSchool->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'school_id' => 'Selected school is inactive or does not exist.',
        ]]));
    }

    $chkFY = $db->prepare("SELECT id FROM mst_financial_year WHERE id = ? AND active = 1");
    $chkFY->execute([$fyId]);
    if (!$chkFY->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'financial_year_id' => 'Selected financial year is inactive or does not exist.',
        ]]));
    }

    $chkHead = $db->prepare(
        "SELECT id FROM mst_expense_head WHERE id = ? AND financial_year_id = ? AND active = 1"
    );
    $chkHead->execute([$headId, $fyId]);
    if (!$chkHead->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'expense_head_id' => 'Selected expense head does not belong to the chosen financial year.',
        ]]));
    }

    $desc = $description !== '' ? $description : null;

    if ($id > 0) {
        $stmt = $db->prepare(
            "UPDATE trn_expense_school
                SET school_id = ?, financial_year_id = ?, expense_head_id = ?, expense_item = ?, expense_date = ?, amount = ?, description = ?
              WHERE id = ?"
        );
        $stmt->execute([$schoolId, $fyId, $headId, $expenseItem, $expenseDate, $amount, $desc, $id]);
        EventLogger::log('audit', 'Updated School Expense', 'expense_school', "Updated ID:{$id}");
        respond('success', 'Expense updated successfully.');
    } else {
        $stmt = $db->prepare(
            "INSERT INTO trn_expense_school (school_id, financial_year_id, expense_head_id, expense_item, expense_date, amount, description)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );
        $stmt->execute([$schoolId, $fyId, $headId, $expenseItem, $expenseDate, $amount, $desc]);
        $newId = (int)$db->lastInsertId();
        EventLogger::log('activity', 'Created School Expense', 'expense_school', "Added School Expense, Amount: {$amount}");
        respond('success', 'Expense added successfully.', ['new_id' => $newId]);
    }
}

function deleteExpense(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }
    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare("DELETE FROM trn_expense_school WHERE id = ?");
    $stmt->execute([$id]);
    EventLogger::log('audit', 'Deleted School Expense', 'expense_school', "Deleted ID:{$id}", 'danger');
    respond('success', 'Expense deleted successfully.');
}
