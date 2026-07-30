<?php
declare(strict_types=1);

define('ROOT_PATH', __DIR__);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/logger.php';
require_once ROOT_PATH . '/config/security.php';

session_start();

// Already logged in → go to dashboard
if (!empty($_SESSION['user_id'])) {
    header('Location: ' . APP_BASE . '/dashboard.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = trim($_POST['password'] ?? '');
    $clientIp = $_SERVER['HTTP_CLIENT_IP'] ?? $_SERVER['HTTP_X_FORWARDED_FOR'] ?? $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $clientIp = explode(',', $clientIp)[0];
    
    $db = Database::getConnection();

    // 1. Brute-Force Check: Block if >= 5 failed attempts in the last 15 minutes
    $cntStmt = $db->prepare("SELECT COUNT(*) FROM event_logs WHERE log_type='security' AND action='Login Failed' AND ip_address=? AND created_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)");
    $cntStmt->execute([$clientIp]);
    $recentFails = (int)$cntStmt->fetchColumn();

    if ($recentFails >= 5) {
        $error = 'Too many failed attempts. Please try again in 15 minutes.';
    } elseif ($email === '' || $password === '') {
        $error = 'Please enter both email and password.';
    } else {
        $stmt = $db->prepare(
            "SELECT id, name, email, role
               FROM mst_users
              WHERE email = ? AND password = SHA2(?, 256) AND active = 1"
        );
        $stmt->execute([$email, $password]);
        $user = $stmt->fetch();

        if ($user) {
            session_regenerate_id(true);
            $_SESSION['user_id']    = $user['id'];
            $_SESSION['user_name']  = $user['name'];
            $_SESSION['user_email'] = $user['email'];
            $_SESSION['user_role']  = $user['role'];
            EventLogger::log('login', 'Login Success', null,
                "User {$user['email']} signed in successfully.", 'success');
            header('Location: ' . APP_BASE . '/dashboard.php');
            exit;
        } else {
            // Failed Login - increment recent fails for severity score
            $failScore = min(100, 50 + ($recentFails * 10));
            $failSev   = $failScore >= 80 ? 'critical' : ($failScore >= 60 ? 'high' : 'medium');
            EventLogger::log('security', 'Login Failed', null,
                "Failed login attempt for email: {$email}", 'failed', $failSev, $failScore);
            $error = 'Invalid email or password. Please try again.';
        }
    }
}

$base = APP_BASE;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign In — NUV Cost Management</title>

    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">

    <style>
        :root {
            --primary:     #27272A;
            --primary-dk:  #18181B;
            --accent:      #2563EB;
            --accent-hov:  #1D4ED8;
            --bg-color:    #F4F4F5;
        }

        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            min-height: 100vh;
            background: var(--bg-color);
            font-family: 'Segoe UI', system-ui, sans-serif;
            display: flex;
        }

        /* ── Split Layout ─────────────────────────────────────── */
        .login-wrapper {
            display: flex;
            width: 100%;
            min-height: 100vh;
        }

        /* Left Side: Brand Pane */
        .login-brand {
            flex: 1.2;
            background: linear-gradient(135deg, var(--primary-dk) 0%, var(--primary) 100%);
            position: relative;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 4rem;
            color: #ffffff;
        }

        /* Decorative background elements */
        .login-brand::before, .login-brand::after {
            content: '';
            position: absolute;
            border-radius: 50%;
            background: rgba(37, 99, 235, 0.15); /* Accent color glow */
            filter: blur(60px);
        }
        .login-brand::before { width: 400px; height: 400px; top: -100px; left: -100px; }
        .login-brand::after  { width: 500px; height: 500px; bottom: -150px; right: -100px; background: rgba(255,255,255,0.03); }

        .brand-content {
            position: relative;
            z-index: 10;
            max-width: 600px;
        }

        .brand-title {
            font-size: 3rem;
            font-weight: 800;
            letter-spacing: -0.03em;
            line-height: 1.1;
            margin-bottom: 1.5rem;
            background: linear-gradient(to right, #ffffff, #a1a1aa);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .brand-subtitle {
            font-size: 1.15rem;
            color: #a1a1aa;
            line-height: 1.6;
            margin-bottom: 3rem;
        }

        .brand-logo-large {
            height: 80px;
            width: auto;
            margin-bottom: 2rem;
            background: #ffffff;
            padding: 10px 15px;
            border-radius: 12px;
            box-shadow: 0 10px 25px rgba(0,0,0,0.2);
        }

        /* Right Side: Form Pane */
        .login-form-container {
            flex: 1;
            max-width: 550px;
            background: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: center;
            padding: 3rem 4rem;
            box-shadow: -20px 0 40px rgba(0,0,0,0.1);
            position: relative;
            z-index: 20;
        }

        .form-header {
            margin-bottom: 2.5rem;
        }

        .form-title {
            font-size: 1.75rem;
            font-weight: 700;
            color: var(--primary-dk);
            margin-bottom: 0.5rem;
            letter-spacing: -0.02em;
        }

        .form-subtitle {
            color: #71717A;
            font-size: 0.95rem;
        }

        /* ── Form fields ─────────────────────────────────────── */
        .form-label {
            font-size: 0.85rem;
            font-weight: 600;
            color: #3f3f46;
            margin-bottom: 0.4rem;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }

        .input-group {
            background: #f4f4f5;
            border-radius: 10px;
            border: 1px solid #e4e4e7;
            overflow: hidden;
            transition: all 0.2s ease;
        }

        .input-group:focus-within {
            border-color: var(--accent);
            box-shadow: 0 0 0 4px rgba(37,99,235,0.1);
            background: #ffffff;
        }

        .input-group-text {
            background: transparent;
            border: none;
            color: #a1a1aa;
            padding-left: 1rem;
        }

        .input-group:focus-within .input-group-text {
            color: var(--accent);
        }

        .form-control {
            border: none;
            background: transparent;
            padding: 0.75rem 1rem 0.75rem 0.5rem;
            font-size: 1rem;
            color: var(--primary-dk);
            box-shadow: none !important;
        }

        /* ── Sign In button ──────────────────────────────────── */
        .btn-signin {
            background: var(--accent);
            border: none;
            color: #fff;
            font-weight: 600;
            font-size: 1rem;
            padding: 0.85rem;
            border-radius: 10px;
            width: 100%;
            transition: all 0.2s ease;
            margin-top: 1rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-signin:hover {
            background: var(--accent-hov);
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(37,99,235,0.25);
        }

        .btn-signin:active {
            transform: translateY(0);
        }

        /* ── Password eye toggle ─────────────────────────────── */
        .btn-eye {
            background: transparent;
            border: none;
            color: #a1a1aa;
            cursor: pointer;
            padding: 0 1rem;
            transition: color .15s;
        }

        .btn-eye:hover { color: #3f3f46; }

        /* ── Error alert ─────────────────────────────────────── */
        .alert-login {
            background: #fef2f2;
            color: #b91c1c;
            border: 1px solid #fecaca;
            font-size: 0.9rem;
            border-radius: 10px;
            padding: 0.75rem 1rem;
            margin-bottom: 1.5rem;
            font-weight: 500;
        }

        /* ── SSO Buttons & Divider ───────────────────────────── */
        .login-divider {
            display: flex;
            align-items: center;
            text-align: center;
            margin: 1.5rem 0;
            color: #a1a1aa;
            font-size: 0.85rem;
        }
        .login-divider::before,
        .login-divider::after {
            content: '';
            flex: 1;
            border-bottom: 1px solid #e4e4e7;
        }
        .login-divider span { padding: 0 10px; }

        .btn-sso {
            display: flex; align-items: center; justify-content: center; gap: 10px;
            width: 100%; padding: 0.75rem;
            border-radius: 10px; font-size: 0.95rem; font-weight: 600;
            text-decoration: none; transition: all 0.2s ease;
            border: 1px solid #e4e4e7; background: #ffffff; color: #3f3f46;
        }
        .btn-sso:hover {
            background: #f4f4f5; border-color: #d4d4d8;
            transform: translateY(-1px); color: #27272A;
        }
        .btn-sso:active { transform: translateY(0); }
        .btn-sso svg { width: 20px; height: 20px; flex-shrink: 0; }

        /* ── Footer ──────────────────────────────────────────── */
        .login-footer {
            margin-top: auto;
            text-align: center;
            color: #a1a1aa;
            font-size: 0.8rem;
            padding-top: 3rem;
        }

        /* Mobile Responsive */
        @media (max-width: 991.98px) {
            .login-wrapper { flex-direction: column; }
            .login-brand { 
                flex: none; 
                padding: 3rem 2rem; 
                text-align: center;
                align-items: center;
            }
            .brand-title { font-size: 2rem; }
            .brand-subtitle { font-size: 1rem; margin-bottom: 0; }
            .login-form-container {
                max-width: 100%;
                padding: 2.5rem 1.5rem;
                box-shadow: none;
            }
            .form-header { text-align: center; }
        }
    </style>
</head>
<body>

    <div class="login-wrapper">
        
        <!-- Left Side: Brand -->
        <div class="login-brand">
            <div class="brand-content">
                <img src="<?= $base ?>/assets/images/logo.png" alt="NUV Logo" class="brand-logo-large" onerror="this.style.display='none'">
                <h1 class="brand-title">Enterprise Cost Management</h1>
                <p class="brand-subtitle">Streamline your financial tracking, monitor program expenses, and optimize university budgets with absolute precision.</p>
            </div>
        </div>

        <!-- Right Side: Form -->
        <div class="login-form-container">
            <div class="form-header">
                <h2 class="form-title">Welcome Back</h2>
                <p class="form-subtitle">Please sign in to access your dashboard.</p>
            </div>

                <?php if ($error !== ''): ?>
            <div class="alert-login d-flex align-items-center gap-2" role="alert">
                <i class="bi bi-exclamation-circle-fill flex-shrink-0"></i>
                <?= htmlspecialchars($error) ?>
            </div>
                <?php endif; ?>

                <form method="POST" action="" novalidate>
                <div class="mb-4">
                    <label for="email" class="form-label">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-envelope-fill"></i></span>
                        <input type="email" id="email" name="email" class="form-control"
                               placeholder="name@nuv.ac.in"
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                               required autofocus autocomplete="username">
                    </div>
                </div>

                <div class="mb-4">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="password" class="form-label mb-0">Password</label>
                        <a href="forgot-password.php" class="text-decoration-none small fw-semibold" style="color: var(--accent);">Forgot Password?</a>
                    </div>
                    <div class="input-group">
                        <span class="input-group-text"><i class="bi bi-lock-fill"></i></span>
                        <input type="password" id="password" name="password" class="form-control"
                               placeholder="••••••••••" required autocomplete="current-password">
                        <button type="button" class="btn-eye" id="togglePassword" tabindex="-1" aria-label="Show password">
                            <i class="bi bi-eye" id="eyeIcon"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn-signin" id="btnSubmit">
                    Sign In <i class="bi bi-arrow-right"></i>
                </button>
            </form>

            <div class="login-divider">
                <span>Or continue with</span>
            </div>
            <a href="sso-microsoft.php" class="btn-sso">
                <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 21 21"><path fill="#f25022" d="M1 1h9v9H1z"/><path fill="#00a4ef" d="M11 1h9v9h-9z"/><path fill="#7fba00" d="M1 11h9v9H1z"/><path fill="#ffb900" d="M11 11h9v9h-9z"/></svg>
                Microsoft
            </a>

            <div class="login-footer">
                &copy; <?= date('Y') ?> Navrachana University &mdash; All rights reserved.
            </div>
        </div>
    </div>

    <script>
        document.getElementById('togglePassword').addEventListener('click', function () {
            const pwd  = document.getElementById('password');
            const icon = document.getElementById('eyeIcon');
            if (pwd.type === 'password') {
                pwd.type = 'text';
                icon.className = 'bi bi-eye-slash';
            } else {
                pwd.type = 'password';
                icon.className = 'bi bi-eye';
            }
        });

        // Show loading state to prevent double submission
        document.querySelector('form').addEventListener('submit', function (e) {
            if (this.checkValidity()) {
                const btn = document.getElementById('btnSubmit');
                btn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Authenticating...';
                btn.classList.add('disabled');
            }
        });
    </script>

</body>
</html>
