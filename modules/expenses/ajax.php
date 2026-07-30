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
    'list'            => listExpenses($db),
    'get'             => getExpense($db),
    'save'            => saveExpense($db),
    'delete'          => softDeleteExpense($db),
    'restore'         => restoreExpense($db),
    'get_fy_list'     => getFYList($db),
    'get_heads_by_fy' => getHeadsByFY($db),
    default           => exit(json_encode(['status' => 'error', 'message' => 'Invalid action.'])),
};

function respond(string $status, string $message, array $extra = []): void
{
    exit(json_encode(array_merge(['status' => $status, 'message' => $message], $extra)));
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

// ── Expense Heads filtered by Financial Year ──────────────────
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

// ── List ──────────────────────────────────────────────────────
function listExpenses(PDO $db): void
{
    $active   = isset($_GET['trash']) && $_GET['trash'] === '1' ? 0 : 1;
    $fyId     = isset($_GET['fy_id'])   && (int)$_GET['fy_id']   > 0 ? (int)$_GET['fy_id']   : null;
    $headId   = isset($_GET['head_id']) && (int)$_GET['head_id'] > 0 ? (int)$_GET['head_id'] : null;

    $sql = "SELECT
                e.id,
                e.name,
                e.description,
                e.financial_year_id,
                e.expense_head_id,
                e.active,
                f.finance_year,
                h.expense_head
            FROM mst_expenses e
            JOIN mst_financial_year f ON f.id = e.financial_year_id
            JOIN mst_expense_head   h ON h.id = e.expense_head_id
            WHERE e.active = :active";

    $params = [':active' => $active];

    if ($fyId !== null) {
        $sql .= " AND e.financial_year_id = :fy_id";
        $params[':fy_id'] = $fyId;
    }
    if ($headId !== null) {
        $sql .= " AND e.expense_head_id = :head_id";
        $params[':head_id'] = $headId;
    }

    $sql .= " ORDER BY f.finance_year DESC, h.expense_head ASC, e.name ASC";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── Get single ────────────────────────────────────────────────
function getExpense(PDO $db): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare(
        "SELECT id, financial_year_id, expense_head_id, name, description
           FROM mst_expenses WHERE id = ?"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) { respond('error', 'Record not found.'); }
    exit(json_encode(['status' => 'success', 'data' => $row]));
}

// ── Save (Insert / Update) ────────────────────────────────────
function saveExpense(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id          = (int)($_POST['id']                ?? 0);
    $fyId        = (int)($_POST['financial_year_id'] ?? 0);
    $headId      = (int)($_POST['expense_head_id']   ?? 0);
    $name        = trim($_POST['name']               ?? '');
    $description = trim($_POST['description']        ?? '');

    $errors = [];
    if ($fyId   < 1)             { $errors['financial_year_id'] = 'Please select a financial year.'; }
    if ($headId < 1)             { $errors['expense_head_id']   = 'Please select an expense head.'; }
    if ($name   === '')          { $errors['name']              = 'Expense name is required.'; }
    elseif (mb_strlen($name) > 255) { $errors['name']           = 'Max 255 characters.'; }

    if (!empty($errors)) {
        exit(json_encode(['status' => 'validation', 'errors' => $errors]));
    }

    // Verify FY & head exist and are active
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

    // Duplicate check
    $dup = $db->prepare(
        "SELECT id FROM mst_expenses
          WHERE name = ? AND financial_year_id = ? AND expense_head_id = ? AND id != ?"
    );
    $dup->execute([$name, $fyId, $headId, $id]);
    if ($dup->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'name' => 'This expense already exists under the selected head and year.',
        ]]));
    }

    $desc = $description !== '' ? $description : null;

    if ($id > 0) {
        $stmt = $db->prepare(
            "UPDATE mst_expenses
                SET financial_year_id = ?, expense_head_id = ?, name = ?, description = ?
              WHERE id = ?"
        );
        $stmt->execute([$fyId, $headId, $name, $desc, $id]);
        EventLogger::log('audit', 'Updated Expense', 'expenses', "Updated: {$name} (ID:{$id})");
        respond('success', 'Expense updated successfully.');
    } else {
        $stmt = $db->prepare(
            "INSERT INTO mst_expenses (financial_year_id, expense_head_id, name, description)
             VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$fyId, $headId, $name, $desc]);
        $newId = (int)$db->lastInsertId();
        EventLogger::log('activity', 'Created Expense', 'expenses', "Added: {$name}");
        respond('success', 'Expense added successfully.', ['new_id' => $newId]);
    }
}

// ── Soft Delete ───────────────────────────────────────────────
function softDeleteExpense(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }
    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare("UPDATE mst_expenses SET active = 0 WHERE id = ?");
    $stmt->execute([$id]);
    EventLogger::log('audit', 'Deleted Expense', 'expenses', "Deleted ID:{$id}", 'warning');
    respond('success', 'Expense deleted successfully.');
}

// ── Restore ───────────────────────────────────────────────────
function restoreExpense(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }
    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare("UPDATE mst_expenses SET active = 1 WHERE id = ?");
    $stmt->execute([$id]);
    EventLogger::log('audit', 'Restored Expense', 'expenses', "Restored ID:{$id}");
    respond('success', 'Expense restored successfully.');
}
