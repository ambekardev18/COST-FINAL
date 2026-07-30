<?php
declare(strict_types=1);

define('ROOT_PATH', __DIR__);
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Dashboard';
$currentPage = 'dashboard';

// Helper function for currency formatting
function formatIndianCurrency($number) {
    $number = (float) $number;
    if ($number == 0) {
        return '0';
    }
    $crore = 10000000;
    $lakh  = 100000;

    if ($number >= $lakh) {
        if ($number >= $crore) {
            return number_format($number / $crore, 2) . ' Cr';
        } else {
            return number_format($number / $lakh, 2) . ' L';
        }
    }
    return number_format($number, 0);
}

// ── Statistics ───────────────────────────────────────────────
$db = Database::getConnection();

// Fetch Financial Years for the filter
$fyStmt = $db->query("SELECT id, finance_year FROM mst_financial_year WHERE active = 1 AND finance_year != '2027-28' ORDER BY finance_year DESC");
$fyList = $fyStmt->fetchAll(PDO::FETCH_ASSOC);

$selectedFyId  = isset($_GET['fy_id']) ? (int)$_GET['fy_id'] : 0;
if ($selectedFyId === 0 && !empty($fyList)) {
    $selectedFyId = (int)$fyList[0]['id'];
}
$fyWhereFilter = $selectedFyId > 0 ? " WHERE financial_year_id = " . $selectedFyId : "";
$fyAndFilter   = $selectedFyId > 0 ? " AND financial_year_id = " . $selectedFyId : "";
$fyAndPbFilter = $selectedFyId > 0 ? " AND pb.financial_year_id = " . $selectedFyId : "";

$stats = [];

// Total active schools
$stmt = $db->query("SELECT COUNT(*) FROM mst_school WHERE active = 1");
$stats['total_schools'] = (int)$stmt->fetchColumn();

// Total active programs
$stmt = $db->query("SELECT COUNT(*) FROM mst_program WHERE active = 1");
$stats['total_programs'] = (int)$stmt->fetchColumn();

// Total active students
$stmt = $db->query("SELECT SUM(student_count) FROM mst_program_batch WHERE active = 1" . $fyAndFilter);
$stats['total_students'] = (int)$stmt->fetchColumn();

// Expense Stats
$stmt = $db->query("SELECT SUM(amount) FROM trn_expense_university" . $fyWhereFilter);
$stats['univ_expense'] = (float)$stmt->fetchColumn();

$stmt = $db->query("SELECT SUM(amount) FROM trn_expense_school" . $fyWhereFilter);
$stats['school_expense'] = (float)$stmt->fetchColumn();

$stmt = $db->query("SELECT SUM(amount) FROM trn_expense_program" . $fyWhereFilter);
$stats['program_expense'] = (float)$stmt->fetchColumn();

// Total Income (standard fee × students per active batch)
$stmt = $db->query("SELECT SUM(fees * student_count) FROM mst_program_batch WHERE active = 1" . $fyAndFilter);
$stats['total_income'] = (float)$stmt->fetchColumn();

// Total Expenditure
$stats['total_expenditure'] = $stats['univ_expense'] + $stats['school_expense'] + $stats['program_expense'];


// Students by School for Pie Chart
$stmt = $db->query(
    "SELECT s.short_name, SUM(pb.student_count) as total
       FROM mst_school s
       JOIN mst_program p ON p.school_id = s.id AND p.active = 1
       JOIN mst_program_batch pb ON pb.program_id = p.id AND pb.active = 1 $fyAndPbFilter
      WHERE s.active = 1
      GROUP BY s.id
      HAVING total > 0"
);
$studentChartData = $stmt->fetchAll(PDO::FETCH_ASSOC);

require_once ROOT_PATH . '/includes/header.php';
?>

<!-- ── Page Content ────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title"><i class="bi bi-speedometer2 text-primary me-2"></i>Dashboard</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item active">Home</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-3 align-items-center flex-wrap">
        <form method="GET" action="dashboard.php" id="fyFilterForm" class="m-0">
            <select name="fy_id" class="form-select form-select-sm" onchange="document.getElementById('fyFilterForm').submit();" style="min-width:180px">
                <?php foreach ($fyList as $fy): ?>
                <option value="<?= $fy['id'] ?>" <?= $selectedFyId === (int)$fy['id'] ? 'selected' : '' ?>>
                    FY: <?= htmlspecialchars($fy['finance_year']) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </form>
        <div class="text-muted small d-none d-sm-block">
            <i class="bi bi-clock me-1"></i>Last updated: <?= date('d M Y, H:i') ?>
        </div>
    </div>
</div>

