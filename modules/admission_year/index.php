<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Batch Year';
$currentPage = 'admission_year';

require_once ROOT_PATH . '/includes/header.php';
$base = APP_BASE;
?>

<!-- ── Page Header ──────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title">
            <i class="bi bi-calendar2-range text-primary me-2"></i>Batch Year Management
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Batch Year</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <button class="btn btn-primary btn-sm" id="btnAddYear">
            <i class="bi bi-plus-lg me-1"></i>Add Year
        </button>
    </div>
</div>

<!-- ── DataTable Card ─────────────────────────────────────────── -->
<div class="dt-card">
    <div class="dt-toolbar">
        <div class="dt-title">
            <i class="bi bi-table text-primary"></i>
            <span id="tableViewLabel">Active Batch Years</span>
        </div>
        <button class="btn btn-outline-secondary btn-sm" id="btnRefresh">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
    <div class="p-3">
        <div class="table-responsive">
            <table id="yearTable" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th width="60">#</th>
                        <th>Batch Year</th>
                        <th>Created By</th>
                        <th>Last Modified By</th>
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
     Modal — Add / Edit Batch Year
     ================================================================ -->
<div class="modal fade" id="yearModal" tabindex="-1" aria-labelledby="yearModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm" style="max-width:420px">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title" id="yearModalLabel">
                    <i class="bi bi-calendar2-plus me-2"></i>
                    <span id="modalTitleText">Add Batch Year</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="yearForm" novalidate autocomplete="off">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id"     id="yearId" value="0">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="admissionYear" class="form-label">
                            Batch Year <span class="text-danger">*</span>
                        </label>
                        <input type="text"
                               id="admissionYear"
                               name="admission_year"
                               class="form-control"
                               maxlength="20"
                               required
                               autofocus>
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
$ajaxUrl = $base . '/modules/admission_year/ajax.php';
?>
const YEAR_AJAX = '<?= $ajaxUrl ?>';
let yearTable   = null;
let showTrash   = false;

function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}
function escJs(str) { return (str || '').replace(/'/g, "\\'"); }

/* ── DataTable init ──────────────────────────────────────────── */
function initYearTable() {
    if (yearTable) { yearTable.destroy(); $('#yearTable').empty(); }

    const url = YEAR_AJAX + '?action=list' + (showTrash ? '&trash=1' : '');

    yearTable = $('#yearTable').DataTable({
        ajax: {
            url:     url,
            dataSrc: 'data',
            error: function() { toastError('Failed to load data.'); }
        },
        order: [[1, 'desc']],
        columns: [
            {
                data: null,
                render: (d, t, r, m) => m.row + 1,
                orderable: false,
                className: 'text-muted'
            },
            {
                data: 'admission_year',
                render: (d) =>
                    `<span class="fw-semibold fs-6">
                        <i class="bi bi-calendar2-range text-primary me-2"></i>${escHtml(d)}
                     </span>`
            },
            {
                data: 'created_by_name',
                render: (d) =>
                    `<span class="badge bg-secondary bg-opacity-10 text-secondary">
                        <i class="bi bi-person me-1"></i>${escHtml(d)}
                     </span>`
            },
            {
                data: 'updated_by_name',
                render: (d) =>
                    d !== '—'
                    ? `<span class="badge bg-secondary bg-opacity-10 text-secondary">
                           <i class="bi bi-person-check me-1"></i>${escHtml(d)}
                       </span>`
                    : '<span class="text-muted">—</span>'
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
                render: (d, t, r) => showTrash ? trashActions(r) : activeActions(r)
            }
        ]
    });
}

function activeActions(r) {
    return `
        <button class="btn btn-action btn-outline-primary me-1"
                onclick="editYear(${r.id})" title="Edit">
            <i class="bi bi-pencil"></i>
        </button>
        <button class="btn btn-action btn-outline-danger"
                onclick="deleteYear(${r.id}, '${escJs(r.admission_year)}')" title="Delete">
            <i class="bi bi-trash"></i>
        </button>`;
}

function trashActions(r) {
    return `
        <button class="btn btn-action btn-outline-success"
                onclick="restoreYear(${r.id}, '${escJs(r.admission_year)}')" title="Restore">
            <i class="bi bi-arrow-counterclockwise"></i>
        </button>`;
}

/* ── Add ─────────────────────────────────────────────────────── */
$('#btnAddYear').on('click', function() {
    $('#yearModalLabel').html('<i class="bi bi-calendar2-plus me-2"></i>Add Batch Year');
    $('#yearId').val('0');
    $('#yearForm')[0].reset();
    clearFormErrors('yearForm');
    new bootstrap.Modal('#yearModal').show();
    setTimeout(() => document.getElementById('admissionYear').focus(), 400);
});

/* ── Edit ────────────────────────────────────────────────────── */
function editYear(id) {
    showLoading();
    $.ajax({
        url:      YEAR_AJAX,
        type:     'GET',
        data:     { action: 'get', id: id },
        dataType: 'json',
        success: function(res) {
            hideLoading();
            if (res.status !== 'success') { toastError(res.message); return; }
            const d = res.data;
            $('#yearModalLabel').html('<i class="bi bi-pencil me-2"></i>Edit Batch Year');
            $('#yearId').val(d.id);
            $('#admissionYear').val(d.admission_year);
            clearFormErrors('yearForm');
            new bootstrap.Modal('#yearModal').show();
        },
        error: function() { hideLoading(); toastError('Failed to fetch record.'); }
    });
}

/* ── Save ────────────────────────────────────────────────────── */
$('#yearForm').on('submit', function(e) {
    e.preventDefault();
    clearFormErrors('yearForm');
    if (!validateForm('yearForm')) { toastWarning('Please fill all required fields.'); return; }

    showLoading();
    $.ajax({
        url:      YEAR_AJAX,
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
            bootstrap.Modal.getInstance('#yearModal').hide();
            toastSuccess(res.message);
            yearTable.ajax.reload(null, false);
        },
        error: function() { hideLoading(); toastError('Server error. Please try again.'); }
    });
});

/* ── Delete ──────────────────────────────────────────────────── */
function deleteYear(id, name) {
    confirmDelete(`"${name}" will be archived.`).then(function(r) {
        if (!r.isConfirmed) return;
        showLoading();
        $.ajax({
            url:      YEAR_AJAX,
            type:     'POST',
            data:     { action: 'delete', id: id },
            dataType: 'json',
            success: function(res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') yearTable.ajax.reload(null, false);
            },
            error: function() { hideLoading(); toastError('Server error.'); }
        });
    });
}

/* ── Restore ─────────────────────────────────────────────────── */
function restoreYear(id, name) {
    confirmRestore(`"${name}" will be made active again.`).then(function(r) {
        if (!r.isConfirmed) return;
        showLoading();
        $.ajax({
            url:      YEAR_AJAX,
            type:     'POST',
            data:     { action: 'restore', id: id },
            dataType: 'json',
            success: function(res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') yearTable.ajax.reload(null, false);
            },
            error: function() { hideLoading(); toastError('Server error.'); }
        });
    });
}


$('#btnRefresh').on('click', function() {
    if (yearTable) yearTable.ajax.reload(null, false);
    toastSuccess('Table refreshed.');
});

/* ── Boot ────────────────────────────────────────────────────── */
$(document).ready(function() { initYearTable(); });

<?php
$inlineJs = ob_get_clean();
require_once ROOT_PATH . '/includes/footer.php';
?>
