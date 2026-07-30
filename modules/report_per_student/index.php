<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Per Student Cost Report';
$currentPage = 'report_per_student';

$db = Database::getConnection();

$fyList = $db->query(
    "SELECT id, finance_year FROM mst_financial_year WHERE active = 1 ORDER BY finance_year DESC"
)->fetchAll();

$schoolList = $db->query(
    "SELECT id, school_name, short_name FROM mst_school WHERE active = 1 ORDER BY school_name ASC"
)->fetchAll();

$programList = $db->query(
    "SELECT id, program_name, short_name, school_id, program_type, is_frc FROM mst_program WHERE active = 1 ORDER BY program_name ASC"
)->fetchAll();

require_once ROOT_PATH . '/includes/header.php';
$base    = APP_BASE;
$ajaxUrl = $base . '/modules/report_per_student/ajax.php';
?>

<style>
.cost-highlight   { background:linear-gradient(135deg,#dcfce7,#bbf7d0); font-weight:700; color:#166534; border-radius:.3rem; padding:2px 6px; }
.stat-card        { border-left:4px solid; border-radius:.5rem; }
.stat-card.blue   { border-color:#3b82f6; }
.stat-card.amber  { border-color:#f59e0b; }
.stat-card.teal   { border-color:#14b8a6; }
.stat-card.purple { border-color:#a855f7; }
#filterBar        { background:#f8fafc; border-bottom:1px solid #e2e8f0; }
.formula-box      { background:#fffbeb; border:1px solid #fde68a; border-radius:.5rem; font-size:.85rem; }
.change-up        { color:#16a34a; font-weight:600; }
.change-down      { color:#dc2626; font-weight:600; }
.change-same      { color:#6b7280; }
@media print {
    .sb, .sb-brand, #filterBar, .nav-tabs, .no-print,
    nav[aria-label] { display:none !important; }
    .erp-content, .erp-wrapper { margin:0 !important; padding:0 !important; }
    .tab-pane:not(.active) { display:none !important; }
    .tab-pane.active { display:block !important; opacity:1 !important; }
}
</style>

<!-- ── Page Header ────────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title">
            <i class="bi bi-bar-chart-line text-primary me-2"></i>Per Student Cost Report
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Per Student Cost</li>
            </ol>
        </nav>
    </div>
    <button class="btn btn-outline-secondary btn-sm no-print" onclick="window.print()">
        <i class="bi bi-printer me-1"></i>Print
    </button>
</div>

<!-- ── Formula explanation ────────────────────────────────────── -->
<div class="formula-box p-3 mb-3 no-print">
    <strong><i class="bi bi-info-circle me-1"></i>How cost is calculated:</strong>
    &nbsp; Total Per Student Cost =
    <span class="badge bg-primary-subtle text-primary fw-semibold">University Expenses ÷ All Students</span>
    +
    <span class="badge bg-warning-subtle text-warning-emphasis fw-semibold">School Expenses ÷ School Students</span>
    +
    <span class="badge bg-success-subtle text-success fw-semibold">Program Expenses ÷ Program Students</span>
    <div class="text-muted small mt-2">
        <strong>School Cost Basis:</strong>
        <em>Student-wise</em> — full school expense ÷ school students. &nbsp;
        <em>Area-wise</em> — full school expense × school's Area% ÷ students. &nbsp;
        <em>All</em> — Student-wise tagged expenses ÷ students <strong>+</strong> Area-wise tagged expenses × Area% ÷ students (each expense calculated by its own type).
        Area% comes from <a href="<?= $base ?>/modules/area_bifurcation/index.php">Area Bifurcation</a>.
    </div>
</div>

<!-- ── Filter Bar ─────────────────────────────────────────────── -->
<div id="filterBar" class="p-3 mb-3 rounded d-flex flex-wrap align-items-end gap-3 no-print">
    <div>
        <label class="form-label mb-1 small fw-semibold">Financial Year <span class="text-danger">*</span></label>
        <select id="globalFy" class="form-select form-select-sm" style="min-width:160px">
            <option value="">— Select FY —</option>
            <?php foreach ($fyList as $fy): ?>
            <option value="<?= $fy['id'] ?>"><?= htmlspecialchars($fy['finance_year']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div id="schoolFilterWrap">
        <label class="form-label mb-1 small fw-semibold">School <span class="text-muted fw-normal">(optional)</span></label>
        <select id="globalSchool" class="form-select form-select-sm" style="min-width:200px">
            <option value="">All Schools</option>
            <?php foreach ($schoolList as $sc): ?>
            <option value="<?= $sc['id'] ?>"><?= htmlspecialchars($sc['school_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label mb-1 small fw-semibold">Program <span class="text-muted fw-normal">(optional)</span></label>
        <select id="globalProgram" class="form-select form-select-sm" style="min-width:200px">
            <option value="">All Programs</option>
            <?php foreach ($programList as $prog): ?>
            <option value="<?= $prog['id'] ?>" data-school="<?= $prog['school_id'] ?>" data-frc="<?= (int)$prog['is_frc'] ?>"><?= htmlspecialchars($prog['program_name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label class="form-label mb-1 small fw-semibold">School Cost Basis</label>
        <select id="globalAllocationType" class="form-select form-select-sm" style="min-width:160px">
            <option value="">Student-wise</option>
            <option value="Area-wise">Area-wise</option>
            <option value="All">All</option>
        </select>
    </div>
    <div>
        <label class="form-label mb-1 small fw-semibold d-block">&nbsp;</label>
        <button type="button" class="btn btn-outline-info btn-sm" id="btnFrcFilter">
            <i class="bi bi-funnel me-1"></i>FRC
        </button>
    </div>
    <div>
        <button class="btn btn-primary btn-sm" id="btnGenerate">
            <i class="bi bi-play-fill me-1"></i>Generate Report
        </button>
        <button class="btn btn-outline-secondary btn-sm ms-1" id="btnReset">
            <i class="bi bi-x-lg me-1"></i>Reset
        </button>
    </div>
</div>

<!-- ── Summary Cards ──────────────────────────────────────────── -->
<div id="summaryCards" class="row g-2 mb-3" style="display:none">
    <div class="col">
        <div class="card stat-card blue h-100">
            <div class="card-body py-2">
                <div class="text-muted" style="font-size: 0.75rem;">Total Students</div>
                <div class="fs-5 fw-bold text-primary" id="statStudents">—</div>
            </div>
        </div>
    </div>
    <div class="col">
        <div class="card stat-card h-100" style="border-color:#16a34a">
            <div class="card-body py-2">
                <div class="text-muted" style="font-size: 0.75rem;">Total Income</div>
                <div class="fs-5 fw-bold text-success" id="statTotalIncome">—</div>
            </div>
        </div>
    </div>
    <div class="col">
        <div class="card stat-card purple h-100">
            <div class="card-body py-2">
                <div class="text-muted" style="font-size: 0.75rem;">University Expense</div>
                <div class="fs-5 fw-bold" style="color:#7e22ce" id="statUnivExpense">—</div>
            </div>
        </div>
    </div>
    <div class="col">
        <div class="card stat-card h-100" style="border-color:#16a34a">
            <div class="card-body py-2">
                <div class="text-muted" style="font-size: 0.75rem;" id="statNetResultLabel">Net Profit / Loss</div>
                <div class="fs-5 fw-bold text-success" id="statNetResult">—</div>
            </div>
        </div>
    </div>
</div>

<!-- ── Tabs ───────────────────────────────────────────────────── -->
<div class="dt-card">
    <ul class="nav nav-tabs px-3 pt-2 no-print" id="reportTabs" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-program" type="button">
                <i class="bi bi-table me-1"></i>Program Breakdown
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-school" type="button">
                <i class="bi bi-building me-1"></i>By School
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-compare" type="button">
                <i class="bi bi-arrow-left-right me-1"></i>Year Comparison
            </button>
        </li>
    </ul>

    <div class="tab-content p-3">

        <!-- ════════════════════════════════════════════════════
             Tab 1: Program Breakdown
             Columns: Program | School | Students
                      Univ Exp÷All Students | School Exp÷School Students | Prog Exp÷Prog Students
                      TOTAL per Student
        ════════════════════════════════════════════════════ -->
        <div class="tab-pane fade show active" id="tab-program">
            <div id="programInitMsg" class="text-center text-muted py-5">
                <i class="bi bi-bar-chart fs-1 d-block mb-2"></i>
                Select a Financial Year and click <strong>Generate Report</strong>.
            </div>
            <div id="programTableWrap" style="display:none">
                <div>
                    <table id="programTable" class="table table-hover align-middle w-100 table-sm">
                        <thead class="table-light">
                            <tr>
                                <th rowspan="2" class="align-middle" width="35">#</th>
                                <th rowspan="2" class="align-middle">Program</th>
                                <th rowspan="2" class="align-middle">School</th>
                                <th rowspan="2" class="align-middle text-end">Students</th>
                                <th rowspan="2" class="align-middle text-end">Total Income</th>
                                <th colspan="3" class="text-center border-start border-end text-muted small">Expense Totals Used</th>
                                <th class="text-center border-start border-end text-muted small" style="background:#dcfce7">Student per Cost</th>
                                <th rowspan="2" class="align-middle text-end" style="color:#dc2626">Total Cost</th>
                            </tr>
                            <tr>
                                <th class="text-end border-start small">Univ.</th>
                                <th class="text-end small" title="Hover the value to see the Student-wise/Area-wise split">School ⓘ</th>
                                <th class="text-end border-end small">Program</th>
                                <th class="text-center border-start border-end small" style="background:#dcfce7">Total</th>
                            </tr>
                        </thead>
                        <tbody id="programTbody"></tbody>
                        <tfoot id="programTfoot" class="table-secondary fw-bold"></tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- ════════════════════════════════════════════════════
             Tab 2: School Summary
        ════════════════════════════════════════════════════ -->
        <div class="tab-pane fade" id="tab-school">
            <div id="schoolInitMsg" class="text-center text-muted py-5">
                <i class="bi bi-building fs-1 d-block mb-2"></i>
                Generate the Program Breakdown report first.
            </div>
            <div id="schoolTableWrap" style="display:none">
                <div class="table-responsive">
                    <table id="schoolTable" class="table table-hover align-middle w-100 table-sm">
                        <thead class="table-light">
                            <tr>
                                <th rowspan="2" class="align-middle" width="35">#</th>
                                <th rowspan="2" class="align-middle">School</th>
                                <th rowspan="2" class="align-middle text-end">Students</th>
                                <th rowspan="2" class="align-middle text-end text-success">Total Income</th>
                                <th colspan="3" class="text-center border-start border-end text-muted small">Cost Components</th>
                                <th class="text-center border-start border-end text-muted small" style="background:#dcfce7">Student per Cost</th>
                                <th rowspan="2" class="align-middle text-end" style="color:#dc2626">Total Cost</th>
                            </tr>
                            <tr>
                                <th class="text-end border-start small">Univ.</th>
                                <th class="text-end small" title="Hover the value to see the Student-wise/Area-wise split">School ⓘ</th>
                                <th class="text-end border-end small">Program</th>
                                <th class="text-center border-start border-end small" style="background:#dcfce7">Total</th>
                            </tr>
                        </thead>
                        <tbody id="schoolTbody"></tbody>
                        <tfoot id="schoolTfoot" class="table-secondary fw-bold"></tfoot>
                    </table>
                </div>
            </div>
        </div>

        <!-- ════════════════════════════════════════════════════
             Tab 3: Year Comparison
        ════════════════════════════════════════════════════ -->
        <div class="tab-pane fade" id="tab-compare">
            <div class="d-flex flex-wrap gap-3 align-items-end mb-3 no-print">
                <div>
                    <label class="form-label mb-1 small fw-semibold">Financial Year 1 <span class="text-danger">*</span></label>
                    <select id="cmpFy1" class="form-select form-select-sm" style="min-width:160px">
                        <option value="">— Select FY 1 —</option>
                        <?php foreach ($fyList as $fy): ?>
                        <option value="<?= $fy['id'] ?>"><?= htmlspecialchars($fy['finance_year']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label mb-1 small fw-semibold">Financial Year 2 <span class="text-danger">*</span></label>
                    <select id="cmpFy2" class="form-select form-select-sm" style="min-width:160px">
                        <option value="">— Select FY 2 —</option>
                        <?php foreach ($fyList as $fy): ?>
                        <option value="<?= $fy['id'] ?>"><?= htmlspecialchars($fy['finance_year']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button class="btn btn-primary btn-sm" id="btnCompare">
                    <i class="bi bi-arrow-left-right me-1"></i>Compare
                </button>
            </div>
            <div id="compareInitMsg" class="text-center text-muted py-5">
                <i class="bi bi-arrow-left-right fs-1 d-block mb-2"></i>
                Select two financial years and click <strong>Compare</strong>.
            </div>
            <div id="compareTableWrap" style="display:none">
                <div class="table-responsive">
                    <table id="compareTable" class="table table-hover align-middle w-100">
                        <thead class="table-light">
                            <tr>
                                <th width="35">#</th>
                                <th>Program</th>
                                <th>School</th>
                                <th class="text-end" id="hStudFy1">Students (FY1)</th>
                                <th class="text-end" id="hStudFy2">Students (FY2)</th>
                                <th class="text-end" id="hCostFy1">Per Student (FY1)</th>
                                <th class="text-end" id="hCostFy2">Per Student (FY2)</th>
                                <th class="text-end">Change (₹)</th>
                                <th class="text-end">Change (%)</th>
                            </tr>
                        </thead>
                        <tbody id="compareTbody"></tbody>
                    </table>
                </div>
            </div>
        </div>

    </div><!-- /.tab-content -->
</div><!-- /.dt-card -->

<?php
ob_start();
?>
const AJAX_URL = '<?= $ajaxUrl ?>';

function fmt(n) {
    if (n === null || n === undefined) return '—';
    return '₹' + parseFloat(n).toLocaleString('en-IN', {minimumFractionDigits:2, maximumFractionDigits:2});
}
function fmtShortCurrency(n) {
    if (n === null || n === undefined) return '—';
    const value = parseFloat(n) || 0;
    const absValue = Math.abs(value);
    if (absValue >= 10000000) {
        return '₹' + (value / 10000000).toLocaleString('en-IN', {minimumFractionDigits:2, maximumFractionDigits:2}) + ' Cr';
    }
    if (absValue >= 100000) {
        return '₹' + (value / 100000).toLocaleString('en-IN', {minimumFractionDigits:2, maximumFractionDigits:2}) + ' L';
    }
    return fmt(value);
}
function fmtN(n) {
    if (n === null || n === undefined) return '—';
    return parseInt(n).toLocaleString('en-IN');
}
function esc(s) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(s || ''));
    return d.innerHTML;
}

let progDT = null, schoolDT = null, cmpDT = null;

// ── Generate ───────────────────────────────────────────────
$('#btnGenerate').on('click', function () {
    const fyId     = $('#globalFy').val();
    const schoolId = $('#globalSchool').val();
    const programId = $('#globalProgram').val();
    const allocationType = $('#globalAllocationType').val();
    if (!fyId) { toastWarning('Please select a Financial Year.'); return; }

    showLoading();
    const p1 = $.get(AJAX_URL, { action: 'get_report',         fy_id: fyId, school_id: schoolId, program_id: programId, allocation_type: allocationType });
    const p2 = $.get(AJAX_URL, { action: 'get_school_summary', fy_id: fyId, school_id: schoolId, program_id: programId, allocation_type: allocationType });

    $.when(p1, p2).done(function (r1, r2) {
        hideLoading();
        const rep    = r1[0];
        const school = r2[0];
        if (rep.status !== 'success') { toastError(rep.message); return; }
        renderProgramTable(rep.data, rep.totals);
        if (school.status === 'success') renderSchoolTable(school.data);
        renderSummaryCards(rep.totals);
    }).fail(function () { hideLoading(); toastError('Server error. Try again.'); });
});

$('#btnReset').on('click', function () {
    $('#globalFy, #globalSchool, #globalProgram, #globalAllocationType').val('');
    $('#globalProgram option').show();
    frcOnly = false;
    $('#btnFrcFilter').removeClass('btn-info text-white').addClass('btn-outline-info');
    $('#schoolFilterWrap').show();
    $('#summaryCards').hide();
    $('#programTableWrap, #schoolTableWrap').hide();
    $('#programInitMsg, #schoolInitMsg').show();
    if (progDT)   { progDT.destroy();   progDT   = null; }
    if (schoolDT) { schoolDT.destroy(); schoolDT = null; }
});

// Dependent dropdown: filter programs based on school selection + FRC toggle
let frcOnly = false;

function applyProgramFilter() {
    const sId = $('#globalSchool').val();
    $('#globalProgram option').each(function () {
        if ($(this).val() === '') { $(this).show(); return; }
        const matchesSchool = !sId || $(this).data('school') == sId;
        const matchesType   = !frcOnly || $(this).data('frc') == 1;
        $(this).toggle(matchesSchool && matchesType);
    });
    // If the currently selected program got hidden, reset the selection.
    const sel = $('#globalProgram option:selected');
    if (sel.val() !== '' && sel.is(':hidden')) {
        $('#globalProgram').val('');
    }
}

$('#globalSchool').on('change', function () {
    $('#globalProgram').val('');
    applyProgramFilter();
});

$('#btnFrcFilter').on('click', function () {
    frcOnly = !frcOnly;
    $(this).toggleClass('btn-outline-info', !frcOnly).toggleClass('btn-info text-white', frcOnly);
    $('#schoolFilterWrap').toggle(!frcOnly);
    $('#globalSchool').val('');
    $('#globalProgram').val('');
    applyProgramFilter();
});

// ── Program breakdown table ────────────────────────────────
function renderProgramTable(rows, totals) {
    $('#programInitMsg').hide();
    if (!rows || rows.length === 0) {
        $('#programTableWrap').hide();
        toastWarning('No programs with batches found for the selected year.');
        return;
    }
    $('#programTableWrap').show();
    if (progDT) { progDT.destroy(); $('#programTbody, #programTfoot').empty(); }

    const typeColor = { UG:'primary', PG:'success', Integrated:'warning', PhD:'danger', Diploma:'warning', Certificate:'info' };
    const tbody = $('#programTbody').empty();
    let sumProgExpense = 0;
    const schoolExpenseById = {};

    rows.forEach(function (r, i) {
        const tc   = typeColor[r.program_type] || 'secondary';
        const badge = r.program_type
            ? `<span class="badge bg-${tc}-subtle text-${tc} ms-1" style="font-size:.65rem">${esc(r.program_type)}</span>`
            : '';

        const noEnroll = r.total_students === 0;

        // Tooltip shows the raw numbers used in the calculation
        const univTip    = `Univ Expense: ₹${parseFloat(r.univ_total_expense).toLocaleString('en-IN')} ÷ ${fmtN(r.univ_total_students)} students`;
        const _allocType = $('#globalAllocationType').val();
        let schoolTip;
        if (_allocType === 'Area-wise') {
            schoolTip = `School Expense: ₹${(parseFloat(r.school_expense_studentwise) + parseFloat(r.school_expense_areawise)).toLocaleString('en-IN')} × ${r.area_percentage}% (Area%) ÷ ${fmtN(r.school_total_students)} students`;
        } else if (_allocType === 'All') {
            schoolTip = `Student-wise: ₹${parseFloat(r.school_expense_studentwise).toLocaleString('en-IN')} ÷ ${fmtN(r.school_total_students)} students`
                      + `\nArea-wise: ₹${parseFloat(r.school_expense_areawise).toLocaleString('en-IN')} × ${r.area_percentage}% ÷ ${fmtN(r.school_total_students)} students`
                      + `\nCombined School: ₹${parseFloat(r.school_total_expense).toLocaleString('en-IN')}`;
        } else {
            schoolTip = `School Expense: ₹${parseFloat(r.school_total_expense).toLocaleString('en-IN')} ÷ ${fmtN(r.school_total_students)} students`;
        }
        const programTip = `Program Expense: ₹${parseFloat(r.program_expense).toLocaleString('en-IN')} ÷ ${fmtN(r.total_students)} students`;

        const schoolCombined = parseFloat(r.school_total_expense) || 0;

        if (schoolExpenseById[r.school_id] === undefined) {
            schoolExpenseById[r.school_id] = schoolCombined;
        }
        sumProgExpense += parseFloat(r.program_expense) || 0;

        const naCell = `<span class="text-muted small fst-italic">N/A</span>`;

        const univExpenseCell = fmt(r.univ_total_expense);
        const schoolExpenseCell = `<span title="${esc(schoolTip)}" style="cursor:help">${fmt(schoolCombined)}</span>`;
        const programExpenseCell = fmt(r.program_expense);
        const totalPerStudent = Number(r.univ_rate || 0) + Number(r.school_rate || 0) + Number(r.program_rate || 0);
        const totalTip = `${univTip}\n${schoolTip}\n${programTip}`;
        const totalCell   = noEnroll
            ? `<span class="badge bg-secondary-subtle text-secondary border">No Enrollment</span>`
            : `<span class="cost-highlight" title="${esc(totalTip)}" style="cursor:help">${fmt(totalPerStudent)}</span>`;

        const incCell     = fmt(r.total_income);
        const totCostCell = fmt(r.total_cost);

        tbody.append(`<tr>
            <td class="text-muted small">${i+1}</td>
            <td>
                <span class="fw-semibold">${esc(r.short_name)}</span>${badge}
                <div class="text-muted" style="font-size:.75rem">${esc(r.program_name)}</div>
            </td>
            <td><span class="badge bg-light text-dark border">${esc(r.school_short)}</span></td>
            <td class="text-end fw-semibold">${fmtN(r.total_students)}</td>
            <td class="text-end fw-semibold text-success border-start">${incCell}</td>
            <td class="text-end border-start">${univExpenseCell}</td>
            <td class="text-end">${schoolExpenseCell}</td>
            <td class="text-end border-end">${programExpenseCell}</td>
            <td class="text-center border-start border-end">${totalCell}</td>
            <td class="text-end fw-semibold border-start" style="color:#dc2626">${totCostCell}</td>
        </tr>`);
    });

    const totCost = totals.total_income - totals.total_profit_loss;
    const totalSchoolExpense = Object.values(schoolExpenseById).reduce((sum, value) => sum + value, 0);
    $('#programTfoot').html(`<tr>
        <td></td>
        <td colspan="2">Summary</td>
        <td class="text-end">${fmtN(totals.total_students)}</td>
        <td class="text-end text-success border-start">${fmt(totals.total_income)}</td>
        <td class="text-end border-start">${fmt(totals.univ_total_expense)}</td>
        <td class="text-end">${fmt(totalSchoolExpense)}</td>
        <td class="text-end border-end">${fmt(sumProgExpense)}</td>
        <td class="text-center border-start border-end text-muted">—</td>
        <td class="text-end border-start" style="color:#dc2626">${fmt(totCost)}</td>
    </tr>`);

    progDT = $('#programTable').DataTable({
        paging:    rows.length > 15,
        searching: rows.length > 10,
        info:      false,
        scrollX:   true,
        autoWidth: false,
        order:     [[9, 'desc']],
        columnDefs: [{ orderable: false, targets: 0 }],
    });
}

// ── School summary table ───────────────────────────────────
function renderSchoolTable(rows) {
    $('#schoolInitMsg').hide();
    if (!rows || rows.length === 0) return;
    $('#schoolTableWrap').show();
    if (schoolDT) { schoolDT.destroy(); $('#schoolTbody, #schoolTfoot').empty(); }

    const tbody = $('#schoolTbody').empty();
    let sumStud = 0, sumInc = 0, sumUniv = 0, sumSch = 0, sumProg = 0, sumCost = 0;

    rows.forEach(function (r, i) {
        sumStud += r.total_students; sumInc += r.total_income;
        sumUniv += r.univ_allocated; sumSch += r.school_expense; sumProg += r.program_expense;
        sumCost += r.total_cost;

        const students = r.total_students;
        const noEnroll = students === 0;
        const naCell = `<span class="text-muted small fst-italic">N/A</span>`;

        const univRate = noEnroll ? 0 : r.univ_allocated / students;
        const schRate  = noEnroll ? 0 : r.school_expense / students;
        const progRate = noEnroll ? 0 : r.program_expense / students;

        const totalPerStudent = univRate + schRate + progRate;
        const totalRateCell = noEnroll ? `<span class="badge bg-secondary-subtle text-secondary border">No Enrollment</span>` : `<span class="cost-highlight">${fmt(totalPerStudent)}</span>`;

        tbody.append(`<tr>
            <td class="text-muted small">${i+1}</td>
            <td>
                <span class="fw-semibold">${esc(r.school_name)}</span>
                <span class="badge bg-light text-dark border ms-1">${esc(r.school_short)}</span>
            </td>
            <td class="text-end fw-semibold">${fmtN(r.total_students)}</td>
            <td class="text-end fw-semibold text-success border-start">${fmt(r.total_income)}</td>
            <td class="text-end border-start">${fmt(r.univ_allocated)}</td>
            <td class="text-end">${fmt(r.school_expense)}</td>
            <td class="text-end border-end">${fmt(r.program_expense)}</td>
            <td class="text-center border-start border-end">${totalRateCell}</td>
            <td class="text-end fw-semibold border-start" style="color:#dc2626">${fmt(r.total_cost)}</td>
        </tr>`);
    });

    $('#schoolTfoot').html(`<tr>
        <td></td>
        <td>Summary</td>
        <td class="text-end">${fmtN(sumStud)}</td>
        <td class="text-end text-success border-start">${fmt(sumInc)}</td>
        <td class="text-end border-start">${fmt(sumUniv)}</td>
        <td class="text-end">${fmt(sumSch)}</td>
        <td class="text-end border-end">${fmt(sumProg)}</td>
        <td class="text-center border-start border-end text-muted small">varies per school</td>
        <td class="text-end border-start" style="color:#dc2626">${fmt(sumCost)}</td>
    </tr>`);

    schoolDT = $('#schoolTable').DataTable({
        paging: false, searching: rows.length > 5, info: false, order: [[8, 'desc']],
        columnDefs: [{ orderable: false, targets: 0 }],
    });
}

// ── Summary cards ──────────────────────────────────────────
function renderSummaryCards(totals) {
    $('#statStudents').text(fmtN(totals.univ_total_students));
    $('#statUnivExpense').text(fmtShortCurrency(totals.univ_total_expense));
    $('#statTotalIncome').text(fmtShortCurrency(totals.total_income));
    
    const netResult = parseFloat(totals.total_profit_loss || 0);
    const isLoss = netResult < 0;
    $('#statNetResultLabel').text(isLoss ? 'Net Loss' : 'Net Profit');
    $('#statNetResult')
        .toggleClass('text-success', !isLoss)
        .toggleClass('text-danger', isLoss)
        .text(fmtShortCurrency(Math.abs(netResult)));

    $('#summaryCards').show();
}

// ── Year comparison ────────────────────────────────────────
$('#btnCompare').on('click', function () {
    const fy1 = $('#cmpFy1').val(), fy2 = $('#cmpFy2').val();
    if (!fy1 || !fy2) { toastWarning('Please select both financial years.'); return; }
    if (fy1 === fy2)  { toastWarning('Please select two different financial years.'); return; }

    showLoading();
    $.get(AJAX_URL, { action: 'get_comparison', fy1, fy2 }, function (res) {
        hideLoading();
        if (res.status !== 'success') { toastError(res.message); return; }
        renderCompareTable(res.data, res.fy1_label, res.fy2_label);
    }).fail(function () { hideLoading(); toastError('Server error.'); });
});

function renderCompareTable(rows, fy1Label, fy2Label) {
    $('#compareInitMsg').hide();
    $('#compareTableWrap').show();
    $('#hStudFy1').text(`Students (${fy1Label})`);
    $('#hStudFy2').text(`Students (${fy2Label})`);
    $('#hCostFy1').text(`Per Student (${fy1Label}) ₹`);
    $('#hCostFy2').text(`Per Student (${fy2Label}) ₹`);

    if (cmpDT) { cmpDT.destroy(); $('#compareTbody').empty(); }

    const tbody = $('#compareTbody').empty();
    rows.forEach(function (r, i) {
        let chgHtml = '—', pctHtml = '—';
        if (r.difference !== null) {
            const up = r.difference > 0, zero = r.difference === 0;
            const cls = zero ? 'change-same' : (up ? 'change-up' : 'change-down');
            const arrow = zero ? '' : (up ? '▲ ' : '▼ ');
            chgHtml = `<span class="${cls}">${arrow}${fmt(Math.abs(r.difference))}</span>`;
        }
        if (r.change_pct !== null) {
            const up = r.change_pct > 0, zero = r.change_pct === 0;
            const cls = zero ? 'change-same' : (up ? 'change-up' : 'change-down');
            pctHtml = `<span class="${cls}">${up ? '+' : ''}${r.change_pct}%</span>`;
        }
        
        tbody.append(`<tr>
            <td class="text-muted small">${i+1}</td>
            <td><span class="fw-semibold">${esc(r.short_name)}</span>
                <div class="text-muted" style="font-size:.75rem">${esc(r.program_name)}</div>
            </td>
            <td><span class="badge bg-light text-dark border">${esc(r.school_name)}</span></td>
            <td class="text-end">${r.students_fy1 !== null ? fmtN(r.students_fy1) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end">${r.students_fy2 !== null ? fmtN(r.students_fy2) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end">${r.per_student_fy1 !== null ? fmt(r.per_student_fy1) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end">${r.per_student_fy2 !== null ? fmt(r.per_student_fy2) : '<span class="text-muted">—</span>'}</td>
            <td class="text-end">${chgHtml}</td>
            <td class="text-end">${pctHtml}</td>
        </tr>`);
    });

    cmpDT = $('#compareTable').DataTable({
        paging: rows.length > 15, searching: rows.length > 10, info: false, order: [[7, 'desc']],
        columnDefs: [{ orderable: false, targets: 0 }],
    });
}

$(document).ready(function () {
    if ($('#globalFy option').length === 2) {
        $('#globalFy option:eq(1)').prop('selected', true);
    }
});
<?php
$inlineJs = ob_get_clean();
require_once ROOT_PATH . '/includes/footer.php';
?>
