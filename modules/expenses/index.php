<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Expenses';
$currentPage = 'expenses';

$db     = Database::getConnection();
$fyList = $db->query(
    "SELECT id, finance_year FROM mst_financial_year WHERE active = 1 ORDER BY finance_year DESC"
)->fetchAll();

require_once ROOT_PATH . '/includes/header.php';
$base = APP_BASE;
?>

<!-- ── Page Header ──────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title">
            <i class="bi bi-wallet2 text-primary me-2"></i>Expenses
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Expenses</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <select id="fyFilter" class="form-select form-select-sm" style="min-width:140px">
            <option value="">All FY</option>
            <?php foreach ($fyList as $fy): ?>
            <option value="<?= $fy['id'] ?>"><?= htmlspecialchars($fy['finance_year']) ?></option>
            <?php endforeach; ?>
        </select>
        <select id="headFilter" class="form-select form-select-sm" style="min-width:170px" disabled>
            <option value="">All Heads</option>
        </select>
        <div class="form-check form-switch mb-0 ms-1">
            <input class="form-check-input" type="checkbox" id="showArchived" role="switch">
            <label class="form-check-label small text-muted" for="showArchived">Show Backup</label>
        </div>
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
            <span id="tableViewLabel">Active Expenses</span>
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
                        <th>Expense Name</th>
                        <th width="130">Financial Year</th>
                        <th>Expense Head</th>
                        <th>Description</th>
                        <th class="text-center" width="110">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- ── Add / Edit Modal ─────────────────────────────────────── -->
<div class="modal fade" id="expenseModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="expenseModalLabel">
                    <i class="bi bi-wallet2 me-2"></i>Add Expense
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <form id="expenseForm" novalidate autocomplete="off">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="expenseId" value="0">

                <div class="modal-body p-4">
                    <div class="row g-3">

                        <div class="col-md-6">
                            <label for="modalFyId" class="form-label">
                                Financial Year <span class="text-danger">*</span>
                            </label>
                            <select id="modalFyId" name="financial_year_id" class="form-select" required>
                                <option value="">— Select Financial Year —</option>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-md-6">
                            <label for="modalHeadId" class="form-label">
                                Expense Head <span class="text-danger">*</span>
                            </label>
                            <select id="modalHeadId" name="expense_head_id" class="form-select" required disabled>
                                <option value="">— Select Expense Head —</option>
                            </select>
                            <div class="invalid-feedback"></div>
                            <div class="form-text" id="headHint">Select a financial year first.</div>
                        </div>

                        <div class="col-12">
                            <label for="expenseName" class="form-label">
                                Expense Name <span class="text-danger">*</span>
                            </label>
                            <input type="text" id="expenseName" name="name"
                                   class="form-control" maxlength="255"
                                   placeholder="e.g. Faculty Salary – June 2026" required>
                            <div class="invalid-feedback"></div>
                        </div>

                        <div class="col-12">
                            <label for="expenseDesc" class="form-label">Description</label>
                            <textarea id="expenseDesc" name="description"
                                      class="form-control" rows="3" maxlength="1000"
                                      placeholder="Optional notes…"></textarea>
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
$ajaxUrl = $base . '/modules/expenses/ajax.php';
?>
const EXP_AJAX = '<?= $ajaxUrl ?>';
let expTable   = null;
let filterFy   = '';
let filterHead = '';
let showTrash  = false;

function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}