<!-- ── Stat Cards ────────────────────────────────────────────── -->
<div class="row g-3 mb-4">

    <!-- Total Schools -->
    <div class="col-sm-4">
        <a href="<?= APP_BASE ?>/modules/school/index.php" class="card stat-card h-100 text-decoration-none text-reset">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-primary bg-opacity-10">
                    <i class="bi bi-building text-primary"></i>
                </div>
                <div>
                    <div class="text-muted small">Total Schools</div>
                    <div class="fw-bold fs-3 lh-1"><?= $stats['total_schools'] ?></div>
                </div>
                <i class="bi bi-building stat-bg-shape text-primary"></i>
            </div>
        </a>
    </div>

    <!-- Total Programs -->
    <div class="col-sm-4">
        <a href="<?= APP_BASE ?>/modules/program/index.php" class="card stat-card h-100 text-decoration-none text-reset">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-success bg-opacity-10">
                    <i class="bi bi-journal-bookmark text-success"></i>
                </div>
                <div>
                    <div class="text-muted small">Total Programs</div>
                    <div class="fw-bold fs-3 lh-1"><?= $stats['total_programs'] ?></div>
                </div>
                <i class="bi bi-journal-bookmark stat-bg-shape text-success"></i>
            </div>
        </a>
    </div>

    <!-- Total Students -->
    <div class="col-sm-4">
        <a href="<?= APP_BASE ?>/modules/program_batch/index.php" class="card stat-card h-100 text-decoration-none text-reset">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-warning bg-opacity-10">
                    <i class="bi bi-people text-warning"></i>
                </div>
                <div>
                    <div class="text-muted small">Total Students</div>
                    <div class="fw-bold fs-3 lh-1"><?= $stats['total_students'] ?></div>
                    <div class="text-muted small mt-1">Enrolled across all active batches</div>
                </div>
                <i class="bi bi-people stat-bg-shape text-warning"></i>
            </div>
        </a>
    </div>
</div>

<!-- ── Income & Expenditure Summary ─────────────────────────────────── -->
<div class="row g-3 mb-4">

    <!-- Total Income -->
    <div class="col-sm-12 col-xl-6">
        <a href="<?= APP_BASE ?>/modules/program_batch/index.php" class="card stat-card h-100 text-decoration-none text-reset">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-success bg-opacity-10">
                    <i class="bi bi-arrow-down-circle text-success"></i>
                </div>
                <div>
                    <div class="text-muted small">Total Income</div>
                    <div class="fw-bold fs-3 lh-1">₹<?= formatIndianCurrency($stats['total_income']) ?></div>
                    <div class="text-muted small mt-1">Based on standard batch fee × students</div>
                </div>
                <i class="bi bi-arrow-down-circle stat-bg-shape text-success"></i>
            </div>
        </a>
    </div>

    <!-- Total Expenditure -->
    <div class="col-sm-12 col-xl-6">
        <a href="<?= APP_BASE ?>/modules/report_per_student/index.php" class="card stat-card h-100 text-decoration-none text-reset">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-danger bg-opacity-10">
                    <i class="bi bi-arrow-up-circle text-danger"></i>
                </div>
                <div>
                    <div class="text-muted small">Total Expenditure</div>
                    <div class="fw-bold fs-3 lh-1">₹<?= number_format($stats['total_expenditure'] / 10000000, 2) ?> Cr</div>
                    <div class="text-muted small mt-1">University + School + Program</div>
                </div>
                <i class="bi bi-arrow-up-circle stat-bg-shape text-danger"></i>
            </div>
        </a>
    </div>

</div>

<!-- ── Expense Breakdown ────────────────────────────────────────────── -->
<div class="row g-3 mb-4">

    <!-- University Expenses -->
    <div class="col-sm-12 col-xl-4">
        <a href="<?= APP_BASE ?>/modules/expense_university/index.php" class="card stat-card h-100 text-decoration-none text-reset">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-danger bg-opacity-10">
                    <i class="bi bi-bank text-danger"></i>
                </div>
                <div>
                    <div class="text-muted small">Univ. Expenses</div>
                    <div class="fw-bold fs-3 lh-1">₹<?= formatIndianCurrency($stats['univ_expense']) ?></div>
                </div>
                <i class="bi bi-bank stat-bg-shape text-danger"></i>
            </div>
        </a>
    </div>

    <!-- School Expenses -->
    <div class="col-sm-12 col-xl-4">
        <a href="<?= APP_BASE ?>/modules/expense_school/index.php" class="card stat-card h-100 text-decoration-none text-reset">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-info bg-opacity-10">
                    <i class="bi bi-buildings text-info"></i>
                </div>
                <div>
                    <div class="text-muted small">School Expenses</div>
                    <div class="fw-bold fs-3 lh-1">₹<?= formatIndianCurrency($stats['school_expense']) ?></div>
                </div>
                <i class="bi bi-buildings stat-bg-shape text-info"></i>
            </div>
        </a>
    </div>

    <!-- Program Expenses -->
    <div class="col-sm-12 col-xl-4">
        <a href="<?= APP_BASE ?>/modules/expense_program/index.php" class="card stat-card h-100 text-decoration-none text-reset">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-primary bg-opacity-10">
                    <i class="bi bi-book text-primary"></i>
                </div>
                <div>
                    <div class="text-muted small">Program Expenses</div>
                    <div class="fw-bold fs-3 lh-1">₹<?= formatIndianCurrency($stats['program_expense']) ?></div>
                </div>
                <i class="bi bi-book stat-bg-shape text-primary"></i>
            </div>
        </a>
    </div>

