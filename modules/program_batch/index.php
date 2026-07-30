<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Program Batch';
$currentPage = 'program_batch';

require_once ROOT_PATH . '/includes/header.php';
$base = APP_BASE;

$db = Database::getConnection();

$rows = $db->query("
    SELECT pb.id, p.program_name, by2.admission_year AS batch_year,
           fy.finance_year, pb.student_count, pb.fees, pb.active
    FROM mst_program_batch  pb
    JOIN mst_program        p   ON p.id   = pb.program_id
    JOIN mst_batch_year     by2 ON by2.id = pb.admission_year_id
    JOIN mst_financial_year fy  ON fy.id  = pb.financial_year_id
    ORDER BY by2.admission_year DESC, p.program_name
")->fetchAll();

$programs = $db->query("SELECT id, program_name FROM mst_program        WHERE active = 1 ORDER BY program_name")->fetchAll();
$byears   = $db->query("SELECT id, admission_year FROM mst_batch_year   WHERE active = 1 ORDER BY admission_year DESC")->fetchAll();
$fyears   = $db->query("SELECT id, finance_year FROM mst_financial_year WHERE active = 1 ORDER BY finance_year DESC")->fetchAll();
?>

<div class="page-header">
    <div>
        <h4 class="page-title"><i class="bi bi-people text-primary me-2"></i>Program Batch</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Program Batch</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalImportPB">
            <i class="bi bi-upload me-1"></i>Import
        </button>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAddPB">
            <i class="bi bi-plus-lg me-1"></i>Add Program Batch
        </button>
    </div>
</div>

<div class="dt-card">
    <div class="dt-toolbar">
        <span class="dt-title"><i class="bi bi-table me-2 text-primary"></i>Program Batch List</span>
    </div>
    <div class="table-responsive p-3">
        <table class="table table-hover align-middle" id="tblPB">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Program</th>
                    <th>Batch Year</th>
                    <th>Finance Year</th>
                    <th>Students</th>
                    <th>Fees (₹)</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $i => $r): ?>
                <tr>
                    <td><?= $i + 1 ?></td>
                    <td><?= htmlspecialchars($r['program_name']) ?></td>
                    <td><?= htmlspecialchars($r['batch_year']) ?></td>
                    <td><?= htmlspecialchars($r['finance_year']) ?></td>
                    <td><?= number_format($r['student_count']) ?></td>
                    <td><?= number_format((float)$r['fees'], 2) ?></td>
                    <td>
                        <?php if ($r['active']): ?>
                            <span class="badge bg-success-subtle text-success fw-semibold">Active</span>
                        <?php else: ?>
                            <span class="badge bg-danger-subtle text-danger fw-semibold">Inactive</span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <button class="btn btn-sm btn-outline-primary btn-action me-1"
                                onclick="editPB(<?= htmlspecialchars(json_encode($r)) ?>)" title="Edit">
                            <i class="bi bi-pencil"></i>
                        </button>
                        <button class="btn btn-sm btn-outline-danger btn-action"
                                onclick="deletePB(<?= $r['id'] ?>)" title="Delete">
                            <i class="bi bi-trash"></i>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add / Edit Modal -->