/* ── DataTable ─────────────────────────────────────────────── */
function initExpTable() {
    if (expTable) { expTable.destroy(); $('#expensesTable').find('tbody').empty(); }

    let url = EXP_AJAX + '?action=list';
    if (showTrash)  url += '&trash=1';
    if (filterFy)   url += '&fy_id='   + filterFy;
    if (filterHead) url += '&head_id=' + filterHead;

    $('#tableViewLabel').text(showTrash ? 'Backup Expenses' : 'Active Expenses');

    expTable = $('#expensesTable').DataTable({
        ajax: { url, dataSrc: 'data', error: () => toastError('Failed to load data.') },
        order: [[2, 'desc'], [3, 'asc'], [1, 'asc']],
        columns: [
            { data: null, render: (d,t,r,m) => m.row + 1, orderable: false, className: 'text-muted' },
            {
                data: 'name',
                render: d => `<span class="fw-semibold"><i class="bi bi-receipt text-primary me-1"></i>${escHtml(d)}</span>`
            },
            {
                data: 'finance_year',
                render: d => `<span class="badge bg-primary-subtle text-primary fw-semibold px-2">${escHtml(d)}</span>`
            },
            {
                data: 'expense_head',
                render: d => `<span class="badge bg-success-subtle text-success fw-semibold px-2">${escHtml(d)}</span>`
            },
            {
                data: 'description',
                render: d => d ? `<span class="text-muted small">${escHtml(d)}</span>` : '<span class="text-muted">—</span>'
            },
            {
                data: null, orderable: false, className: 'text-center',
                render: (d,t,r) => showTrash
                    ? `<button class="btn btn-action btn-outline-success" onclick="restoreExp(${r.id})" title="Restore">
                           <i class="bi bi-arrow-counterclockwise"></i>
                       </button>`
                    : `<button class="btn btn-action btn-outline-primary me-1" onclick="editExp(${r.id})" title="Edit">
                           <i class="bi bi-pencil"></i>
                       </button>
                       <button class="btn btn-action btn-outline-danger" onclick="deleteExp(${r.id})" title="Delete">
                           <i class="bi bi-trash"></i>
                       </button>`
            }
        ]
    });
}

/* ── FY dropdown ───────────────────────────────────────────── */
function loadFYDropdown(selectedId, callback) {
    $.ajax({
        url: EXP_AJAX + '?action=get_fy_list', type: 'GET', dataType: 'json',
        success(res) {
            if (res.status !== 'success') return;
            const sel = $('#modalFyId').empty().append('<option value="">— Select Financial Year —</option>');
            $.each(res.data, (i, fy) => {
                const o = $('<option>').val(fy.id).text(fy.finance_year);
                if (parseInt(fy.id) === parseInt(selectedId)) o.prop('selected', true);
                sel.append(o);
            });
            if (callback) callback();
        }
    });
}

/* ── Expense Heads by FY ───────────────────────────────────── */
function loadHeadsDropdown(fyId, selectedId) {
    const sel  = $('#modalHeadId');
    const hint = $('#headHint');
    if (!fyId) {
        sel.empty().append('<option value="">— Select Expense Head —</option>').prop('disabled', true);
        hint.text('Select a financial year first.');
        return;
    }
    sel.prop('disabled', false); hint.text('Loading…');
    $.ajax({
        url: EXP_AJAX + '?action=get_heads_by_fy&fy_id=' + fyId, type: 'GET', dataType: 'json',
        success(res) {
            sel.empty().append('<option value="">— Select Expense Head —</option>');
            if (res.status === 'success' && res.data.length) {
                $.each(res.data, (i, h) => {
                    const o = $('<option>').val(h.id).text(h.expense_head);
                    if (parseInt(h.id) === parseInt(selectedId)) o.prop('selected', true);
                    sel.append(o);
                });
                hint.text(res.data.length + ' head(s) available.');
            } else {
                hint.text('No expense heads for this year.');
            }
        }
    });
}

$(document).on('change', '#modalFyId', function () { loadHeadsDropdown($(this).val(), 0); });

/* ── Add ───────────────────────────────────────────────────── */
$('#btnAddExpense').on('click', function () {
    $('#expenseModalLabel').html('<i class="bi bi-wallet2 me-2"></i>Add Expense');
    $('#expenseId').val('0');
    $('#expenseForm')[0].reset();
    clearFormErrors('expenseForm');
    loadFYDropdown(filterFy || 0, () => loadHeadsDropdown(filterFy || 0, 0));
    new bootstrap.Modal('#expenseModal').show();
});

