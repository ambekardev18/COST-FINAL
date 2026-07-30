<?php
declare(strict_types=1);

define('ROOT_PATH', dirname(__DIR__, 2));
require_once ROOT_PATH . '/config/database.php';
require_once ROOT_PATH . '/config/app.php';
require_once ROOT_PATH . '/config/auth.php';

$pageTitle   = 'Event Logs';
$currentPage = 'logs';

require_once ROOT_PATH . '/includes/header.php';
$base = APP_BASE;
?>

<!-- ── Page Header ──────────────────────────────────────────── -->
<div class="page-header">
    <div>
        <h4 class="page-title"><i class="bi bi-journal-text text-primary me-2"></i>Event Logs</h4>
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb">
                <li class="breadcrumb-item"><a href="<?= $base ?>/dashboard.php">Home</a></li>
                <li class="breadcrumb-item active">Event Logs</li>
            </ol>
        </nav>
    </div>
    <div class="d-flex gap-2 flex-wrap align-items-center">
        <button class="btn btn-outline-secondary btn-sm" id="btnRefresh">
            <i class="bi bi-arrow-clockwise me-1"></i>Refresh
        </button>
        <button class="btn btn-outline-danger btn-sm" id="btnClearAll">
            <i class="bi bi-trash me-1"></i>Clear All
        </button>
    </div>
</div>

<!-- ── Stat Cards ────────────────────────────────────────────── -->
<div class="row g-3 mb-4" id="logStats">
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm text-center p-3 h-100">
            <div class="text-muted small mb-1"><i class="bi bi-activity me-1"></i>Activity</div>
            <div class="fw-bold fs-3 text-primary" id="statActivity">—</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm text-center p-3 h-100">
            <div class="text-muted small mb-1"><i class="bi bi-shield-check me-1"></i>Audit</div>
            <div class="fw-bold fs-3 text-success" id="statAudit">—</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm text-center p-3 h-100">
            <div class="text-muted small mb-1"><i class="bi bi-box-arrow-in-right me-1"></i>Login</div>
            <div class="fw-bold fs-3 text-info" id="statLogin">—</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="card border-0 shadow-sm text-center p-3 h-100">
            <div class="text-muted small mb-1"><i class="bi bi-shield-exclamation me-1"></i>Security</div>
            <div class="fw-bold fs-3 text-danger" id="statFailed">—</div>
        </div>
    </div>
</div>

<!-- ── Log Table Card ─────────────────────────────────────────── -->
<div class="dt-card">
    <div class="dt-toolbar">
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <div class="dt-title">
                <i class="bi bi-table text-primary"></i>
                <span id="tableViewLabel">All Logs</span>
            </div>
            <!-- Tab filters -->
            <div class="btn-group btn-group-sm ms-2" role="group">
                <button type="button" class="btn btn-primary    log-tab active" data-type="all">All</button>
                <button type="button" class="btn btn-outline-primary    log-tab" data-type="activity">Activity</button>
                <button type="button" class="btn btn-outline-success   log-tab" data-type="audit">Audit</button>
                <button type="button" class="btn btn-outline-info      log-tab" data-type="login">Login</button>
                <button type="button" class="btn btn-outline-danger    log-tab" data-type="security">Security</button>
            </div>
        </div>
        <button class="btn btn-outline-secondary btn-sm" id="btnExport">
            <i class="bi bi-download me-1"></i>Export CSV
        </button>
    </div>
    <!-- General logs table (all / activity / audit / login) -->
    <div class="p-3" id="generalSection">
        <div class="table-responsive">
            <table id="logsTable" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th width="60">ID</th>
                        <th width="100">Type</th>
                        <th>Action</th>
                        <th>User</th>
                        <th width="80">Module</th>
                        <th>Description</th>
                        <th width="90">IP Address</th>
                        <th width="80" class="text-center">Status</th>
                        <th width="145">Date &amp; Time</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>

    <!-- Security logs table (dedicated view) -->
    <div class="p-3" id="securitySection" style="display:none">
        <div class="table-responsive">
            <table id="secTable" class="table table-hover align-middle w-100">
                <thead>
                    <tr>
                        <th width="60">ID</th>
                        <th width="80">User ID</th>
                        <th>User</th>
                        <th width="130">Event Type</th>
                        <th>Description</th>
                        <th width="110" class="text-center">Severity</th>
                        <th width="110">IP Address</th>
                        <th width="145">Timestamp</th>
                        <th width="90" class="text-center">Risk Score</th>
                    </tr>
                </thead>
                <tbody></tbody>
            </table>
        </div>
    </div>
