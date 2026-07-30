<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'School Management';
$currentPage = 'school';

require_once ROOT_PATH . '/includes/header.php';
$base = APP_BASE;
?>

<!-- ── Page Header ──────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title"><i class="bi bi-building text-primary me-2"></i>School Management</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Schools</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <button class="btn btn-primary btn-sm" id="btnAddSchool">
            <i class="bi bi-plus-lg me-1"></i>Add School
        </button>
    </div>
</div>

<!-- ── DataTable Card ─────────────────────────────────────────── -->
<div class="dt-card">
    <div class="dt-toolbar">
        <div class="dt-title">
            <i class="bi bi-table text-primary"></i>
            <span id="tableViewLabel">Active Schools</span>
        </div>
        <button class="btn btn-outline-secondary btn-sm" id="btnRefresh">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
    <div class="p-3">
        <div class="table-responsive">
            <table id="schoolTable" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th width="50">#</th>
                        <th>School Name</th>
                        <th>Short Code</th>
                        <th class="text-center" width="110">Programs</th>
                        <th width="130">Created</th>
                        <th width="160">Last Updated</th>
                        <th class="text-center" width="130">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- ================================================================
     Modal — Add / Edit School
     ================================================================ -->
<div class="modal fade" id="schoolModal" tabindex="-1" aria-labelledby="schoolModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title" id="schoolModalLabel">
                    <i class="bi bi-building me-2"></i><span id="modalTitleText">Add School</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="schoolForm" novalidate autocomplete="off">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id"     id="schoolId" value="0">

                <div class="modal-body p-4">
                    <!-- School Name -->
                    <div class="mb-3">
                        <label for="schoolName" class="form-label">
                            School Name <span class="text-danger">*</span>
                        </label>
                        <input type="text"
                               id="schoolName"
                               name="school_name"
                               class="form-control"
                               maxlength="150"
                               placeholder="e.g. School of Engineering & Technology"
                               required>
                        <div class="invalid-feedback"></div>
                    </div>
                    <!-- Short Name -->
                    <div class="mb-3">
                        <label for="shortName" class="form-label">
                            Short Code <span class="text-danger">*</span>
                        </label>
                        <input type="text"
                               id="shortName"
                               name="short_name"
                               class="form-control"
                               maxlength="50"
                               placeholder="e.g. SET"
                               required>
                        <div class="invalid-feedback"></div>
                        <div class="form-text">Abbreviation used in reports and listings.</div>
                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1"></i>Cancel
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm" id="btnSaveSchool">
                        <i class="bi bi-check-lg me-1"></i>Save School
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── JavaScript ─────────────────────────────────────────────── -->
<?php
ob_start();
$ajaxUrl = $base . '/modules/school/ajax.php';
?>
const SCHOOL_AJAX = '<?= $ajaxUrl ?>';
let schoolTable   = null;
let showTrash     = false;

