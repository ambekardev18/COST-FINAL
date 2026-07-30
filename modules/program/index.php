<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Program Management';
$currentPage = 'program';

// School filter dropdown (server-side for SEO/accessibility)
$db    = Database::getConnection();
$stmt  = $db->query(
    "SELECT id, school_name, short_name FROM mst_school WHERE active = 1 ORDER BY school_name"
);
$schools = $stmt->fetchAll();

require_once ROOT_PATH . '/includes/header.php';
$base = APP_BASE;
?>

<!-- ── Page Header ──────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title"><i class="bi bi-journal-bookmark text-primary me-2"></i>Program Management</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Programs</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 align-items-center flex-wrap">
        <!-- School filter -->
        <select id="schoolFilter" class="form-select form-select-sm" style="min-width:200px">
            <option value="">All Schools</option>
            <?php foreach ($schools as $s): ?>
            <option value="<?= $s['id'] ?>">
                <?= htmlspecialchars($s['short_name']) ?> — <?= htmlspecialchars($s['school_name']) ?>
            </option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn-primary btn-sm" id="btnAddProgram">
            <i class="bi bi-plus-lg me-1"></i>Add Program
        </button>
    </div>
</div>

<!-- ── DataTable Card ─────────────────────────────────────────── -->
<div class="dt-card">
    <div class="dt-toolbar">
        <div class="dt-title">
            <i class="bi bi-table text-primary"></i>
            <span id="tableViewLabel">Active Programs</span>
        </div>
        <button class="btn btn-outline-secondary btn-sm" id="btnRefresh">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
    <div class="p-3">
        <div class="table-responsive">
            <table id="programTable" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th width="50">#</th>
                        <th>Program Name</th>
                        <th>Code</th>
                        <th>School</th>
                        <th class="text-center" width="100">Type</th>
                        <th width="100">Duration</th>
                        <th class="text-center" width="90">Semesters</th>
                        <th width="110">Created</th>
                        <th class="text-center" width="110">Actions</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<!-- ================================================================
     Modal — Add / Edit Program
     ================================================================ -->
<div class="modal fade" id="programModal" tabindex="-1" aria-labelledby="programModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title" id="programModalLabel">
                    <i class="bi bi-journal-bookmark me-2"></i><span id="modalTitleText">Add Program</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <form id="programForm" novalidate autocomplete="off">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id"     id="programId" value="0">

                <div class="modal-body p-4">
                    <div class="row g-3">

                        <!-- School -->
                        <div class="col-12" id="schoolFieldWrap">
                            <label for="modalSchoolId" class="form-label">
                                School <span class="text-danger">*</span>
                            </label>
                            <select id="modalSchoolId" name="school_id" class="form-select" required>
                                <option value="">— Select School —</option>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <!-- Program Name -->
                        <div class="col-md-8">
                            <label for="programName" class="form-label">
                                Program Name <span class="text-danger">*</span>
                            </label>
                            <input type="text"
                                   id="programName"
                                   name="program_name"
                                   class="form-control"
                                   maxlength="150"
                                   placeholder="e.g. Bachelor of Technology - Computer Engineering"
                                   required>
                            <div class="invalid-feedback"></div>
                        </div>

                        <!-- Short Name -->
                        <div class="col-md-4">
                            <label for="progShortName" class="form-label">
                                Short Code <span class="text-danger">*</span>
                            </label>
                            <input type="text"
                                   id="progShortName"
                                   name="short_name"
                                   class="form-control"
                                   maxlength="50"
                                   placeholder="e.g. B.Tech CE"
                                   required>
                            <div class="invalid-feedback"></div>
                        </div>

                        <!-- Program Type -->
                        <div class="col-md-4">
                            <label for="programType" class="form-label">
                                Program Type <span class="text-danger">*</span>
                            </label>
                            <select id="programType" name="program_type" class="form-select" required>
                                <option value="">— Select Type —</option>
                                <option value="UG">UG — Undergraduate</option>
                                <option value="PG">PG — Postgraduate</option>
                                <option value="Integrated">Integrated</option>
                                <option value="PhD">PhD</option>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <!-- FRC -->
                        <div class="col-md-4">
                            <label for="isFrc" class="form-label">
                                FRC <span class="text-danger">*</span>
                            </label>
                            <select id="isFrc" name="is_frc" class="form-select" required>
                                <option value="0">No</option>
                                <option value="1">Yes</option>
                            </select>
                            <div class="invalid-feedback"></div>
                        </div>

                        <!-- Duration -->
                        <div class="col-md-4">
                            <label for="duration" class="form-label">
                                Duration (Years) <span class="text-danger">*</span>
                            </label>
                            <input type="number"
                                   id="duration"
                                   name="duration"
                                   class="form-control"
                                   min="1" max="10"
                                   placeholder="e.g. 4"
                                   required>
                            <div class="invalid-feedback"></div>
                            <div class="form-text">Enter number of years (1–10).</div>
                        </div>

                        <!-- Semesters -->
                        <div class="col-md-4">
                            <label for="semesters" class="form-label">
                                Semesters <span class="text-danger">*</span>
                            </label>
                            <input type="number"
                                   id="semesters"
                                   name="semesters"
                                   class="form-control"
                                   min="0" max="20"
                                   placeholder="e.g. 8"
                                   required>
                            <div class="invalid-feedback"></div>
                            <div class="form-text">Enter 0 for non-semester programs (e.g. PhD).</div>
                        </div>

                    </div>
                </div>

                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">
                        <i class="bi bi-x-lg me-1"></i>Cancel
                    </button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-check-lg me-1"></i>Save Program
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── JavaScript ─────────────────────────────────────────────── -->
<?php
ob_start();
$ajaxUrl = $base . '/modules/program/ajax.php';
?>
const PROG_AJAX  = '<?= $ajaxUrl ?>';
let progTable    = null;
let showTrash    = false;
let filterSchool = '';