</div>

<?php
ob_start();
$ajaxUrl = $base . '/modules/logs/ajax.php';
?>
const LOGS_AJAX  = '<?= $ajaxUrl ?>';
let logsTable    = null;
let secTable     = null;
let currentType  = 'all';

const TYPE_CONFIG = {
    activity: { badge: 'primary',   icon: 'activity'            },
    audit:    { badge: 'success',   icon: 'shield-check'        },
    login:    { badge: 'info',      icon: 'box-arrow-in-right'  },
    security: { badge: 'danger',    icon: 'shield-exclamation'  },
};

const STATUS_CONFIG = {
    success: { badge: 'success', icon: 'check-circle-fill'         },
    failed:  { badge: 'danger',  icon: 'x-circle-fill'             },
    warning: { badge: 'warning', icon: 'exclamation-triangle-fill' },
};

const SEVERITY_CONFIG = {
    low:      { badge: 'success', label: 'Low',      icon: 'shield'                },
    medium:   { badge: 'secondary', label: 'Medium',   icon: 'shield-half'            },
    high:     { badge: 'danger',   label: 'High',     icon: 'shield-exclamation'     },
    critical: { badge: 'danger',   label: 'Critical', icon: 'shield-fill-exclamation'},
};

function escHtml(str) {
    const d = document.createElement('div');
    d.appendChild(document.createTextNode(str || ''));
    return d.innerHTML;
}

function scoreColor(s) {
    if (s >= 60) return 'danger';
    if (s >= 40) return 'secondary';
    return 'success';
}

function scoreLabel(s) {
    if (s >= 80) return 'Critical';
    if (s >= 60) return 'High';
    if (s >= 40) return 'Medium';
    return 'Low';
}

/* ── Load stats ──────────────────────────────────────────────── */
function loadStats() {
    $.ajax({
        url:      LOGS_AJAX + '?action=stats',
        type:     'GET',
        dataType: 'json',
        headers:  { 'X-Requested-With': 'XMLHttpRequest' },
        success: function(res) {
            if (res.status !== 'success') return;
            const d = res.data;
            $('#statActivity').text(d.activity || 0);
            $('#statAudit').text(d.audit      || 0);
            $('#statLogin').text(d.login      || 0);
            $('#statFailed').text(d.security  || 0);
        }
    });
}

/* ── Init general DataTable ──────────────────────────────────── */
function initLogsTable(type) {
    currentType = type || 'all';
    if (logsTable) { logsTable.destroy(); logsTable = null; }

    logsTable = $('#logsTable').DataTable({
        ajax: {
            url:     LOGS_AJAX + '?action=list&type=' + currentType,
            dataSrc: 'data',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            error:   function() { toastError('Failed to load logs.'); }
        },
        order: [[0, 'desc']],
        pageLength: 25,
        columns: [
            { data: 'id', className: 'text-muted fw-bold' },
            {
                data: 'log_type',
                render: function(d) {
                    const c = TYPE_CONFIG[d] || { badge: 'secondary', icon: 'circle' };
                    return `<span class="badge bg-${c.badge} rounded-pill px-2 py-1" style="font-size:.72rem">
                                <i class="bi bi-${c.icon} me-1"></i>${d.charAt(0).toUpperCase() + d.slice(1)}
                            </span>`;
                }
            },
            { data: 'action',  render: (d) => `<span class="fw-medium">${escHtml(d)}</span>` },
            {
                data: 'user_name',
                render: (d, t, r) => {
                    const email = r.user_email
                        ? `<div class="text-muted" style="font-size:.72rem">${escHtml(r.user_email)}</div>`
                        : '';
                    return `<div class="fw-medium">${escHtml(d)}</div>${email}`;
                }
            },
            {
                data: 'module',
                render: (d) => d
                    ? `<span class="badge bg-secondary text-white text-capitalize">${escHtml(d)}</span>`
                    : '<span class="text-muted">—</span>'
            },
            {
                data: 'description',
                render: (d) => d
                    ? `<span class="small text-muted">${escHtml(d)}</span>`
                    : '<span class="text-muted">—</span>'
            },
            { data: 'ip_address', className: 'small text-muted', render: (d) => d || '—' },
            {
                data: 'status',
                className: 'text-center',
                render: function(d) {
                    const c = STATUS_CONFIG[d] || { badge: 'secondary', icon: 'circle' };
                    return `<span class="badge bg-${c.badge} rounded-pill">
                                <i class="bi bi-${c.icon} me-1"></i>${d}
                            </span>`;
                }
            },
            { data: 'created_at', className: 'small text-muted text-nowrap' }
        ]
    });
}

