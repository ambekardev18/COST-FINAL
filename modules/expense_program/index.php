<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Program Expenses';
$currentPage = 'expense_program';

$db     = Database::getConnection();
$fyList = $db->query(
    "SELECT id, finance_year FROM mst_financial_year WHERE active = 1 ORDER BY finance_year DESC"
)->fetchAll();
$programList = $db->query(
    "SELECT id, short_name FROM mst_program WHERE active = 1 ORDER BY short_name ASC"
)->fetchAll();

require_once ROOT_PATH . '/includes/header.php';
$base = APP_BASE;
?>

<!-- ── Page Header ──────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title">
            <i class="bi bi-book text-primary me-2"></i>Program Expenses
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Program Expenses</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <select id="programFilter" class="form-select form-select-sm" style="min-width:140px">
            <option value="">All Programs</option>
            <?php foreach ($programList as $prog): ?>
            <option value="<?= $prog['id'] ?>"><?= htmlspecialchars($prog['short_name']) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="fyFilter" class="form-select form-select-sm" style="min-width:140px">
            <option value="">All FY</option>
            <?php foreach ($fyList as $fy): ?>
            <option value="<?= $fy['id'] ?>"><?= htmlspecialchars($fy['finance_year']) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="headFilter" class="form-select form-select-sm" style="min-width:170px" disabled>
            <option value="">All Heads</option>
        </select>
        <button class="btn btn-outline-primary btn-sm" id="btnImportExpense">
            <i class="bi bi-upload me-1"></i>Import
        </button>
        <button class="btn btn-primary btn-sm" id="btnAddExpense">
            <i class="bi bi-plus-lg me-1"></i>Add Expense
        </button>
    </div>
</div>

<!-- ── DataTable Card ─────────────────────────────────────────── -->
<div class="dt-card">
    <div class="dt-toolbar">
        <div class="dt-title">
            <i class="bi bi-table text-primary"></i>
            <span id="tableViewLabel">All Program Expenses</span>
        </div>
        <button class="btn btn-outline-secondary btn-sm" id="btnRefresh">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
    <div class="p-3">
        <div class="table-responsive">
            <table id="expensesTable" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th width="50">#</th>
                        <th>Program</th>
                        <th width="110">Date</th>
                        <th>Amount</th>
                        <th width="110">Financial Year</th>
                        <th>Expense Head</th>
                        <th>Expense Item</th>
                        <th>Allocation Type</th>
                        <th>Description</th>
                        <th class="text-center" width="100">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- ================================================================
     Modal — Add / Edit Expense
     ================================================================ -->
