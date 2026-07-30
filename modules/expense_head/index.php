<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Expense Head';
$currentPage = 'expense_head';

// Financial year filter list (server-side)
$db      = Database::getConnection();
$fyStmt  = $db->query(
    "SELECT id, finance_year FROM mst_financial_year WHERE active = 1 ORDER BY finance_year DESC"
);
$fyList  = $fyStmt->fetchAll();

require_once ROOT_PATH . '/includes/header.php';
$base = APP_BASE;
?>

<!-- ── Page Header ──────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title">
            <i class="bi bi-receipt text-primary me-2"></i>Expense Head Management
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Expense Head</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <!-- Financial Year filter -->
        <select id="fyFilter" class="form-select form-select-sm" style="min-width:150px">
            <option value="">All Financial Years</option>
            <?php foreach ($fyList as $fy): ?>
            <option value="<?= $fy['id'] ?>"><?= htmlspecialchars($fy['finance_year']) ?></option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary btn-sm" id="btnAddHead">
            <i class="bi bi-plus-lg me-1"></i>Add Expense Head
        </button>
    </div>
</div>

<!-- ── DataTable Card ─────────────────────────────────────────── -->
<div class="dt-card">
    <div class="dt-toolbar">
        <div class="dt-title">
            <i class="bi bi-table text-primary"></i>
            <span id="tableViewLabel">All Expense Heads</span>
        </div>
        <button class="btn btn-outline-secondary btn-sm" id="btnRefresh">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
    <div class="p-3">
        <div class="table-responsive">
            <table id="expenseHeadTable" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th width="60">#</th>
                        <th>Expense Head</th>
                        <th width="180">Exp Group</th>
                        <th width="150">Financial Year</th>
                        <th class="text-center" width="100">Status</th>
                        <th class="text-center" width="120">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- ================================================================
     Modal — Add / Edit Expense Head
     ================================================================ -->
<div class="modal fade" id="expenseHeadModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:460px">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title" id="expenseHeadModalLabel">
                    <i class="bi bi-receipt me-2"></i>
                    <span id="modalTitleText">Add Expense Head</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="expenseHeadForm" novalidate autocomplete="off">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id"     id="expenseHeadId" value="0">

                <div class="modal-body p-4">

                    <!-- Financial Year -->
                    <div class="mb-3">
                        <label for="modalFyId" class="form-label">
                            Financial Year <span class="text-danger">*</span>
                        </label>
                        <select id="modalFyId" name="financial_year_id" class="form-select" required>
                            <option value="">— Select Financial Year —</option>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>

                    <!-- Exp Group -->
                    <div class="mb-3">
                        <label for="modalGroupId" class="form-label">
                            Exp Group <span class="text-muted fw-normal">(optional)</span>
                        </label>
                        <select id="modalGroupId" name="expense_group_id" class="form-select">
                            <option value="">— None —</option>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>

                    <!-- Expense Head -->
                    <div class="mb-3">
                        <label for="expenseHead" class="form-label">
                            Expense Head <span class="text-danger">*</span>
                        </label>
                        <input type="text"
                               id="expenseHead"
                               name="expense_head"
                               class="form-control"
                               maxlength="255"
                               placeholder="e.g. Salary & Wages"
                               required>
                        <div class="invalid-feedback"></div>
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
$ajaxUrl = $base . '/modules/expense_head/ajax.php';
?>
const EH_AJAX      = '<?= $ajaxUrl ?>';
const EG_AJAX      = '<?= $base . '/modules/expense_group/ajax.php' ?>';
let ehTable        = null;
let filterFy       = '';