<div class="modal fade" id="modalAddPB" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="pbModalTitle"><i class="bi bi-plus-circle me-2"></i>Add Program Batch</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="pbId" value="0">
                <div class="mb-3">
                    <label class="form-label">Program <span class="text-danger">*</span></label>
                    <select class="form-select" id="pbProgram" required>
                        <option value="">— Select Program —</option>
                        <?php foreach ($programs as $p): ?>
                        <option value="<?= $p['id'] ?>"><?= htmlspecialchars($p['program_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="invalid-feedback">Please select a program.</div>
                </div>
                <div class="row g-3">
                    <div class="col-6">
                        <label class="form-label">Batch Year <span class="text-danger">*</span></label>
                        <select class="form-select" id="pbBYear" required>
                            <option value="">— Batch Year —</option>
                            <?php foreach ($byears as $by): ?>
                            <option value="<?= $by['id'] ?>"><?= htmlspecialchars($by['admission_year']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Required.</div>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Finance Year <span class="text-danger">*</span></label>
                        <select class="form-select" id="pbFYear" required>
                            <option value="">— Finance Year —</option>
                            <?php foreach ($fyears as $fy): ?>
                            <option value="<?= $fy['id'] ?>"><?= htmlspecialchars($fy['finance_year']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback">Required.</div>
                    </div>
                </div>
                <div class="row g-3 mt-0">
                    <div class="col-6">
                        <label class="form-label">Student Count <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="pbStudents" min="0" placeholder="e.g. 60" required>
                        <div class="invalid-feedback">Required.</div>
                    </div>
                    <div class="col-6">
                        <label class="form-label">Fees (₹) <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="pbFees" min="0" step="0.01" placeholder="e.g. 75000" required>
                        <div class="invalid-feedback">Required.</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" onclick="savePB()">
                    <i class="bi bi-check-lg me-1"></i>Save
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Import Modal -->
<div class="modal fade" id="modalImportPB" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-upload me-2"></i>Import Program Batches</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form id="pbImportForm" novalidate>
                <div class="modal-body">
                    <p class="text-muted small mb-3">
                        Upload a <strong>.csv</strong> or <strong>.xlsx</strong> file with columns:
                        Program, Batch Year, Finance Year, Student Count, Fees.
                        Program must match an existing program exactly. Unrecognized Batch Year/Finance Year values are created automatically.
                        <a href="ajax.php?action=template" class="d-block mt-1">
                            <i class="bi bi-download me-1"></i>Download template
                        </a>
                    </p>
                    <input type="file" id="pbImportFile" name="import_file" class="form-control" accept=".csv,.xlsx,text/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" required>
                    <div id="pbImportResult" class="mt-3 small"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-upload me-1"></i>Upload &amp; Import
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php
$inlineJs = <<<'JS'
$(function () { $('#tblPB').DataTable(); });

function savePB() {
    const id  = $('#pbId').val();
    const pid = $('#pbProgram').val(), by = $('#pbBYear').val(),
          fy  = $('#pbFYear').val(),   st = $('#pbStudents').val(), fe = $('#pbFees').val();
    let ok = true;
    if (!pid) { $('#pbProgram').addClass('is-invalid'); ok = false; }
    if (!by)  { $('#pbBYear').addClass('is-invalid');   ok = false; }
    if (!fy)  { $('#pbFYear').addClass('is-invalid');   ok = false; }
    if (!st)  { $('#pbStudents').addClass('is-invalid'); ok = false; }
    if (!fe)  { $('#pbFees').addClass('is-invalid');    ok = false; }
    if (!ok) return;
    showLoading();
    ajaxRequest('ajax.php', {
        action: id > 0 ? 'edit' : 'add',
        id, program_id: pid, admission_year_id: by,
        financial_year_id: fy, student_count: st, fees: fe
    })
    .done(r => { hideLoading(); r.success ? (toastSuccess(r.message), location.reload()) : toastError(r.message); })
    .fail(() => { hideLoading(); toastError('Server error.'); });
}

function editPB(r) {
    $('#pbId').val(r.id);
    $('#pbProgram').val(r.program_id);
    $('#pbBYear').val(r.admission_year_id);
    $('#pbFYear').val(r.financial_year_id);
    $('#pbStudents').val(r.student_count);
    $('#pbFees').val(r.fees);
    $('#pbModalTitle').html('<i class="bi bi-pencil me-2"></i>Edit Program Batch');
    new bootstrap.Modal('#modalAddPB').show();
}

function deletePB(id) {
    confirmDelete('This program batch will be removed.').then(res => {
        if (!res.isConfirmed) return;
        showLoading();
        ajaxRequest('ajax.php', { action: 'delete', id })
            .done(r => { hideLoading(); r.success ? (toastSuccess(r.message), location.reload()) : toastError(r.message); })
            .fail(() => { hideLoading(); toastError('Server error.'); });
    });
}

$('#pbProgram, #pbBYear, #pbFYear, #pbStudents, #pbFees').on('input change', function () {
    $(this).removeClass('is-invalid');
});

function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}

$('#modalImportPB').on('show.bs.modal', function () {
    $('#pbImportForm')[0].reset();
    $('#pbImportResult').empty();
});

$('#pbImportForm').on('submit', function (e) {
    e.preventDefault();
    const fileInput = document.getElementById('pbImportFile');
    if (!fileInput.files.length) { toastWarning('Please choose a file.'); return; }

    const fd = new FormData();
    fd.append('action', 'import');
    fd.append('import_file', fileInput.files[0]);

    showLoading();
    $.ajax({
        url: 'ajax.php',
        type: 'POST',
        data: fd,
        processData: false,
        contentType: false,
        dataType: 'json',
        success: function (res) {
            hideLoading();
            if (!res.success) { toastError(res.message); return; }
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
            $('#pbImportResult').html(html);
            toastSuccess(res.message);
            setTimeout(() => location.reload(), 1200);
        },
        error: function () { hideLoading(); toastError('Server error during import.'); }
    });
});
JS;
require_once ROOT_PATH . '/includes/footer.php';