/* ── Init Security DataTable ─────────────────────────────────── */
function initSecTable() {
    if (secTable) { secTable.destroy(); secTable = null; }

    secTable = $('#secTable').DataTable({
        ajax: {
            url:     LOGS_AJAX + '?action=security_list',
            dataSrc: 'data',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            error:   function() { toastError('Failed to load security logs.'); }
        },
        order: [[7, 'desc']],
        pageLength: 25,
        columns: [
            {
                data: null,
                orderable: false,
                className: 'text-muted fw-bold',
                render: (d, t, r, m) => m.row + 1
            },
            {
                data: 'user_id',
                className: 'text-center',
                render: (d) => d
                    ? `<span class="badge bg-secondary rounded-pill">#${d}</span>`
                    : '<span class="text-muted">—</span>'
            },
            {
                data: 'user_name',
                render: (d, t, r) => {
                    const email = r.user_email
                        ? `<div class="text-muted" style="font-size:.72rem">${escHtml(r.user_email)}</div>`
                        : '';
                    return `<div class="fw-medium">${escHtml(d || '—')}</div>${email}`;
                }
            },
            {
                data: 'action',
                render: (d) =>
                    `<span class="badge bg-danger bg-opacity-10 text-danger border border-danger-subtle rounded-pill px-2">
                         <i class="bi bi-shield-exclamation me-1"></i>${escHtml(d)}
                     </span>`
            },
            {
                data: 'description',
                render: (d) => d
                    ? `<span class="small text-muted">${escHtml(d)}</span>`
                    : '<span class="text-muted">—</span>'
            },
            {
                data: 'severity',
                className: 'text-center',
                render: function(d) {
                    if (!d) return '<span class="text-muted">—</span>';
                    const c = SEVERITY_CONFIG[d] || { badge: 'secondary', label: d, icon: 'circle' };
                    return `<span class="badge bg-${c.badge} rounded-pill px-2 py-1">
                                <i class="bi bi-${c.icon} me-1"></i>${c.label}
                            </span>`;
                }
            },
            { data: 'ip_address', className: 'small text-muted font-monospace', render: (d) => d || '—' },
            { data: 'created_at', className: 'small text-muted text-nowrap' },
            {
                data: 'score',
                className: 'text-center',
                render: function(d) {
                    const s   = parseInt(d) || 0;
                    const col = scoreColor(s);
                    const lbl = scoreLabel(s);
                    const colorMap = { success:'#198754', secondary:'#6c757d', danger:'#dc3545' };
                    const hex = colorMap[col] || '#6c757d';
                    return `<div class="d-flex flex-column align-items-center gap-1">
                                <div style="width:44px;height:44px;border-radius:50%;
                                            background:conic-gradient(${hex} ${s}%, #e9ecef ${s}%);
                                            display:flex;align-items:center;justify-content:center">
                                    <div style="width:30px;height:30px;border-radius:50%;background:#fff;
                                                display:flex;align-items:center;justify-content:center">
                                        <span style="font-size:.7rem;font-weight:700;color:${hex}">${s}</span>
                                    </div>
                                </div>
                                <small style="font-size:.65rem;font-weight:600;letter-spacing:.04em;color:${hex}">${lbl} RISK</small>
                            </div>`;
                }
            }
        ]
    });
}

