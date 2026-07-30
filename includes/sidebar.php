<?php
declare(strict_types=1);
$base        = defined('APP_BASE') ? APP_BASE : '';
$currentPage = $currentPage ?? 'dashboard';
$userName    = htmlspecialchars($_SESSION['user_name'] ?? 'Admin');
$avatarUrl   = 'https://ui-avatars.com/api/?name=' . urlencode($_SESSION['user_name'] ?? 'Admin')
             . '&background=ffffff&color=27272a&rounded=true&bold=true&size=80';

/**
 * Return active class when $key matches current page.
 */
function sbActive(string $key, string $current): string {
    return $key === $current ? ' active' : '';
}
?>

<aside class="sb" id="erpSidebar" role="navigation" aria-label="Main navigation">

    <!-- ══ Logo / Brand ═══════════════════════════════════════ -->
    <div class="sb-brand">
        <div class="sb-logo-wrap" id="sbLogoWrap">
            <img src="<?= $base ?>/assets/images/logo.png"
                 alt="University Logo"
                 class="sb-logo"
                 onerror="this.parentElement.innerHTML='<i class=\'fa-solid fa-graduation-cap\' style=\'font-size:26px;color:#27272a\'></i>'">
        </div>
        <p class="sb-uni-name">Navrachana University</p>
        <p class="sb-sys-name">Cost Management System</p>
    </div>

    <!-- ══ Navigation ═════════════════════════════════════════ -->
    <nav class="sb-nav" id="sbNav">

        <a href="<?= $base ?>/dashboard.php"
           class="sb-item<?= sbActive('dashboard',$currentPage) ?>"
           data-sb-tip="Dashboard">
            <span class="sb-ic"><i class="fa-solid fa-gauge-high"></i></span>
            <span class="sb-tx">Dashboard</span>
        </a>

        <a href="<?= $base ?>/modules/admission_year/index.php"
           class="sb-item<?= sbActive('admission_year',$currentPage) ?>"
           data-sb-tip="Batch Year">
            <span class="sb-ic"><i class="fa-solid fa-calendar-days"></i></span>
            <span class="sb-tx">Batch Year</span>
        </a>

        <a href="<?= $base ?>/modules/finance_year/index.php"
           class="sb-item<?= sbActive('finance_year',$currentPage) ?>"
           data-sb-tip="Finance Year">
            <span class="sb-ic"><i class="fa-solid fa-coins"></i></span>
            <span class="sb-tx">Finance Year</span>
        </a>

        <a href="<?= $base ?>/modules/school/index.php"
           class="sb-item<?= sbActive('school',$currentPage) ?>"
           data-sb-tip="Schools">
            <span class="sb-ic"><i class="fa-solid fa-school"></i></span>
            <span class="sb-tx">Schools</span>
        </a>

        <a href="<?= $base ?>/modules/program/index.php"
           class="sb-item<?= sbActive('program',$currentPage) ?>"
           data-sb-tip="Programs">
            <span class="sb-ic"><i class="fa-solid fa-graduation-cap"></i></span>
            <span class="sb-tx">Programs</span>
        </a>

        <a href="<?= $base ?>/modules/program_batch/index.php"
           class="sb-item<?= sbActive('program_batch',$currentPage) ?>"
           data-sb-tip="Program Batch">
            <span class="sb-ic"><i class="fa-solid fa-people-group"></i></span>
            <span class="sb-tx">Program Batch</span>
        </a>

        <a href="<?= $base ?>/modules/expense_head/index.php"
           class="sb-item<?= sbActive('expense_head',$currentPage) ?>"
           data-sb-tip="Expense Heads">
            <span class="sb-ic"><i class="fa-solid fa-tags"></i></span>
            <span class="sb-tx">Expense Heads</span>
        </a>

        <a href="<?= $base ?>/modules/expense_university/index.php"
           class="sb-item<?= sbActive('expense_university',$currentPage) ?>"
           data-sb-tip="University Expenses">
            <span class="sb-ic"><i class="fa-solid fa-university"></i></span>
            <span class="sb-tx">Univ. Expenses</span>
        </a>

        <a href="<?= $base ?>/modules/expense_school/index.php"
           class="sb-item<?= sbActive('expense_school',$currentPage) ?>"
           data-sb-tip="School Expenses">
            <span class="sb-ic"><i class="fa-solid fa-building-columns"></i></span>
            <span class="sb-tx">School Expenses</span>
        </a>

        <a href="<?= $base ?>/modules/expense_program/index.php"
           class="sb-item<?= sbActive('expense_program',$currentPage) ?>"
           data-sb-tip="Program Expenses">
            <span class="sb-ic"><i class="fa-solid fa-book-open"></i></span>
            <span class="sb-tx">Program Expenses</span>
        </a>

        <a href="<?= $base ?>/modules/area_bifurcation/index.php"
           class="sb-item<?= sbActive('area_bifurcation',$currentPage) ?>"
           data-sb-tip="Area Bifurcation">
            <span class="sb-ic"><i class="fa-solid fa-chart-pie"></i></span>
            <span class="sb-tx">Area Bifurcation</span>
        </a>

        <a href="<?= $base ?>/modules/report_per_student/index.php"
           class="sb-item<?= sbActive('report_per_student',$currentPage) ?>"
           data-sb-tip="Per Student Cost">
            <span class="sb-ic"><i class="fa-solid fa-chart-pie"></i></span>
            <span class="sb-tx">Per Student Cost</span>
        </a>

        <a href="<?= $base ?>/modules/logs/index.php"
           class="sb-item<?= sbActive('logs',$currentPage) ?>"
           data-sb-tip="System Logs">
            <span class="sb-ic"><i class="fa-solid fa-clock-rotate-left"></i></span>
            <span class="sb-tx">System Logs</span>
        </a>

        <a href="<?= $base ?>/modules/backup/index.php"
           class="sb-item<?= sbActive('backup',$currentPage) ?>"
           data-sb-tip="Backup">
            <span class="sb-ic"><i class="fa-solid fa-database"></i></span>
            <span class="sb-tx">Backup</span>
        </a>

    </nav>

    <!-- ══ User footer ════════════════════════════════════════ -->
    <div class="sb-footer">
        <img src="<?= $avatarUrl ?>" alt="<?= $userName ?>" class="sb-user-av">
        <div class="sb-user-info">
            <span class="sb-user-name"><?= $userName ?></span>
            <span class="sb-user-sub">
                <span class="sb-online-dot"></span><?= htmlspecialchars(ucfirst($_SESSION['user_role'] ?? 'Administrator')) ?>
            </span>
        </div>
        <a href="<?= $base ?>/logout.php" class="sb-logout" title="Sign Out">
            <i class="fa-solid fa-right-from-bracket"></i>
        </a>
    </div>

</aside>