/* ── DataTable init ──────────────────────────────────────────── */
function initSchoolTable() {
    if (schoolTable) {
        schoolTable.destroy();
        $('#schoolTable').empty();
    }

    const url = SCHOOL_AJAX + '?action=list' + (showTrash ? '&trash=1' : '');

    schoolTable = $('#schoolTable').DataTable({
        ajax: {
            url:      url,
            dataSrc:  'data',
            error: function () { toastError('Failed to load data. Please refresh.'); }
        },
        order: [[1, 'asc']],
        columns: [
            {
                data: null,
                render: (d, t, r, meta) => meta.row + 1,
                orderable: false,
                className: 'text-muted'
            },
            {
                data: 'school_name',
                render: (d) => `<span class="fw-medium">${escHtml(d)}</span>`
            },
            {
                data: 'short_name',
                render: (d) => `<span class="badge bg-primary bg-opacity-10 text-primary fw-semibold">${escHtml(d)}</span>`
            },
            {
                data: 'program_count',
                className: 'text-center',
                render: (d) => d > 0
                    ? `<span class="badge bg-success rounded-pill">${d}</span>`
                    : `<span class="badge bg-secondary rounded-pill">0</span>`
            },
            { data: 'created_date', className: 'text-muted small' },
            { data: 'updated_date', className: 'text-muted small' },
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
        <button class="btn btn-action btn-outline-primary me-1" onclick="editSchool(${r.id})" title="Edit">
            <i class="bi bi-pencil"></i>
        </button>
        <button class="btn btn-action btn-outline-danger" onclick="deleteSchool(${r.id}, '${escJs(r.school_name)}')" title="Delete">
            <i class="bi bi-trash"></i>
        </button>`;
}

function trashActions(r) {
    return `
        <button class="btn btn-action btn-outline-success" onclick="restoreSchool(${r.id}, '${escJs(r.school_name)}')" title="Restore">
            <i class="bi bi-arrow-counterclockwise"></i>
        </button>`;
}

/* ── Escaping helpers ───────────────────────────────────────── */
function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}
function escJs(str) { return (str || '').replace(/'/g, "\\'"); }

/* ── Open Add Modal ──────────────────────────────────────────── */
$('#btnAddSchool').on('click', function () {
    $('#schoolModalLabel .modal-title, #modalTitleText').text('Add School');
    $('#schoolModalLabel').html('<i class="bi bi-building me-2"></i>Add New School');
    $('#schoolId').val('0');
    $('#schoolForm')[0].reset();
    clearFormErrors('schoolForm');
    new bootstrap.Modal('#schoolModal').show();
});

/* ── Edit School ─────────────────────────────────────────────── */
function editSchool(id) {
    showLoading();
    $.ajax({
        url:      SCHOOL_AJAX,
        type:     'GET',
        data:     { action: 'get', id: id },
        dataType: 'json',
        success: function (res) {
            hideLoading();
            if (res.status !== 'success') { toastError(res.message); return; }
            const d = res.data;
            $('#schoolModalLabel').html('<i class="bi bi-pencil me-2"></i>Edit School');
            $('#schoolId').val(d.id);
            $('#schoolName').val(d.school_name);
            $('#shortName').val(d.short_name);
            clearFormErrors('schoolForm');
            new bootstrap.Modal('#schoolModal').show();
        },
        error: function () { hideLoading(); toastError('Failed to fetch record.'); }
    });
}

/* ── Save Form ───────────────────────────────────────────────── */
$('#schoolForm').on('submit', function (e) {
    e.preventDefault();
    clearFormErrors('schoolForm');

    if (!validateForm('schoolForm')) {
        toastWarning('Please fill all required fields.');
        return;
    }

    const data = $(this).serialize();
    showLoading();

    $.ajax({
        url:      SCHOOL_AJAX,
        type:     'POST',
        data:     data,
        dataType: 'json',
        success: function (res) {
            hideLoading();
            if (res.status === 'validation') {
                $.each(res.errors, function (field, msg) { setFieldError(field, msg); });
                toastWarning('Please fix the errors below.');
                return;
            }
            if (res.status !== 'success') { toastError(res.message); return; }
            bootstrap.Modal.getInstance('#schoolModal').hide();
            toastSuccess(res.message);
            schoolTable.ajax.reload(null, false);
        },
        error: function () { hideLoading(); toastError('Server error. Please try again.'); }
    });
});

/* ── Delete ──────────────────────────────────────────────────── */
function deleteSchool(id, name) {
    confirmDelete(`"${name}" will be archived.`).then(function (result) {
        if (!result.isConfirmed) return;
        showLoading();
        $.ajax({
            url:      SCHOOL_AJAX,
            type:     'POST',
            data:     { action: 'delete', id: id },
            dataType: 'json',
            success: function (res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') schoolTable.ajax.reload(null, false);
            },
            error: function () { hideLoading(); toastError('Server error.'); }
        });
    });
}

/* ── Restore ─────────────────────────────────────────────────── */
function restoreSchool(id, name) {
    confirmRestore(`"${name}" will be made active again.`).then(function (result) {
        if (!result.isConfirmed) return;
        showLoading();
        $.ajax({
            url:      SCHOOL_AJAX,
            type:     'POST',
            data:     { action: 'restore', id: id },
            dataType: 'json',
            success: function (res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') schoolTable.ajax.reload(null, false);
            },
            error: function () { hideLoading(); toastError('Server error.'); }
        });
    });
}


$('#btnRefresh').on('click', function () {
    if (schoolTable) schoolTable.ajax.reload(null, false);
    toastSuccess('Table refreshed.');
});

/* ── Boot ────────────────────────────────────────────────────── */
$(document).ready(function () { initSchoolTable(); });

<?php
$inlineJs = ob_get_clean();
require_once ROOT_PATH . '/includes/footer.php';
?>
