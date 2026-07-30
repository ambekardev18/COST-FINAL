<?php
declare(strict_types=1);

define('ROOT_PATH', __DIR__);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
if (session_status() === PHP_SESSION_NONE) session_start();
if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$pageTitle   = 'My Profile';
$currentPage = 'profile';

$db = Database::getConnection();
$userId = $_SESSION['user_id'];

// Handle password change
$successMsg = '';
$errorMsg   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'change_password') {
    $currentPassword = $_POST['current_password'] ?? '';
    $newPassword     = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (empty($currentPassword) || empty($newPassword) || empty($confirmPassword)) {
        $errorMsg = "All fields are required.";
    } elseif ($newPassword !== $confirmPassword) {
        $errorMsg = "New passwords do not match.";
    } else {
        $stmtCheck = $db->prepare("SELECT id FROM mst_users WHERE id = ? AND password = SHA2(?, 256)");
        $stmtCheck->execute([$userId, $currentPassword]);
        
        if (!$stmtCheck->fetch()) {
            $errorMsg = "Current password is incorrect.";
        } else {
            $stmtUpdate = $db->prepare("UPDATE mst_users SET password = SHA2(?, 256) WHERE id = ?");
            $stmtUpdate->execute([$newPassword, $userId]);
            $successMsg = "Password updated successfully.";
            
            // Log this activity if logger is available
            if (class_exists('EventLogger')) {
                EventLogger::log('security', 'Password Changed', null, "User {$_SESSION['user_email']} changed their password.");
            }
        }
    }
}

$stmt = $db->prepare("SELECT name, email, role FROM mst_users WHERE id = ?");
$stmt->execute([$userId]);
$user = $stmt->fetch();

require_once ROOT_PATH . '/includes/header.php';
?>

<div class="page-header">
    <div>
        <h4 class="page-title"><i class="bi bi-person-circle text-primary me-2"></i>My Profile</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Profile</li>
            </ol>
        </nav>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body text-center pt-5">
                <img src="<?= $avatarUrl ?>" alt="<?= htmlspecialchars($user['name']) ?>" class="rounded-circle mb-3 border border-3 border-light shadow-sm" style="width: 120px; height: 120px;">
                <h4 class="mb-1"><?= htmlspecialchars($user['name']) ?></h4>
                <p class="text-muted mb-3"><?= htmlspecialchars($user['email']) ?></p>
                <span class="badge bg-primary px-3 py-2 rounded-pill"><?= htmlspecialchars(ucfirst($user['role'] ?? 'Administrator')) ?></span>
            </div>
        </div>
    </div>
    
    <div class="col-lg-8">
        <div class="card shadow-sm border-0 h-100">
            <div class="card-body p-4">
                <h5 class="card-title mb-4">Change Password</h5>
                
                <?php if ($successMsg): ?>
                    <div class="alert alert-success py-2"><i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($successMsg) ?></div>
                <?php endif; ?>
                <?php if ($errorMsg): ?>
                    <div class="alert alert-danger py-2"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($errorMsg) ?></div>
                <?php endif; ?>

                <form method="POST" action="">
                    <input type="hidden" name="action" value="change_password">
                    <div class="mb-3">
                        <label class="form-label">Current Password</label>
                        <input type="password" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">New Password</label>
                        <input type="password" name="new_password" class="form-control" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label">Confirm New Password</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-shield-lock me-2"></i>Update Password</button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once ROOT_PATH . '/includes/footer.php'; ?>