/* ── Edit ──────────────────────────────────────────────────── */
function editExp(id) {
    showLoading();
    $.ajax({
        url: EXP_AJAX, type: 'GET', data: { action: 'get', id }, dataType: 'json',
        success(res) {
            hideLoading();
            if (res.status !== 'success') { toastError(res.message); return; }
            const d = res.data;
            $('#expenseModalLabel').html('<i class="bi bi-pencil me-2"></i>Edit Expense');
            $('#expenseId').val(d.id);
            $('#expenseName').val(d.name);
            $('#expenseDesc').val(d.description || '');
            clearFormErrors('expenseForm');
            loadFYDropdown(d.financial_year_id, () => loadHeadsDropdown(d.financial_year_id, d.expense_head_id));
            new bootstrap.Modal('#expenseModal').show();
        },
        error() { hideLoading(); toastError('Failed to fetch record.'); }
    });
}

/* ── Save ──────────────────────────────────────────────────── */
$('#expenseForm').on('submit', function (e) {
    e.preventDefault();
    clearFormErrors('expenseForm');
    if (!validateForm('expenseForm')) { toastWarning('Please fill all required fields.'); return; }
    showLoading();
    $.ajax({
        url: EXP_AJAX, type: 'POST', data: $(this).serialize(), dataType: 'json',
        success(res) {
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
        error() { hideLoading(); toastError('Server error.'); }
    });
});

/* ── Delete ───────────────────────────────────────────────── */
function deleteExp(id) {
    confirmDelete('This expense will be deleted. You can restore it later from backup.').then(r => {
        if (!r.isConfirmed) return;
        showLoading();
        $.ajax({
            url: EXP_AJAX, type: 'POST', data: { action: 'delete', id }, dataType: 'json',
            success(res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') expTable.ajax.reload(null, false);
            },
            error() { hideLoading(); toastError('Server error.'); }
        });
    });
}

/* ── Restore ───────────────────────────────────────────────── */
function restoreExp(id) {
    confirmRestore('This expense will be restored to active.').then(r => {
        if (!r.isConfirmed) return;
        showLoading();
        $.ajax({
            url: EXP_AJAX, type: 'POST', data: { action: 'restore', id }, dataType: 'json',
            success(res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') expTable.ajax.reload(null, false);
            },
            error() { hideLoading(); toastError('Server error.'); }
        });
    });
}

/* ── Filters ───────────────────────────────────────────────── */
$('#fyFilter').on('change', function () {
    filterFy = $(this).val(); filterHead = '';
    const headSel = $('#headFilter').empty().append('<option value="">All Heads</option>');
    if (filterFy) {
        $.ajax({
            url: EXP_AJAX + '?action=get_heads_by_fy&fy_id=' + filterFy, type: 'GET', dataType: 'json',
            success(res) {
                if (res.status === 'success') $.each(res.data, (i, h) => headSel.append($('<option>').val(h.id).text(h.expense_head)));
                headSel.prop('disabled', false);
            }
        });
    } else { headSel.prop('disabled', true); }
    initExpTable();
});

$('#headFilter').on('change', function () { filterHead = $(this).val(); initExpTable(); });

$('#showArchived').on('change', function () {
    showTrash = $(this).is(':checked');
    $('#btnAddExpense').prop('disabled', showTrash);
    initExpTable();
});

$('#btnRefresh').on('click', function () { if (expTable) expTable.ajax.reload(null, false); toastSuccess('Refreshed.'); });

$(document).ready(function () {
    $('#headFilter').prop('disabled', true);
    initExpTable();
});

<?php
$inlineJs = ob_get_clean();
require_once ROOT_PATH . '/includes/footer.php';
?>
