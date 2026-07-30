<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Backup';
$currentPage = 'backup';
$base        = APP_BASE;
$backupDir   = ROOT_PATH . '/storage/backups';

if (!is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}

function sqlValue(PDO $db, mixed $value): string
{
    if ($value === null) {
        return 'NULL';
    }
    return $db->quote((string)$value);
}

function createDatabaseBackup(PDO $db, string $backupDir): string
{
    $fileName = DB_NAME . '_backup_' . date('Y-m-d_H-i-s') . '.sql';
    $path = $backupDir . '/' . $fileName;
    $fh = fopen($path, 'wb');
    if ($fh === false) {
        throw new RuntimeException('Unable to create backup file.');
    }

    fwrite($fh, "-- Database backup\n");
    fwrite($fh, "-- Database: `" . DB_NAME . "`\n");
    fwrite($fh, "-- Created: " . date('Y-m-d H:i:s') . "\n\n");
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n");
    fwrite($fh, "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

    $tables = $db->query('SHOW FULL TABLES WHERE Table_type = "BASE TABLE"')->fetchAll(PDO::FETCH_NUM);

    foreach ($tables as $tableRow) {
        $table = $tableRow[0];
        $quotedTable = '`' . str_replace('`', '``', $table) . '`';

        $createStmt = $db->query('SHOW CREATE TABLE ' . $quotedTable)->fetch(PDO::FETCH_ASSOC);
        $createSql = $createStmt['Create Table'] ?? array_values($createStmt)[1] ?? '';

        fwrite($fh, "\n-- --------------------------------------------------------\n");
        fwrite($fh, "-- Table structure for {$quotedTable}\n\n");
        fwrite($fh, "DROP TABLE IF EXISTS {$quotedTable};\n");
        fwrite($fh, $createSql . ";\n\n");
        fwrite($fh, "-- Data for {$quotedTable}\n\n");

        $rows = $db->query('SELECT * FROM ' . $quotedTable)->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $columns = array_map(
                fn($column) => '`' . str_replace('`', '``', (string)$column) . '`',
                array_keys($row)
            );
            $values = array_map(fn($value) => sqlValue($db, $value), array_values($row));
            fwrite($fh, "INSERT INTO {$quotedTable} (" . implode(', ', $columns) . ") VALUES (" . implode(', ', $values) . ");\n");
        }
        fwrite($fh, "\n");
    }

    fwrite($fh, "SET FOREIGN_KEY_CHECKS=1;\n");
    fclose($fh);

    return $fileName;
}

function backupFiles(string $backupDir): array
{
    $files = glob($backupDir . '/*.sql') ?: [];
    usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a));
    return $files;
}

$message = null;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_backup') {
    try {
        $createdFile = createDatabaseBackup(Database::getConnection(), $backupDir);
        $message = 'Backup created: ' . $createdFile;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}

if (isset($_GET['download'])) {
    $requested = basename((string)$_GET['download']);
    $path = $backupDir . '/' . $requested;
    if (is_file($path) && str_ends_with($requested, '.sql')) {
        header('Content-Type: application/sql');
        header('Content-Disposition: attachment; filename="' . $requested . '"');
        header('Content-Length: ' . filesize($path));
        readfile($path);
        exit;
    }
    http_response_code(404);
    exit('Backup file not found.');
}

require_once ROOT_PATH . '/includes/header.php';
$files = backupFiles($backupDir);
?>

<div class="page-header">
    <div>
        <h4 class="page-title"><i class="bi bi-database-down text-primary me-2"></i>Daily Backup</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Backup</li>
            </ol>
        </nav>
    </div>
    <form method="post" class="m-0">
        <input type="hidden" name="action" value="create_backup">
        <button type="submit" class="btn btn-primary btn-sm">
            <i class="bi bi-download me-1"></i>Create Backup
        </button>
    </form>
</div>

<?php if ($message): ?>
<div class="alert alert-success py-2"><i class="bi bi-check-circle me-1"></i><?= htmlspecialchars($message) ?></div>
<?php endif; ?>
<?php if ($error): ?>
<div class="alert alert-danger py-2"><i class="bi bi-exclamation-triangle me-1"></i><?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="dt-card">
    <div class="dt-toolbar">
        <div class="dt-title">
            <i class="bi bi-archive text-primary"></i>
            <span>Backup Files</span>
        </div>
        <a class="btn btn-outline-secondary btn-sm" href="<?= $base ?>/modules/backup/index.php">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </a>
    </div>
    <div class="p-3">
        <div class="table-responsive">
            <table class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th width="60">#</th>
                        <th>File Name</th>
                        <th>Created</th>
                        <th class="text-end">Size</th>
                        <th class="text-center" width="120">Action</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!$files): ?>
                    <tr><td colspan="5" class="text-center text-muted py-4">No backups created yet.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($files as $index => $file): ?>
                    <?php $name = basename($file); ?>
                    <tr>
                        <td class="text-muted"><?= $index + 1 ?></td>
                        <td><i class="bi bi-filetype-sql text-primary me-1"></i><?= htmlspecialchars($name) ?></td>
                        <td><?= date('d M Y, h:i A', filemtime($file)) ?></td>
                        <td class="text-end"><?= number_format(filesize($file) / 1024, 2) ?> KB</td>
                        <td class="text-center">
                            <a class="btn btn-action btn-outline-primary" href="?download=<?= urlencode($name) ?>" title="Download">
                                <i class="bi bi-download"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>
