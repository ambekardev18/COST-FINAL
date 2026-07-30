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
        'list'         => listGroups($db),
        'get'          => getGroup($db),
        'save'         => saveGroup($db),
        'delete'       => deleteGroup($db),
        'get_tree'     => getTree($db),
        default        => exit(json_encode(['status' => 'error', 'message' => 'Invalid action.'])),
    };
} catch (Throwable $e) {
    exit(json_encode(['status' => 'error', 'message' => 'Server error: ' . $e->getMessage()]));
}

function respond(string $status, string $message, array $extra = []): void
{
    exit(json_encode(array_merge(['status' => $status, 'message' => $message], $extra)));
}

// ── List all groups (flat, with parent name) ──────────────────
function listGroups(PDO $db): void
{
    $stmt = $db->query(
        "SELECT g.id, g.group_name, g.parent_id, g.active,
                p.group_name AS parent_name
           FROM mst_expense_group g
           LEFT JOIN mst_expense_group p ON p.id = g.parent_id
          ORDER BY COALESCE(g.parent_id, g.id), g.parent_id IS NOT NULL, g.group_name ASC"
    );
    exit(json_encode(['status' => 'success', 'data' => $stmt->fetchAll()]));
}

// ── Get single ────────────────────────────────────────────────
function getGroup(PDO $db): void
{
    $id = (int)($_GET['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }
    $stmt = $db->prepare(
        "SELECT id, group_name, parent_id, active FROM mst_expense_group WHERE id = ?"
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) { respond('error', 'Record not found.'); }
    exit(json_encode(['status' => 'success', 'data' => $row]));
}

// ── Flat tree for dropdowns (indented) ───────────────────────
function getTree(PDO $db): void
{
    $stmt = $db->query(
        "SELECT id, group_name, parent_id FROM mst_expense_group WHERE active = 1 ORDER BY group_name ASC"
    );
    $all = $stmt->fetchAll();

    // Build parent → children map
    $children = [];
    $roots    = [];
    foreach ($all as $r) {
        if ($r['parent_id'] === null) {
            $roots[] = $r;
        } else {
            $children[(int)$r['parent_id']][] = $r;
        }
    }

    $tree = [];
    foreach ($roots as $root) {
        $tree[] = ['id' => $root['id'], 'label' => $root['group_name'], 'depth' => 0];
        foreach ($children[(int)$root['id']] ?? [] as $child) {
            $tree[] = ['id' => $child['id'], 'label' => $child['group_name'], 'depth' => 1];
        }
    }

    exit(json_encode(['status' => 'success', 'data' => $tree]));
}

// ── Save ──────────────────────────────────────────────────────
function saveGroup(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }

    $id        = (int)($_POST['id']         ?? 0);
    $name      = trim($_POST['group_name']  ?? '');
    $parentId  = isset($_POST['parent_id']) && (int)$_POST['parent_id'] > 0
                   ? (int)$_POST['parent_id'] : null;

    $errors = [];
    if ($name === '')              { $errors['group_name'] = 'Group name is required.'; }
    elseif (mb_strlen($name) > 255) { $errors['group_name'] = 'Max 255 characters.'; }

    // Prevent a group from being its own parent or a child becoming its own ancestor
    if ($parentId !== null && $id > 0 && $parentId === $id) {
        $errors['parent_id'] = 'A group cannot be its own parent.';
    }

    if (!empty($errors)) {
        exit(json_encode(['status' => 'validation', 'errors' => $errors]));
    }

    // Verify parent exists if given
    if ($parentId !== null) {
        $chk = $db->prepare("SELECT id, parent_id FROM mst_expense_group WHERE id = ? AND active = 1");
        $chk->execute([$parentId]);
        $par = $chk->fetch();
        if (!$par) {
            exit(json_encode(['status' => 'validation', 'errors' => [
                'parent_id' => 'Selected parent group does not exist.',
            ]]));
        }
        // Only allow one level of nesting — parent itself must be a root
        if ($par['parent_id'] !== null) {
            exit(json_encode(['status' => 'validation', 'errors' => [
                'parent_id' => 'Only one level of nesting is allowed (cannot nest under a sub-group).',
            ]]));
        }
    }

    // Duplicate name check (within same parent level)
    $dup = $db->prepare(
        "SELECT id FROM mst_expense_group
          WHERE group_name = ? AND (parent_id <=> ?) AND id != ?"
    );
    $dup->execute([$name, $parentId, $id]);
    if ($dup->fetch()) {
        exit(json_encode(['status' => 'validation', 'errors' => [
            'group_name' => 'A group with this name already exists at the same level.',
        ]]));
    }

    if ($id > 0) {
        // If changing from parent to child or vice-versa, check no sub-groups exist
        if ($parentId !== null) {
            $subChk = $db->prepare("SELECT COUNT(*) FROM mst_expense_group WHERE parent_id = ?");
            $subChk->execute([$id]);
            if ((int)$subChk->fetchColumn() > 0) {
                exit(json_encode(['status' => 'validation', 'errors' => [
                    'parent_id' => 'Cannot make a parent group into a sub-group while it has children.',
                ]]));
            }
        }
        $stmt = $db->prepare(
            "UPDATE mst_expense_group SET group_name = ?, parent_id = ? WHERE id = ?"
        );
        $stmt->execute([$name, $parentId, $id]);
        EventLogger::log('audit', 'Updated Expense Group', 'expense_group', "Updated: {$name} (ID:{$id})");
        respond('success', 'Expense group updated successfully.');
    } else {
        $stmt = $db->prepare(
            "INSERT INTO mst_expense_group (group_name, parent_id) VALUES (?, ?)"
        );
        $stmt->execute([$name, $parentId]);
        EventLogger::log('activity', 'Created Expense Group', 'expense_group', "Added: {$name}");
        respond('success', 'Expense group added successfully.', ['new_id' => (int)$db->lastInsertId()]);
    }
}

// ── Soft delete ───────────────────────────────────────────────
function deleteGroup(PDO $db): void
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') { respond('error', 'POST required.'); }
    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { respond('error', 'Invalid ID.'); }

    // Prevent delete if child groups exist
    $chk = $db->prepare("SELECT COUNT(*) FROM mst_expense_group WHERE parent_id = ? AND active = 1");
    $chk->execute([$id]);
    if ((int)$chk->fetchColumn() > 0) {
        respond('error', 'Cannot delete a group that has sub-groups. Delete sub-groups first.');
    }

    $stmt = $db->prepare("UPDATE mst_expense_group SET active = 0 WHERE id = ?");
    $stmt->execute([$id]);
    EventLogger::log('audit', 'Deleted Expense Group', 'expense_group', "Deleted ID:{$id}", 'warning');
    respond('success', 'Expense group deleted successfully.');
}
