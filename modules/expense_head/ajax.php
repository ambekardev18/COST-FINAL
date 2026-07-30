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
    'list'         => listHeads($db),
    'get'          => getHead($db),
    'save'         => saveHead($db),
    'delete'       => softDeleteHead($db),
    'restore'      => restoreHead($db),
    'get_fy_list'  => getFYList($db),
    default        => exit(json_encode(['status' => 'error', 'message' => 'Invalid action.'])),
};

function respond(string $status, string $message, array $extra = []): void
{
    exit(json_encode(array_merge(['status' => $status, 'message' => $message], $extra)));
}

// ── Finance Year dropdown ─────────────────────────────────────
function getFYList(PDO $db): void
{
    $stmt = $db->query(
        "SELECT id, finance_year FROM mst_financial_year
          WHERE active = 1 ORDER BY finance_year DESC"
    );
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── List ──────────────────────────────────────────────────────
function listHeads(PDO $db): void
{
    $active   = isset($_GET['trash']) && $_GET['trash'] === '1' ? 0 : 1;
    $fyId     = isset($_GET['fy_id']) && (int)$_GET['fy_id'] > 0
                    ? (int)$_GET['fy_id'] : null;

    $sql = "SELECT
                e.id,
                e.expense_head,
                e.financial_year_id,
                e.expense_group_id,
                e.active,
                f.finance_year,
                CONCAT(COALESCE(pg.group_name,''), CASE WHEN pg.id IS NOT NULL AND g.id IS NOT NULL THEN ' → ' ELSE '' END, COALESCE(g.group_name,'')) AS group_name
            FROM mst_expense_head e
            JOIN mst_financial_year f ON f.id = e.financial_year_id
            LEFT JOIN mst_expense_group g  ON g.id  = e.expense_group_id
            LEFT JOIN mst_expense_group pg ON pg.id = g.parent_id
            WHERE e.active = :active";

    $params = [':active' => $active];

    if ($fyId !== null) {
        $sql .= " AND e.financial_year_id = :fy_id";
        $params[':fy_id'] = $fyId;
    }

    $sql .= " ORDER BY f.finance_year DESC, e.expense_head ASC";

    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── Get single ────────────────────────────────────────────────
function getHead(PDO $db): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare(
        "SELECT id, financial_year_id, expense_group_id, expense_head FROM mst_expense_head WHERE id = ?"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    if (!$row) { respond('error', 'Record not found.'); }
    exit(json_encode(['status' => 'success', 'data' => $row]));
}

// ── Save (Insert / Update) ────────────────────────────────────
function saveHead(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id           = (int)($_POST['id']                  ?? 0);
    $fyId         = (int)($_POST['financial_year_id']   ?? 0);
    $expenseHead  = trim($_POST['expense_head']          ?? '');
    $groupId      = isset($_POST['expense_group_id']) && (int)$_POST['expense_group_id'] > 0
                      ? (int)$_POST['expense_group_id'] : null;

    $errors = [];
    if ($fyId < 1)              { $errors['financial_year_id'] = 'Please select a financial year.'; }
    if ($expenseHead === '')     { $errors['expense_head']      = 'Expense head is required.'; }
    elseif (mb_strlen($expenseHead) > 255) { $errors['expense_head'] = 'Max 255 characters.'; }

    if (!empty($errors)) {
        exit(json_encode(['status' => 'validation', 'errors' => $errors]));
    }

    // Verify financial year exists & active
    $chk = $db->prepare("SELECT id FROM mst_financial_year WHERE id = ? AND active = 1");
    $chk->execute([$fyId]);
    if (!$chk->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'financial_year_id' => 'Selected financial year is inactive or does not exist.',
        ]]));
    }

    // Duplicate check within same FY
    $dup = $db->prepare(
        "SELECT id FROM mst_expense_head
          WHERE expense_head = ? AND financial_year_id = ? AND id != ?"
    );
    $dup->execute([$expenseHead, $fyId, $id]);
    if ($dup->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'expense_head' => 'This expense head already exists for the selected financial year.',
        ]]));
    }

    if ($id > 0) {
        $stmt = $db->prepare(
            "UPDATE mst_expense_head
                SET financial_year_id = ?, expense_group_id = ?, expense_head = ?
              WHERE id = ?"
        );
        $stmt->execute([$fyId, $groupId, $expenseHead, $id]);
        EventLogger::log('audit', 'Updated Expense Head', 'expense_head',
            "Updated: {$expenseHead} (ID:{$id})");
        respond('success', 'Expense head updated successfully.');
    } else {
        $stmt = $db->prepare(
            "INSERT INTO mst_expense_head (financial_year_id, expense_group_id, expense_head)
             VALUES (?, ?, ?)"
        );
        $stmt->execute([$fyId, $groupId, $expenseHead]);
        $newId = (int)$db->lastInsertId();
        EventLogger::log('activity', 'Created Expense Head', 'expense_head',
            "Added: {$expenseHead}");
        respond('success', 'Expense head added successfully.', ['new_id' => $newId]);
    }
}

// ── Soft Delete ───────────────────────────────────────────────
function softDeleteHead(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare("UPDATE mst_expense_head SET active = 0 WHERE id = ?");
    $stmt->execute([$id]);
    EventLogger::log('audit', 'Archived Expense Head', 'expense_head',
        "Archived expense head ID:{$id}", 'warning');
    respond('success', 'Expense head archived successfully.');
}

// ── Restore ───────────────────────────────────────────────────
function restoreHead(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    $stmt = $db->prepare("UPDATE mst_expense_head SET active = 1 WHERE id = ?");
    $stmt->execute([$id]);
    EventLogger::log('audit', 'Restored Expense Head', 'expense_head',
        "Restored expense head ID:{$id}");
    respond('success', 'Expense head restored successfully.');
}
