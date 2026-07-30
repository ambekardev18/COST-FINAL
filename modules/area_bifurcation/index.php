<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Area Bifurcation';
$currentPage = 'area_bifurcation';

$db = Database::getConnection();
$fyList = $db->query(
    "SELECT id, finance_year FROM mst_financial_year WHERE active = 1 ORDER BY finance_year DESC"
)->fetchAll();
$schoolList = $db->query(
    "SELECT id, school_name, short_name FROM mst_school WHERE active = 1 ORDER BY school_name ASC"
)->fetchAll();

require_once ROOT_PATH . '/includes/header.php';
$base    = APP_BASE;
$ajaxUrl = $base . '/modules/area_bifurcation/ajax.php';
?>

<!-- ── Page Header ──────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title">
            <i class="bi bi-pie-chart-fill text-primary me-2"></i>Area Bifurcation
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Area Bifurcation</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <select id="fyFilter" class="form-select form-select-sm" style="min-width:160px">
            <option value="">All FY</option>
            <?php foreach ($fyList as $fy): ?>
            <option value="<?= $fy['id'] ?>"><?= htmlspecialchars($fy['finance_year']) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary btn-sm" id="btnAdd">
            <i class="bi bi-plus-lg me-1"></i>Add Area Bifurcation
        </button>
    </div>
</div>

<!-- ── DataTable Card ─────────────────────────────────────────── -->
<div class="dt-card">
    <div class="dt-toolbar">
        <div class="dt-title">
            <i class="bi bi-building text-primary"></i>
            <span>School Area Allocations</span>
        </div>
        <button class="btn btn-outline-secondary btn-sm" id="btnRefresh">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
    <div class="p-3">
        <div class="table-responsive">
            <table id="allocTable" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th width="50">#</th>
                        <th>School</th>
                        <th width="130">Financial Year</th>
                        <th width="130" class="text-end">Area %</th>
                        <th class="text-center" width="100">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- ================================================================
     Modal — Add / Edit
     ================================================================ -->