const TYPE_BADGE = {
    UG: 'primary',
    PG: 'success',
    Integrated: 'warning',
    PhD: 'danger',
};

/* ── Helpers ─────────────────────────────────────────────────── */
function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}
function escJs(str) { return (str || '').replace(/'/g, "\\'"); }

function typeBadge(type) {
    const c = TYPE_BADGE[type] || 'secondary';
    return `<span class="badge bg-${c} badge-program-type">${escHtml(type)}</span>`;
}

/* ── DataTable init ──────────────────────────────────────────── */
function initProgTable() {
    if (progTable) { progTable.destroy(); $('#programTable').empty(); }

    let url = PROG_AJAX + '?action=list' + (showTrash ? '&trash=1' : '');
    if (filterSchool) url += '&school_id=' + filterSchool;

    progTable = $('#programTable').DataTable({
        ajax: {
            url:     url,
            dataSrc: 'data',
            error: function () { toastError('Failed to load data. Please refresh.'); }
        },
        order: [[3, 'asc'], [1, 'asc']],
        columns: [
            {
                data: null,
                render: (d, t, r, m) => m.row + 1,
                orderable: false,
                className: 'text-muted'
            },
            {
                data: 'program_name',
                render: (d) => `<span class="fw-medium">${escHtml(d)}</span>`
            },
            {
                data: 'short_name',
                render: (d) => `<code class="small">${escHtml(d)}</code>`
            },
            {
                data: 'school_name',
                render: (d, t, r) =>
                    `<span class="badge bg-secondary bg-opacity-10 text-secondary small">
                        ${escHtml(r.school_short)}
                     </span>
                     <div class="text-muted" style="font-size:.75rem">${escHtml(d)}</div>`
            },
            {
                data: 'program_type',
                className: 'text-center',
                render: (d, t, r) => typeBadge(d) + (r.is_frc ? ' <span class="badge bg-info badge-program-type">FRC</span>' : '')
            },
            {
                data: 'duration',
                className: 'text-muted small',
                render: (d) => d > 0 ? `${d} Yr${d > 1 ? 's' : ''}` : '—'
            },
            {
                data: 'semesters',
                className: 'text-center',
                render: (d) => d > 0
                    ? `<span class="fw-semibold">${d}</span>`
                    : `<span class="text-muted">—</span>`
            },
            { data: 'created_date', className: 'text-muted small' },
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
                onclick="editProgram(${r.id})" title="Edit">
            <i class="bi bi-pencil"></i>
        </button>
        <button class="btn btn-action btn-outline-danger"
                onclick="deleteProgram(${r.id}, '${escJs(r.program_name)}')" title="Delete">
            <i class="bi bi-trash"></i>
        </button>`;
}

function trashActions(r) {
    return `
        <button class="btn btn-action btn-outline-success"
                onclick="restoreProgram(${r.id}, '${escJs(r.program_name)}')" title="Restore">
            <i class="bi bi-arrow-counterclockwise"></i>
        </button>`;
}

/* ── FRC programs have no real school; auto-assign the FRC placeholder school ── */
const FRC_SCHOOL_ID = 1; // School of Engineering & Technology (SET) — canonical default for FRC programs

function toggleSchoolFieldForFrc() {
    const isFrc = $('#isFrc').val() === '1';
    $('#schoolFieldWrap').toggle(!isFrc);
    $('#modalSchoolId').prop('required', !isFrc);
    if (isFrc) {
        $('#modalSchoolId').val(FRC_SCHOOL_ID);
    } else if ($('#modalSchoolId').val() == FRC_SCHOOL_ID) {
        $('#modalSchoolId').val('');
    }
}

$('#isFrc').on('change', toggleSchoolFieldForFrc);

/* ── Load school dropdown into modal ─────────────────────────── */
function loadSchoolDropdown(selectedId) {
    selectedId = selectedId || 0;
    $.ajax({
        url:      PROG_AJAX,
        type:     'GET',
        data:     { action: 'get_schools' },
        dataType: 'json',
        success: function (res) {
            if (res.status !== 'success') return;
            const sel = $('#modalSchoolId').empty()
                .append('<option value="">— Select School —</option>');
            $.each(res.data, function (i, s) {
                const opt = $('<option>')
                    .val(s.id)
                    .text(s.short_name + ' — ' + s.school_name);
                if (parseInt(s.id) === parseInt(selectedId)) opt.prop('selected', true);
                sel.append(opt);
            });
            toggleSchoolFieldForFrc();
        }
    });
}

/* ── Open Add Modal ──────────────────────────────────────────── */
$('#btnAddProgram').on('click', function () {
    $('#programModalLabel').html('<i class="bi bi-journal-bookmark me-2"></i>Add New Program');
    $('#programId').val('0');
    $('#programForm')[0].reset();
    clearFormErrors('programForm');
    loadSchoolDropdown(filterSchool || 0);
    new bootstrap.Modal('#programModal').show();
});

/* ── Edit Program ────────────────────────────────────────────── */
function editProgram(id) {
    showLoading();
    $.ajax({
        url:      PROG_AJAX,
        type:     'GET',
        data:     { action: 'get', id: id },
        dataType: 'json',
        success: function (res) {
            hideLoading();
            if (res.status !== 'success') { toastError(res.message); return; }
            const d = res.data;

            $('#programModalLabel').html('<i class="bi bi-pencil me-2"></i>Edit Program');
            $('#programId').val(d.id);
            $('#programName').val(d.program_name);
            $('#progShortName').val(d.short_name);
            $('#programType').val(d.program_type);
            $('#isFrc').val(d.is_frc ? '1' : '0');
            $('#duration').val(d.duration);
            $('#semesters').val(d.semesters);
            clearFormErrors('programForm');

            loadSchoolDropdown(d.school_id);
            new bootstrap.Modal('#programModal').show();
        },
        error: function () { hideLoading(); toastError('Failed to fetch record.'); }
    });
}

/* ── Save Form ───────────────────────────────────────────────── */
$('#programForm').on('submit', function (e) {
    e.preventDefault();
    clearFormErrors('programForm');

    if (!validateForm('programForm')) {
        toastWarning('Please fill all required fields.');
        return;
    }

    showLoading();
    $.ajax({
        url:      PROG_AJAX,
        type:     'POST',
        data:     $(this).serialize(),
        dataType: 'json',
        success: function (res) {
            hideLoading();
            if (res.status === 'validation') {
                $.each(res.errors, function (f, m) { setFieldError(f, m); });
                toastWarning('Please fix the highlighted errors.');
                return;
            }
            if (res.status !== 'success') { toastError(res.message); return; }
            bootstrap.Modal.getInstance('#programModal').hide();
            toastSuccess(res.message);
            progTable.ajax.reload(null, false);
        },
        error: function () { hideLoading(); toastError('Server error. Please try again.'); }
    });
});

/* ── Delete ──────────────────────────────────────────────────── */
function deleteProgram(id, name) {
    confirmDelete(`"${name}" will be archived.`).then(function (r) {
        if (!r.isConfirmed) return;
        showLoading();
        $.ajax({
            url:      PROG_AJAX,
            type:     'POST',
            data:     { action: 'delete', id: id },
            dataType: 'json',
            success: function (res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') progTable.ajax.reload(null, false);
            },
            error: function () { hideLoading(); toastError('Server error.'); }
        });
    });
}

/* ── Restore ─────────────────────────────────────────────────── */
function restoreProgram(id, name) {
    confirmRestore(`"${name}" will be made active again.`).then(function (r) {
        if (!r.isConfirmed) return;
        showLoading();
        $.ajax({
            url:      PROG_AJAX,
            type:     'POST',
            data:     { action: 'restore', id: id },
            dataType: 'json',
            success: function (res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') progTable.ajax.reload(null, false);
            },
            error: function () { hideLoading(); toastError('Server error.'); }
        });
    });
}


/* ── School filter ───────────────────────────────────────────── */
$('#schoolFilter').on('change', function () {
    filterSchool = $(this).val();
    initProgTable();
});

/* ── Refresh ─────────────────────────────────────────────────── */
$('#btnRefresh').on('click', function () {
    if (progTable) progTable.ajax.reload(null, false);
    toastSuccess('Table refreshed.');
});

/* ── Boot ────────────────────────────────────────────────────── */
$(document).ready(function () { initProgTable(); });

<?php
$inlineJs = ob_get_clean();
require_once ROOT_PATH . '/includes/footer.php';
?>
