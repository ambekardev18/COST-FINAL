<?php
declare(strict_types=1);
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/security.php';

$pageTitle   = $pageTitle   ?? APP_NAME;
$currentPage = $currentPage ?? 'dashboard';
$base        = APP_BASE;
$userName    = htmlspecialchars($_SESSION['user_name'] ?? 'Admin');
$avatarUrl   = 'https://ui-avatars.com/api/?name=' . urlencode($_SESSION['user_name'] ?? 'Admin')
             . '&background=27272A&color=ffffff&rounded=true&bold=true&size=80';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($pageTitle) ?> — <?= APP_NAME ?></title>

    <!-- Bootstrap 5 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <!-- Bootstrap Icons (used by module page content) -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Font Awesome 6 Free -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- DataTables -->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/dataTables.bootstrap5.min.css">
    <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.5.0/css/responsive.bootstrap5.min.css">
    <!-- SweetAlert2 -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/sweetalert2@11/dist/sweetalert2.min.css">
    <!-- Critical layout CSS — inlined so the shell always renders correctly -->
    <style>
        :root { --sb-w:280px; --sb-w-col:68px; --nav-h:60px; }
        /* Navbar */
        .erp-navbar { position:fixed; top:0; right:0; left:0; height:var(--nav-h); z-index:1050; display:flex; align-items:center; background:#fff; border-bottom:1px solid #E5E7EB; box-shadow:0 1px 2px rgba(0,0,0,.04); }
        .erp-navbar-inner { width:100%; padding:0 20px 0 16px; display:flex; align-items:center; justify-content:space-between; gap:12px; }
        .erp-navbar-left  { display:flex; align-items:center; gap:12px; min-width:0; }
        .erp-navbar-right { display:flex; align-items:center; gap:6px; flex-shrink:0; }
        /* Wrapper */
        .erp-wrapper { display:flex; padding-top:var(--nav-h); min-height:100vh; }
        /* Sidebar */
        .sb { position:fixed; top:var(--nav-h); left:0; width:var(--sb-w); height:calc(100vh - var(--nav-h)); background:#27272A; border-right:1px solid #27272A; display:flex; flex-direction:column; z-index:1040; overflow:hidden; transition:width .25s cubic-bezier(.4,0,.2,1); }
        .sb.collapsed { width:var(--sb-w-col); }
        .sb-brand { flex-shrink:0; padding:22px 16px 18px; border-bottom:1px solid rgba(255,255,255,0.05); display:flex; flex-direction:column; align-items:center; overflow:hidden; }
        .sb-nav  { flex:1; overflow-y:auto; overflow-x:hidden; padding:10px; display:flex; flex-direction:column; gap:2px; }
        .sb-item { display:flex; align-items:center; border-radius:7px; text-decoration:none; white-space:nowrap; font-size:13.5px; font-weight:500; color:#A1A1AA; }
        .sb-ic   { flex-shrink:0; width:44px; height:40px; display:flex; align-items:center; justify-content:center; font-size:15px; color:#71717A; }
        .sb-tx   { flex:1; min-width:0; padding:10px 12px 10px 0; overflow:hidden; text-overflow:ellipsis; }
        .sb-footer { flex-shrink:0; display:flex; align-items:center; gap:10px; padding:12px 14px; border-top:1px solid #18181B; background:#18181B; overflow:hidden; }
        .sb-user-info { flex:1; min-width:0; display:flex; flex-direction:column; gap:2px; overflow:hidden; }
        /* Content */
        .erp-content { flex:1; min-width:0; margin-left:var(--sb-w); padding:24px 28px; min-height:calc(100vh - var(--nav-h)); background:#F8FAFC; transition:margin-left .25s cubic-bezier(.4,0,.2,1); }
        .erp-content.expanded { margin-left:var(--sb-w-col); }
        /* Mobile backdrop */
        .erp-sidebar-backdrop { display:none; position:fixed; top:0; right:0; bottom:0; left:0; background:rgba(15,23,42,.45); z-index:1039; }
        .erp-sidebar-backdrop.active { display:block; }
        /* Responsive */
        @media (max-width:991.98px) {
            .sb { left:calc(-1 * var(--sb-w)); width:var(--sb-w) !important; transition:left .25s cubic-bezier(.4,0,.2,1); }
            .sb.mobile-open { left:0; box-shadow:4px 0 30px rgba(0,0,0,.12); }
            .erp-content { margin-left:0 !important; }
        }
        @media (max-width:575.98px) { .erp-content { padding:14px 12px; } }
    </style>
    <!-- Custom styles — served via PHP to guarantee delivery -->
    <style><?php include ROOT_PATH . '/assets/css/style.css'; ?></style>
</head>
<body>

<!-- ═══════════════════════════════════════════════════════════
     TOP NAVBAR — white, sticky, 60px
     Logo lives ONLY in the sidebar. Navbar shows text brand only.
     ═══════════════════════════════════════════════════════════ -->
<header class="erp-navbar" id="erpNavbar">
    <div class="erp-navbar-inner">

        <!-- Left: toggle + text brand (no logo image here) -->
        <div class="erp-navbar-left">
            <button class="erp-toggle-btn" id="sidebarToggle"
                    aria-label="Toggle sidebar" title="Toggle sidebar">
                <i class="fa-solid fa-bars"></i>
            </button>

            <a href="<?= $base ?>/dashboard.php" class="erp-navbar-brand">
                <span class="erp-navbar-brand-icon">
                    <i class="fa-solid fa-graduation-cap"></i>
                </span>
                <div class="erp-navbar-brand-text">
                    <span class="erp-navbar-title">NUV Cost Management</span>
                </div>
            </a>
        </div>

        <!-- Right: date · bell · user · sign-out -->
        <div class="erp-navbar-right">

            <div class="erp-meta-chip d-none d-lg-flex">
                <i class="fa-regular fa-calendar"></i>
                <span><?= date('d M Y') ?></span>
            </div>

            <span class="erp-vr d-none d-lg-block"></span>

            <button class="erp-icon-btn" title="Notifications" type="button">
                <i class="fa-regular fa-bell"></i>
            </button>

            <span class="erp-vr"></span>

            <div class="dropdown">
                <div class="erp-user-widget" data-bs-toggle="dropdown" aria-expanded="false" style="cursor: pointer;">
                    <img src="<?= $avatarUrl ?>"
                         alt="<?= $userName ?>"
                         class="erp-user-avatar">
                    <div class="erp-user-meta d-none d-lg-block">
                        <span class="erp-user-name"><?= $userName ?></span>
                        <span class="erp-user-role"><?= htmlspecialchars(ucfirst($_SESSION['user_role'] ?? 'Administrator')) ?></span>
                    </div>
                    <i class="fa-solid fa-chevron-down erp-user-caret d-none d-lg-block"></i>
                </div>
                <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 mt-2">
                    <li><a class="dropdown-item" href="<?= $base ?>/profile.php"><i class="fa-regular fa-user me-2"></i>My Profile</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><a class="dropdown-item text-danger" href="<?= $base ?>/logout.php"><i class="fa-solid fa-right-from-bracket me-2"></i>Sign Out</a></li>
                </ul>
            </div>

            <a href="<?= $base ?>/logout.php" class="erp-signout-btn" title="Sign Out">
                <i class="fa-solid fa-right-from-bracket"></i>
                <span class="d-none d-sm-inline">Sign Out</span>
            </a>

        </div>
    </div>
</header>

<!-- Mobile backdrop -->
<div class="erp-sidebar-backdrop" id="sidebarBackdrop"></div>

<!-- ═══════════════════════════════════════════════════════════
     LAYOUT WRAPPER
     ═══════════════════════════════════════════════════════════ -->
<div class="erp-wrapper" id="erpWrapper">
    <?php require_once ROOT_PATH . '/includes/sidebar.php'; ?>
    <main class="erp-content" id="erpContent">