<div class="modal fade" id="allocModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title" id="allocModalLabel">
                    <i class="bi bi-pie-chart-fill me-2"></i>Add Area Bifurcation
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="allocForm" novalidate autocomplete="off">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="allocId" value="0">

                <div class="modal-body p-4">
                    <div class="row g-3">

                        <div class="col-12">
                            <label for="modalFyId" class="form-label">
                                Financial Year <span class="text-danger">*</span>
                            </label>
                            <select id="modalFyId" name="financial_year_id" class="form-select" required>
                                <option value="">— Select Financial Year —</option>
                                <?php foreach ($fyList as $fy): ?>
                                <option value="<?= $fy['id'] ?>"><?= htmlspecialchars($fy['finance_year']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-12">
                            <label for="modalSchoolId" class="form-label">
                                School <span class="text-danger">*</span>
                            </label>
                            <select id="modalSchoolId" name="school_id" class="form-select" required>
                                <option value="">— Select School —</option>
                                <?php foreach ($schoolList as $s): ?>
                                <option value="<?= $s['id'] ?>"><?= htmlspecialchars($s['school_name']) ?> (<?= htmlspecialchars($s['short_name']) ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-12">
                            <label for="modalAreaPct" class="form-label">
                                Area % <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <input type="number" id="modalAreaPct" name="area_percentage"
                                       class="form-control" min="0" max="100" step="0.01"
                                       placeholder="0.00" required>
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="invalid-feedback"></div>
                        </div>

                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1"></i>Cancel
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-check-lg me-1"></i>Save
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
ob_start();
?>
const AJAX_URL = '<?= $ajaxUrl ?>';
let allocTable = null;
let filterFy   = '';

function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}

function initTable() {
    if (allocTable) { allocTable.destroy(); $('#allocTable').empty(); }

    let url = AJAX_URL + '?action=list';
    if (filterFy) url += '&fy_id=' + filterFy;

    allocTable = $('#allocTable').DataTable({
        ajax: { url: url, dataSrc: 'data', error: function() { toastError('Failed to load data.'); } },
        order: [[2, 'desc'], [1, 'asc']],
        columns: [
            { data: null, render: (d,t,r,m) => m.row + 1, orderable: false, className: 'text-muted' },
            {
                data: 'school_name',
                render: (d, t, r) =>
                    `<span class="fw-semibold">${escHtml(d)}</span>
                     <span class="badge bg-light text-dark border ms-1">${escHtml(r.short_name)}</span>`
            },
            {
                data: 'finance_year',
                render: d => `<span class="badge bg-primary-subtle text-primary fw-semibold">${escHtml(d)}</span>`
            },
            {
                data: 'area_percentage',
                className: 'text-end',
                render: d => `<span class="fw-bold">${parseFloat(d).toFixed(2)}%</span>`
            },
            {
                data: null, orderable: false, className: 'text-center',
                render: (d, t, r) =>
                    `<button class="btn btn-action btn-outline-primary me-1" onclick="editRecord(${r.id})" title="Edit"><i class="bi bi-pencil"></i></button>
                     <button class="btn btn-action btn-outline-danger" onclick="deleteRecord(${r.id})" title="Delete"><i class="bi bi-trash"></i></button>`
            }
        ]
    });
}

$('#fyFilter').on('change', function() {
    filterFy = $(this).val();
    initTable();
});

$('#btnRefresh').on('click', function() {
    if (allocTable) allocTable.ajax.reload(null, false);
    toastSuccess('Table refreshed.');
});

/* ── Add ─────────────────────────────────────────────────────── */
$('#btnAdd').on('click', function() {
    $('#allocModalLabel').html('<i class="bi bi-pie-chart-fill me-2"></i>Add Area Bifurcation');
    $('#allocId').val('0');
    $('#allocForm')[0].reset();
    clearFormErrors('allocForm');
    if (filterFy) $('#modalFyId').val(filterFy);
    new bootstrap.Modal('#allocModal').show();
});

/* ── Edit ────────────────────────────────────────────────────── */
function editRecord(id) {
    showLoading();
    $.ajax({
        url: AJAX_URL, type: 'GET',
        data: { action: 'get', id: id },
        dataType: 'json',
        success: function(res) {
            hideLoading();
            if (res.status !== 'success') { toastError(res.message); return; }
            const d = res.data;
            $('#allocModalLabel').html('<i class="bi bi-pencil me-2"></i>Edit Area Bifurcation');
            $('#allocId').val(d.id);
            $('#modalFyId').val(d.financial_year_id);
            $('#modalSchoolId').val(d.school_id);
            $('#modalAreaPct').val(parseFloat(d.area_percentage).toFixed(2));
            clearFormErrors('allocForm');
            new bootstrap.Modal('#allocModal').show();
        },
        error: function() { hideLoading(); toastError('Failed to fetch record.'); }
    });
}

/* ── Save ────────────────────────────────────────────────────── */
$('#allocForm').on('submit', function(e) {
    e.preventDefault();
    clearFormErrors('allocForm');
    if (!validateForm('allocForm')) { toastWarning('Please fill all required fields.'); return; }

    showLoading();
    $.ajax({
        url: AJAX_URL, type: 'POST',
        data: $(this).serialize(),
        dataType: 'json',
        success: function(res) {
            hideLoading();
            if (res.status === 'validation') {
                $.each(res.errors, (f, m) => setFieldError(f, m));
                toastWarning('Please fix the errors.');
                return;
            }
            if (res.status !== 'success') { toastError(res.message); return; }
            bootstrap.Modal.getInstance('#allocModal').hide();
            toastSuccess(res.message);
            allocTable.ajax.reload(null, false);
        },
        error: function() { hideLoading(); toastError('Server error. Please try again.'); }
    });
});

/* ── Delete ──────────────────────────────────────────────────── */
function deleteRecord(id) {
    confirmDelete('This area allocation record will be deleted.').then(function(r) {
        if (!r.isConfirmed) return;
        showLoading();
        $.ajax({
            url: AJAX_URL, type: 'POST',
            data: { action: 'delete', id: id },
            dataType: 'json',
            success: function(res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') allocTable.ajax.reload(null, false);
            },
            error: function() { hideLoading(); toastError('Server error.'); }
        });
    });
}

$(document).ready(function() { initTable(); });
<?php
$inlineJs = ob_get_clean();
require_once ROOT_PATH . '/includes/footer.php';
?>