<div class="modal fade" id="expenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title" id="expenseModalLabel">
                    <i class="bi bi-book me-2"></i>
                    <span id="modalTitleText">Add Program Expense</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="expenseForm" novalidate autocomplete="off">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id"     id="expenseId" value="0">

                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label for="modalProgramId" class="form-label">
                                Program <span class="text-danger">*</span>
                            </label>
                            <select id="modalProgramId" name="program_id"
                                    class="form-select" required>
                                <option value="">— Select Program —</option>
                                <?php foreach ($programList as $prog): ?>
                                <option value="<?= $prog['id'] ?>"><?= htmlspecialchars($prog['short_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-md-6">
                            <label for="modalFyId" class="form-label">
                                Financial Year <span class="text-danger">*</span>
                            </label>
                            <select id="modalFyId" name="financial_year_id"
                                    class="form-select" required>
                                <option value="">— Select Financial Year —</option>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-md-6">
                            <label for="modalHeadId" class="form-label">
                                Expense Head <span class="text-danger">*</span>
                            </label>
                            <select id="modalHeadId" name="expense_head_id"
                                    class="form-select" required disabled>
                                <option value="">— Select Expense Head —</option>
                            </select>
                            <div class="invalid-feedback"></div>
                            <div class="form-text" id="headHint">Select a financial year first.</div>
                        </div>

                        <!-- Expense Item -->
                        <div class="col-md-8">
                            <label for="modalExpenseItem" class="form-label">
                                Expense Item <span class="text-danger">*</span>
                            </label>
                            <input type="text" id="modalExpenseItem" name="expense_item"
                                   class="form-control" maxlength="255"
                                   placeholder="Enter expense item" required>
                            <div class="invalid-feedback"></div>
                        </div>

                        <!-- Allocation Type -->
                        <div class="col-md-4">
                            <label for="modalAllocationType" class="form-label">
                                Allocation Type <span class="text-danger">*</span>
                            </label>
                            <select id="modalAllocationType" name="allocation_type" class="form-select" required>
                                <option value="Student-wise">Student-wise</option>
                                <option value="Area-wise">Area-wise</option>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-md-6">
                            <label for="expenseDate" class="form-label">
                                Expense Date <span class="text-danger">*</span>
                            </label>
                            <input type="date"
                                   id="expenseDate"
                                   name="expense_date"
                                   class="form-control"
                                   required>
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-md-6">
                            <label for="expenseAmount" class="form-label">
                                Amount <span class="text-danger">*</span>
                            </label>
                            <div class="input-group">
                                <span class="input-group-text">₹</span>
                                <input type="number"
                                       id="expenseAmount"
                                       name="amount"
                                       class="form-control"
                                       step="0.01"
                                       min="0"
                                       placeholder="0.00"
                                       required>
                                <div class="invalid-feedback"></div>
                            </div>
                        </div>

                        <div class="col-12">
                            <label for="expenseDesc" class="form-label">Description</label>
                            <textarea id="expenseDesc"
                                      name="description"
                                      class="form-control"
                                      rows="3"
                                      maxlength="1000"
                                      placeholder="Optional details about this expense…"></textarea>
                            <div class="invalid-feedback"></div>
                        </div>

                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1"></i>Cancel
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-check-lg me-1"></i>Save Expense
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ================================================================
     Modal — Import Expenses from CSV / Excel
     ================================================================ -->
<div class="modal fade" id="importModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-upload me-2"></i>Import Program Expenses</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="importForm" novalidate>
                <div class="modal-body p-4">
                    <p class="text-muted small mb-3">
                        Upload a <strong>.csv</strong> or <strong>.xlsx</strong> file with columns:
                        Program, Financial Year, Expense Head, Expense Item, Allocation Type (Student-wise/Area-wise, optional), Expense Date, Amount, Description.
                        Program must match an existing program exactly. Unrecognized Financial Year/Expense Head values are created automatically.
                        <a href="<?= $base ?>/modules/expense_program/ajax.php?action=template" class="d-block mt-1">
                            <i class="bi bi-download me-1"></i>Download template
                        </a>
                    </p>
                    <input type="file" id="importFile" name="import_file" class="form-control" accept=".csv,.xlsx,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                    <div id="importResult" class="mt-3 small"></div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1"></i>Cancel
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-upload me-1"></i>Upload &amp; Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
ob_start();
$ajaxUrl = $base . '/modules/expense_program/ajax.php';
?>
const EXP_AJAX    = '<?= $ajaxUrl ?>';
let expTable      = null;
let filterFy      = '';
let filterHead    = '';
let filterProgram = '';

function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}

function initExpTable() {
    if (expTable) { expTable.destroy(); $('#expensesTable').empty(); }

    let url = EXP_AJAX + '?action=list';
    if (filterFy)      url += '&fy_id='      + filterFy;
    if (filterHead)    url += '&head_id='    + filterHead;
    if (filterProgram) url += '&program_id=' + filterProgram;

    expTable = $('#expensesTable').DataTable({
        ajax: {
            url:     url,
            dataSrc: 'data',
            error:   function() { toastError('Failed to load data.'); }
        },
        order: [[2, 'desc']], 
        columns: [
            { data: null, render: (d,t,r,m) => m.row+1, orderable: false, className: 'text-muted' },
            { data: 'program_name', render: d => `<span class="fw-medium">${escHtml(d)}</span>` },
            {
                data: 'expense_date',
                render: d => `<span class="fw-medium text-nowrap"><i class="bi bi-calendar text-secondary me-1"></i>${escHtml(d)}</span>`
            },
            {
                data: 'amount',
                render: d => `<span class="fw-bold text-success">₹${parseFloat(d).toLocaleString('en-IN',{minimumFractionDigits:2})}</span>`
            },
            { data: 'finance_year', render: d => `<span class="badge bg-primary-subtle text-primary fw-semibold">${escHtml(d)}</span>` },
            { data: 'expense_head', render: d => `<span class="badge bg-success-subtle text-success fw-semibold">${escHtml(d)}</span>` },
            { data: 'expense_name', render: d => d ? `<span class="badge bg-info-subtle text-info fw-semibold">${escHtml(d)}</span>` : '<span class="text-muted">—</span>' },
            { data: 'allocation_type', render: d => `<span class="badge bg-secondary-subtle text-secondary fw-semibold">${escHtml(d)}</span>` },
            { data: 'description', render: d => d ? `<span class="text-muted small">${escHtml(d)}</span>` : '<span class="text-muted">—</span>' },
            {
                data: null, orderable: false, className: 'text-center',
                render: (d,t,r) =>
                    `<button class="btn btn-action btn-outline-primary me-1" onclick="editExp(${r.id})" title="Edit"><i class="bi bi-pencil"></i></button>
                     <button class="btn btn-action btn-outline-danger" onclick="deleteExp(${r.id})" title="Delete"><i class="bi bi-trash"></i></button>`
            }
        ]
    });
}

function loadFYDropdown(selectedId, callback) {
    $.ajax({
        url:      EXP_AJAX + '?action=get_fy_list',
        type:     'GET',
        dataType: 'json',
        success: function(res) {
            if (res.status !== 'success') return;
            const sel = $('#modalFyId').empty()
                .append('<option value="">— Select Financial Year —</option>');
            $.each(res.data, function(i, fy) {
                const opt = $('<option>').val(fy.id).text(fy.finance_year);
                if (parseInt(fy.id) === parseInt(selectedId)) opt.prop('selected', true);
                sel.append(opt);
            });
            if (callback) callback();
        }
    });
}

function loadHeadsDropdown(fyId, selectedId) {
    const sel  = $('#modalHeadId');
    const hint = $('#headHint');

    if (!fyId) {
        sel.empty().append('<option value="">— Select Expense Head —</option>')
           .prop('disabled', true);
        hint.text('Select a financial year first.');
        return;
    }

    sel.prop('disabled', false);
    hint.text('Loading…');

    $.ajax({
        url:      EXP_AJAX + '?action=get_heads_by_fy&fy_id=' + fyId,
        type:     'GET',
        dataType: 'json',
        success: function(res) {
            sel.empty().append('<option value="">— Select Expense Head —</option>');
            if (res.status === 'success' && res.data.length) {
                $.each(res.data, function(i, h) {
                    const opt = $('<option>').val(h.id).text(h.expense_head);
                    if (parseInt(h.id) === parseInt(selectedId)) opt.prop('selected', true);
                    sel.append(opt);
                });
                hint.text(res.data.length + ' head(s) available.');
            } else {
                hint.text('No expense heads found for this year.');
            }
        }
    });
}

$(document).on('change', '#modalFyId', function() {
    loadHeadsDropdown($(this).val(), 0);
});

$('#btnAddExpense').on('click', function() {
    $('#expenseModalLabel').html('<i class="bi bi-book me-2"></i>Add Program Expense');
    $('#expenseId').val('0');
    $('#expenseForm')[0].reset();
    document.getElementById('expenseDate').valueAsDate = new Date();
    clearFormErrors('expenseForm');

    if (filterProgram) $('#modalProgramId').val(filterProgram);
    loadFYDropdown(filterFy || 0, function() {
        loadHeadsDropdown(filterFy || 0, 0);
    });
    new bootstrap.Modal('#expenseModal').show();
});

function editExp(id) {
    showLoading();
    $.ajax({
        url:      EXP_AJAX,
        type:     'GET',
        data:     { action: 'get', id: id },
        dataType: 'json',
        success: function(res) {
            hideLoading();
            if (res.status !== 'success') { toastError(res.message); return; }
            const d = res.data;
            $('#expenseModalLabel').html('<i class="bi bi-pencil me-2"></i>Edit Program Expense');
            $('#expenseId').val(d.id);
            $('#modalProgramId').val(d.program_id);
            $('#expenseDate').val(d.expense_date);
            $('#expenseAmount').val(d.amount);
            $('#modalExpenseItem').val(d.expense_item || '');
            $('#modalAllocationType').val(d.allocation_type || 'Student-wise');
            $('#expenseDesc').val(d.description || '');
            clearFormErrors('expenseForm');
            loadFYDropdown(d.financial_year_id, function() {
                loadHeadsDropdown(d.financial_year_id, d.expense_head_id);
            });
            new bootstrap.Modal('#expenseModal').show();
        },
        error: function() { hideLoading(); toastError('Failed to fetch record.'); }
    });
}

$('#expenseForm').on('submit', function(e) {
    e.preventDefault();
    clearFormErrors('expenseForm');
    if (!validateForm('expenseForm')) { toastWarning('Please fill all required fields.'); return; }

    showLoading();
    $.ajax({
        url:      EXP_AJAX,
        type:     'POST',
        data:     $(this).serialize(),
        dataType: 'json',
        success: function(res) {
            hideLoading();
            if (res.status === 'validation') {
                $.each(res.errors, (f, m) => setFieldError(f, m));
                toastWarning('Please fix the errors.');
                return;
            }
            if (res.status !== 'success') { toastError(res.message); return; }
            bootstrap.Modal.getInstance('#expenseModal').hide();
            toastSuccess(res.message);
            expTable.ajax.reload(null, false);
        },
        error: function() { hideLoading(); toastError('Server error. Please try again.'); }
    });
});

function deleteExp(id) {
    confirmDelete(`This expense record will be permanently deleted.`).then(function(r) {
        if (!r.isConfirmed) return;
        showLoading();
        $.ajax({
            url:      EXP_AJAX,
            type:     'POST',
            data:     { action: 'delete', id: id },
            dataType: 'json',
            success: function(res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') expTable.ajax.reload(null, false);
            },
            error: function() { hideLoading(); toastError('Server error.'); }
        });
    });
}

$('#fyFilter').on('change', function() {
    filterFy   = $(this).val();
    filterHead = '';
    const headSel = $('#headFilter').empty().append('<option value="">All Heads</option>');
    if (filterFy) {
        $.ajax({
            url:      EXP_AJAX + '?action=get_heads_by_fy&fy_id=' + filterFy,
            type:     'GET',
            dataType: 'json',
            success: function(res) {
                if (res.status === 'success') {
                    $.each(res.data, function(i, h) {
                        headSel.append($('<option>').val(h.id).text(h.expense_head));
                    });
                }
                headSel.prop('disabled', false);
            }
        });
    } else {
        headSel.prop('disabled', true);
    }
    initExpTable();
});

$('#headFilter').on('change', function() { filterHead = $(this).val(); initExpTable(); });
$('#programFilter').on('change', function() { filterProgram = $(this).val(); initExpTable(); });

$('#btnRefresh').on('click', function() {
    if (expTable) expTable.ajax.reload(null, false);
    toastSuccess('Table refreshed.');
});

/* ── Import from CSV / Excel ────────────────────────────────── */
$('#btnImportExpense').on('click', function() {
    $('#importForm')[0].reset();
    $('#importResult').empty();
    new bootstrap.Modal('#importModal').show();
});

$('#importForm').on('submit', function(e) {
    e.preventDefault();
    const fileInput = document.getElementById('importFile');
    if (!fileInput.files.length) { toastWarning('Please choose a file.'); return; }

    const fd = new FormData();
    fd.append('action', 'import');
    fd.append('import_file', fileInput.files[0]);

    showLoading();
    $.ajax({
        url: EXP_AJAX,
        type: 'POST',
        data: fd,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function(res) {
            hideLoading();
            if (res.status !== 'success') { toastError(res.message); return; }
            let html = `<div class="alert alert-success py-2 mb-2">${escHtml(res.message)}</div>`;
            if (res.created && res.created.length) {
                html += '<div class="alert alert-info py-2 mb-2"><strong>New master records created:</strong><ul class="mb-0 ps-3">';
                res.created.forEach(c => html += `<li>${escHtml(c)}</li>`);
                html += '</ul></div>';
            }
            if (res.errors && res.errors.length) {
                html += '<div class="alert alert-warning py-2 mb-0"><strong>Skipped rows:</strong><ul class="mb-0 ps-3">';
                res.errors.forEach(err => html += `<li>${escHtml(err)}</li>`);
                html += '</ul></div>';
            }
            $('#importResult').html(html);
            toastSuccess(res.message);
            expTable.ajax.reload(null, false);
        },
        error: function() { hideLoading(); toastError('Server error during import.'); }
    });
});

$(document).ready(function() {
    $('#headFilter').prop('disabled', true);
    initExpTable();
});

<?php
$inlineJs = ob_get_clean();
require_once ROOT_PATH . '/includes/footer.php';
?>