/* ── Tab switching ───────────────────────────────────────────── */
$(document).on('click', '.log-tab', function() {
    const type  = $(this).data('type');
    const label = type === 'all' ? 'All Logs' : type.charAt(0).toUpperCase() + type.slice(1) + ' Logs';

    // Update button styles
    $('.log-tab').each(function() {
        const t   = $(this).data('type');
        const map = { activity:'outline-primary', audit:'outline-success',
                      login:'outline-info', security:'outline-danger', all:'outline-primary' };
        $(this).removeClass().addClass('btn btn-sm btn-' + (map[t] || 'outline-secondary') + ' log-tab');
    });
    const activeMap = { activity:'btn-primary', audit:'btn-success',
                        login:'btn-info', security:'btn-danger', all:'btn-primary' };
    $(this).removeClass().addClass('btn btn-sm ' + (activeMap[type] || 'btn-primary') + ' log-tab active');

    $('#tableViewLabel').text(label);

    if (type === 'security') {
        $('#generalSection').hide();
        $('#securitySection').show();
        initSecTable();
    } else {
        $('#securitySection').hide();
        $('#generalSection').show();
        initLogsTable(type);
    }
});

/* ── Refresh ─────────────────────────────────────────────────── */
$('#btnRefresh').on('click', function() {
    loadStats();
    if (currentType === 'security') {
        if (secTable) secTable.ajax.reload(null, false);
    } else {
        if (logsTable) logsTable.ajax.reload(null, false);
    }
    toastSuccess('Logs refreshed.');
});

/* ── Clear All ───────────────────────────────────────────────── */
$('#btnClearAll').on('click', function() {
    Swal.fire({
        title: 'Clear All Logs?',
        text:  'This will permanently delete ALL event log records.',
        icon:  'warning',
        showCancelButton:   true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor:  '#6c757d',
        confirmButtonText:  'Yes, Clear All',
        reverseButtons:     true,
    }).then(function(result) {
        if (!result.isConfirmed) return;
        showLoading();
        $.ajax({
            url:      LOGS_AJAX + '?action=clear',
            type:     'POST',
            data:     { type: 'all' },
            dataType: 'json',
            headers:  { 'X-Requested-With': 'XMLHttpRequest' },
            success: function(res) {
                hideLoading();
                if (res.status === 'success') {
                    toastSuccess(res.message);
                    loadStats();
                    if (currentType === 'security') { if (secTable) secTable.ajax.reload(null, false); }
                    else                            { if (logsTable) logsTable.ajax.reload(null, false); }
                } else {
                    toastError(res.message);
                }
            },
            error: function() { hideLoading(); toastError('Server error.'); }
        });
    });
});

/* ── Export CSV ──────────────────────────────────────────────── */
$('#btnExport').on('click', function() {
    let rows, header, csv;

    if (currentType === 'security' && secTable) {
        rows   = secTable.rows({ search: 'applied' }).data().toArray();
        header = ['ID','UserID','User','Email','EventType','Description','Severity','IP','Timestamp','Score','RiskLevel'];
        csv    = [header.join(',')];
        rows.forEach(function(r) {
            csv.push([
                r.id, r.user_id || '',
                '"' + (r.user_name   || '').replace(/"/g,'""') + '"',
                '"' + (r.user_email  || '').replace(/"/g,'""') + '"',
                '"' + (r.action      || '').replace(/"/g,'""') + '"',
                '"' + (r.description || '').replace(/"/g,'""') + '"',
                r.severity || '', r.ip_address || '',
                r.created_at, r.score || 0, scoreLabel(r.score || 0),
            ].join(','));
        });
    } else if (logsTable) {
        rows   = logsTable.rows({ search: 'applied' }).data().toArray();
        header = ['ID','Type','Action','User','Email','Module','Description','IP','Status','DateTime'];
        csv    = [header.join(',')];
        rows.forEach(function(r) {
            csv.push([
                r.id, r.log_type,
                '"' + (r.action      || '').replace(/"/g,'""') + '"',
                '"' + (r.user_name   || '').replace(/"/g,'""') + '"',
                '"' + (r.user_email  || '').replace(/"/g,'""') + '"',
                r.module || '',
                '"' + (r.description || '').replace(/"/g,'""') + '"',
                r.ip_address || '', r.status, r.created_at,
            ].join(','));
        });
    } else { return; }

    const blob = new Blob([csv.join('\n')], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    link.href     = URL.createObjectURL(blob);
    link.download = 'logs_' + (currentType) + '_' + new Date().toISOString().slice(0,10) + '.csv';
    link.click();
    toastSuccess('CSV exported.');
});

/* ── Boot ────────────────────────────────────────────────────── */
$(document).ready(function() {
    loadStats();
    initLogsTable('all');
});

<?php
$inlineJs = ob_get_clean();
require_once ROOT_PATH . '/includes/footer.php';
?>