</div>

<!-- ── Charts Row ────────────────────────────────────────────── -->
<div class="row g-3 mb-4">
    <!-- Students by School Pie Chart -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom fw-semibold py-3">
                <i class="bi bi-pie-chart text-primary me-2"></i>Students by School
            </div>
            <div class="card-body d-flex align-items-center justify-content-center">
                <div style="position: relative; width: 100%; height: 360px;">
                    <canvas id="studentPieChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Expense Distribution Pie Chart -->
    <div class="col-lg-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-header bg-white border-bottom fw-semibold py-3">
                <i class="bi bi-pie-chart text-primary me-2"></i>Overall Expense Distribution
            </div>
            <div class="card-body d-flex align-items-center justify-content-center">
                <div style="position: relative; width: 100%; height: 360px;">
                    <canvas id="expensePieChart"></canvas>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chartjs-plugin-datalabels@2.2.0"></script>

<?php
$chartLabels = json_encode(array_column($studentChartData, 'short_name'));
$chartValues = json_encode(array_column($studentChartData, 'total'));

$inlineJs = "
    const stCtx = document.getElementById('studentPieChart');
    if (stCtx) {
        new Chart(stCtx, {
            type: 'pie',
            data: {
                labels: $chartLabels,
                datasets: [{
                    data: $chartValues,
                    backgroundColor: ['#60a5fa', '#34d399', '#a78bfa', '#fbbf24', '#38bdf8', '#f87171', '#86efac', '#4ade80', '#94a3b8'],
                    borderWidth: 1,
                    borderColor: '#ffffff'
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false, 
                layout: { padding: 15 },
                plugins: { 
                    legend: { position: 'bottom' },
                    datalabels: {
                        color: '#ffffff',
                        backgroundColor: 'rgba(39, 39, 42, 0.75)',
                        borderRadius: 6,
                        padding: 6,
                        font: { weight: 'bold', size: 11.5 },
                        textAlign: 'center',
                        anchor: 'center',
                        align: 'center',
                        formatter: function(value, context) {
                            let sum = 0;
                            let dataArr = context.chart.data.datasets[0].data;
                            dataArr.forEach(data => {
                                sum += parseInt(data);
                            });
                            if (sum === 0 || value == 0) return null;
                            
                            let percentage = (value * 100 / sum).toFixed(1);
                            if (percentage < 4) return null; // Hide on tiny slices to prevent overlap
                            
                            let label = context.chart.data.labels[context.dataIndex];
                            return label + '\\n' + value + ' (' + percentage + '%)';
                        }
                    }
                } 
            },
            plugins: [ChartDataLabels]
        });
    }

    const expCtx = document.getElementById('expensePieChart');
    if (expCtx) {
        new Chart(expCtx, {
            type: 'pie',
            data: {
                labels: ['University', 'School', 'Program'],
                datasets: [{
                    data: [{$stats['univ_expense']}, {$stats['school_expense']}, {$stats['program_expense']}],
                    backgroundColor: ['#60a5fa', '#34d399', '#fbbf24'],
                    borderWidth: 1,
                    borderColor: '#ffffff'
                }]
            },
            options: { 
                responsive: true, 
                maintainAspectRatio: false, 
                layout: { padding: 15 },
                plugins: { 
                    legend: { position: 'bottom' },
                    datalabels: {
                        color: '#ffffff',
                        backgroundColor: 'rgba(39, 39, 42, 0.75)',
                        borderRadius: 6,
                        padding: 6,
                        font: { weight: 'bold', size: 11.5 },
                        textAlign: 'center',
                        anchor: 'center',
                        align: 'center',
                        formatter: function(value, context) {
                            let sum = 0;
                            let dataArr = context.chart.data.datasets[0].data;
                            dataArr.forEach(data => {
                                sum += parseFloat(data);
                            });
                            if (sum === 0 || value == 0) return null;
                            
                            let percentage = (value * 100 / sum).toFixed(1);
                            if (percentage < 4) return null; // Hide on tiny slices
                            
                            let formattedValue = value;
                            if (value >= 10000000) {
                                formattedValue = '₹' + (value / 10000000).toFixed(2) + ' Cr';
                            } else if (value >= 100000) {
                                formattedValue = '₹' + (value / 100000).toFixed(2) + ' L';
                            } else {
                                formattedValue = '₹' + value;
                            }

                            let label = context.chart.data.labels[context.dataIndex];
                            return label + '\\n' + formattedValue + '\\n(' + percentage + '%)';
                        }
                    }
                } 
            },
            plugins: [ChartDataLabels]
        });
    }
";

require_once ROOT_PATH . '/includes/footer.php'; 
?>
