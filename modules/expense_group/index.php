<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Expense Groups';
$currentPage = 'expense_group';

$db = Database::getConnection();
// Fetch only root groups for the Parent dropdown (no nesting beyond 1 level)
$rootGroups = $db->query(
    "SELECT id, group_name FROM mst_expense_group WHERE parent_id IS NULL AND active = 1 ORDER BY group_name ASC"
)->fetchAll();

require_once ROOT_PATH . '/includes/header.php';
$base    = APP_BASE;
$ajaxUrl = $base . '/modules/expense_group/ajax.php';
?>

<!-- ── Page Header ──────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title">
            <i class="bi bi-diagram-3 text-primary me-2"></i>Expense Groups
        </h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Expense Groups</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2">
        <button class="btn btn-primary btn-sm" id="btnAdd">
            <i class="bi bi-plus-lg me-1"></i>Add Group
        </button>
    </div>
</div>

<!-- ── DataTable Card ─────────────────────────────────────────── -->
<div class="dt-card">
    <div class="dt-toolbar">
        <div class="dt-title">
            <i class="bi bi-diagram-3 text-primary"></i>
            <span>Expense Groups</span>
        </div>
        <button class="btn btn-outline-secondary btn-sm" id="btnRefresh">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
    </div>
    <div class="p-3">
        <div class="table-responsive">
            <table id="groupTable" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th width="50">#</th>
                        <th>Group Name</th>
                        <th width="200">Parent Group</th>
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
     Modal — Add / Edit Group
     ================================================================ -->
<div class="modal fade" id="groupModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered" style="max-width:480px">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header">
                <h5 class="modal-title" id="groupModalLabel">
                    <i class="bi bi-diagram-3 me-2"></i>Add Expense Group
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="groupForm" novalidate autocomplete="off">
                <input type="hidden" name="action" value="save">
                <input type="hidden" name="id" id="groupId" value="0">

                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label for="modalGroupName" class="form-label">
                            Group Name <span class="text-danger">*</span>
                        </label>
                        <input type="text" id="modalGroupName" name="group_name"
                               class="form-control" maxlength="255"
                               placeholder="e.g. Capital Expenditure" required>
                        <div class="invalid-feedback"></div>
                    </div>

                    <div class="mb-3">
                        <label for="modalParentId" class="form-label">
                            Parent Group <span class="text-muted fw-normal">(optional — for sub-groups)</span>
                        </label>
                        <select id="modalParentId" name="parent_id" class="form-select">
                            <option value="">— None (top-level group) —</option>
                            <?php foreach ($rootGroups as $g): ?>
                            <option value="<?= $g['id'] ?>"><?= htmlspecialchars($g['group_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text">Sub-groups appear indented under their parent in the Expense Head form.</div>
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
?>
const AJAX_URL = '<?= $ajaxUrl ?>';
let grpTable = null;

function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}
function escJs(str) { return (str || '').replace(/'/g, "\\'"); }

function initTable() {
    if (grpTable) { grpTable.destroy(); $('#groupTable').empty(); }
    grpTable = $('#groupTable').DataTable({
        ajax: { url: AJAX_URL + '?action=list', dataSrc: 'data', error: () => toastError('Failed to load data.') },
        order: [[1, 'asc']],
        columns: [
            { data: null, render: (d,t,r,m) => m.row + 1, orderable: false, className: 'text-muted' },
            {
                data: 'group_name',
                render: (d, t, r) => r.parent_id
                    ? `<span class="text-muted ms-3"><i class="bi bi-arrow-return-right me-1"></i></span><span class="fw-medium">${escHtml(d)}</span>`
                    : `<span class="fw-semibold"><i class="bi bi-folder text-warning me-2"></i>${escHtml(d)}</span>`
            },
            {
                data: 'parent_name',
                render: d => d
                    ? `<span class="badge bg-warning-subtle text-warning-emphasis border"><i class="bi bi-folder me-1"></i>${escHtml(d)}</span>`
                    : '<span class="text-muted small">—</span>'
            },
            {
                data: 'active', className: 'text-center',
                render: d => d == 1
                    ? '<span class="badge bg-success rounded-pill">Active</span>'
                    : '<span class="badge bg-secondary rounded-pill">Inactive</span>'
            },
            {
                data: null, orderable: false, className: 'text-center',
                render: (d, t, r) =>
                    `<button class="btn btn-action btn-outline-primary me-1" onclick="editGroup(${r.id})" title="Edit"><i class="bi bi-pencil"></i></button>
                     <button class="btn btn-action btn-outline-danger" onclick="deleteGroup(${r.id},'${escJs(r.group_name)}')" title="Delete"><i class="bi bi-trash"></i></button>`
            }
        ]
    });
}

$('#btnAdd').on('click', function() {
    $('#groupModalLabel').html('<i class="bi bi-diagram-3 me-2"></i>Add Expense Group');
    $('#groupId').val('0');
    $('#groupForm')[0].reset();
    clearFormErrors('groupForm');
    new bootstrap.Modal('#groupModal').show();
    setTimeout(() => document.getElementById('modalGroupName').focus(), 400);
});

function editGroup(id) {
    showLoading();
    $.ajax({
        url: AJAX_URL, type: 'GET', data: { action: 'get', id },
        dataType: 'json',
        success: function(res) {
            hideLoading();
            if (res.status !== 'success') { toastError(res.message); return; }
            const d = res.data;
            $('#groupModalLabel').html('<i class="bi bi-pencil me-2"></i>Edit Expense Group');
            $('#groupId').val(d.id);
            $('#modalGroupName').val(d.group_name);
            $('#modalParentId').val(d.parent_id || '');
            clearFormErrors('groupForm');
            new bootstrap.Modal('#groupModal').show();
        },
        error: () => { hideLoading(); toastError('Failed to fetch record.'); }
    });
}

$('#groupForm').on('submit', function(e) {
    e.preventDefault();
    clearFormErrors('groupForm');
    if (!validateForm('groupForm')) { toastWarning('Please fill all required fields.'); return; }
    showLoading();
    $.ajax({
        url: AJAX_URL, type: 'POST', data: $(this).serialize(), dataType: 'json',
        success: function(res) {
            hideLoading();
            if (res.status === 'validation') { $.each(res.errors, (f,m) => setFieldError(f,m)); toastWarning('Please fix the errors.'); return; }
            if (res.status !== 'success') { toastError(res.message); return; }
            bootstrap.Modal.getInstance('#groupModal').hide();
            toastSuccess(res.message);
            grpTable.ajax.reload(null, false);
        },
        error: () => { hideLoading(); toastError('Server error.'); }
    });
});

function deleteGroup(id, name) {
    confirmDelete(`"${name}" will be deleted.`).then(function(r) {
        if (!r.isConfirmed) return;
        showLoading();
        $.ajax({
            url: AJAX_URL, type: 'POST', data: { action: 'delete', id },
            dataType: 'json',
            success: function(res) {
                hideLoading();
                res.status === 'success' ? toastSuccess(res.message) : toastError(res.message);
                if (res.status === 'success') grpTable.ajax.reload(null, false);
            },
            error: () => { hideLoading(); toastError('Server error.'); }
        });
    });
}

$('#btnRefresh').on('click', function() {
    if (grpTable) grpTable.ajax.reload(null, false);
    toastSuccess('Table refreshed.');
});

$(document).ready(function() { initTable(); });
<?php
$inlineJs = ob_get_clean();
require_once ROOT_PATH . '/includes/footer.php';
?>