function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}
function escJs(str) { return (str || '').replace(/'/g, "\\'"); }

/* ── DataTable ───────────────────────────────────────────────── */
function initEHTable() {
    if (ehTable) { ehTable.destroy(); $('#expenseHeadTable').empty(); }

    let url = EH_AJAX + '?action=list';
    if (filterFy) url += '&fy_id=' + filterFy;

    ehTable = $('#expenseHeadTable').DataTable({
        ajax: {
            url:     url,
            dataSrc: 'data',
            error:   function() { toastError('Failed to load data.'); }
        },
        order: [[2, 'desc'], [1, 'asc']],
        columns: [
            {
                data: null,
                render: (d, t, r, m) => m.row + 1,
                orderable: false,
                className: 'text-muted'
            },
            {
                data: 'expense_head',
                render: (d) =>
                    `<span class="fw-medium">
                        <i class="bi bi-tag text-primary me-2"></i>${escHtml(d)}
                     </span>`
            },
            {
                data: 'group_name',
                render: (d) => d
                    ? `<span class="badge bg-warning-subtle text-warning-emphasis border"><i class="bi bi-folder me-1"></i>${escHtml(d)}</span>`
                    : '<span class="text-muted small">—</span>'
            },
            {
                data: 'finance_year',
                render: (d) =>
                    `<span class="badge bg-primary rounded-pill px-3">
                        <i class="bi bi-cash-coin me-1"></i>${escHtml(d)}
                     </span>`
            },
            {
                data: 'active',
                className: 'text-center',
                render: (d) => d == 1
                    ? '<span class="badge bg-success rounded-pill"><i class="bi bi-check-circle-fill me-1"></i>Active</span>'
                    : '<span class="badge bg-secondary rounded-pill"><i class="bi bi-archive-fill me-1"></i>Archived</span>'
            },
            {
                data: null,
                orderable: false,
                className: 'text-center',
                render: (d, t, r) =>
                    `<button class="btn btn-action btn-outline-primary me-1"
                             onclick="editEH(${r.id})" title="Edit">
                         <i class="bi bi-pencil"></i>
                     </button>
                     <button class="btn btn-action btn-outline-danger"
                             onclick="deleteEH(${r.id}, '${escJs(r.expense_head)}')" title="Archive">
                         <i class="bi bi-trash"></i>
                     </button>`
            }
        ]
    });
}

/* ── Load Group dropdown ─────────────────────────────────────── */
function loadGroupDropdown(selectedId) {
    $.ajax({
        url: EG_AJAX + '?action=get_tree', type: 'GET', dataType: 'json',
        success: function(res) {
            if (res.status !== 'success') return;
            const sel = $('#modalGroupId').empty().append('<option value="">— None —</option>');
            res.data.forEach(function(g) {
                const prefix = g.depth > 0 ? '   ↳ ' : '';
                const opt = $('<option>').val(g.id).text(prefix + g.label);
                if (parseInt(g.id) === parseInt(selectedId)) opt.prop('selected', true);
                sel.append(opt);
            });
        }
    });
}

/* ── Load FY dropdown ────────────────────────────────────────── */
function loadFYDropdown(selectedId) {
    selectedId = selectedId || 0;
    $.ajax({
        url:      EH_AJAX + '?action=get_fy_list',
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
        }
    });
}

/* ── Add ─────────────────────────────────────────────────────── */
$('#btnAddHead').on('click', function() {
    $('#expenseHeadModalLabel').html('<i class="bi bi-receipt me-2"></i>Add Expense Head');
    $('#expenseHeadId').val('0');
    $('#expenseHeadForm')[0].reset();
    clearFormErrors('expenseHeadForm');
    loadFYDropdown(filterFy || 0);
    loadGroupDropdown(0);
    new bootstrap.Modal('#expenseHeadModal').show();
    setTimeout(() => document.getElementById('expenseHead').focus(), 400);
});

/* ── Edit ────────────────────────────────────────────────────── */
function editEH(id) {
    showLoading();
    $.ajax({
        url:      EH_AJAX,
        type:     'GET',
        data:     { action: 'get', id: id },
        dataType: 'json',
        success: function(res) {
            hideLoading();
            if (res.status !== 'success') { toastError(res.message); return; }
            const d = res.data;
            $('#expenseHeadModalLabel').html('<i class="bi bi-pencil me-2"></i>Edit Expense Head');
            $('#expenseHeadId').val(d.id);
            $('#expenseHead').val(d.expense_head);
            clearFormErrors('expenseHeadForm');
            loadFYDropdown(d.financial_year_id);
            loadGroupDropdown(d.expense_group_id || 0);
            new bootstrap.Modal('#expenseHeadModal').show();
        },
        error: function() { hideLoading(); toastError('Failed to fetch record.'); }
    });
}

/* ── Save ────────────────────────────────────────────────────── */
$('#expenseHeadForm').on('submit', function(e) {
    e.preventDefault();
    clearFormErrors('expenseHeadForm');
    if (!validateForm('expenseHeadForm')) { toastWarning('Please fill all required fields.'); return; }

    showLoading();
    $.ajax({
        url:      EH_AJAX,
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
            bootstrap.Modal.getInstance('#expenseHeadModal').hide();
            toastSuccess(res.message);
            ehTable.ajax.reload(null, false);
        },
        error: function() { hideLoading(); toastError('Server error. Please try again.'); }
    });
});

/* ── Delete ──────────────────────────────────────────────────── */
function deleteEH(id, name) {
    confirmDelete(`"${name}" will be archived.`).then(function(r) {
        if (!r.isConfirmed) return;
        showLoading();
        $.ajax({
            url:      EH_AJAX,
            type:     'POST',
            data:     { action: 'delete', id: id },
            dataType: 'json',
            success: function(res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') ehTable.ajax.reload(null, false);
            },
            error: function() { hideLoading(); toastError('Server error.'); }
        });
    });
}

/* ── FY filter ───────────────────────────────────────────────── */
$('#fyFilter').on('change', function() {
    filterFy = $(this).val();
    const label = filterFy
        ? $(this).find('option:selected').text() + ' — Expense Heads'
        : 'All Expense Heads';
    $('#tableViewLabel').text(label);
    initEHTable();
});

/* ── Refresh ─────────────────────────────────────────────────── */
$('#btnRefresh').on('click', function() {
    if (ehTable) ehTable.ajax.reload(null, false);
    toastSuccess('Table refreshed.');
});

/* ── Boot ────────────────────────────────────────────────────── */
$(document).ready(function() { initEHTable(); });

<?php
$inlineJs = ob_get_clean();
require_once ROOT_PATH . '/includes/footer.php';
?>
