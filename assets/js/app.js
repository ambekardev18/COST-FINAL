/* ============================================================
   School & Program Management System — Global JS
   ============================================================ */

'use strict';

/* ── SweetAlert2 Presets ─────────────────────────────────── */
const Toast = Swal.mixin({
    toast:            true,
    position:         'top-end',
    showConfirmButton: false,
    timer:            3000,
    timerProgressBar: true,
    didOpen: (t) => {
        t.addEventListener('mouseenter', Swal.stopTimer);
        t.addEventListener('mouseleave', Swal.resumeTimer);
    }
});

function toastSuccess(msg) {
    Toast.fire({ icon: 'success', title: msg });
}

function toastError(msg) {
    Toast.fire({ icon: 'error', title: msg, timer: 4000 });
}

function toastWarning(msg) {
    Toast.fire({ icon: 'warning', title: msg, timer: 4000 });
}

function confirmDelete(msg) {
    return Swal.fire({
        title:              'Are you sure?',
        text:               msg || 'This record will be soft-deleted.',
        icon:               'warning',
        showCancelButton:   true,
        confirmButtonColor: '#dc3545',
        cancelButtonColor:  '#6c757d',
        confirmButtonText:  '<i class="bi bi-trash me-1"></i>Yes, Delete',
        cancelButtonText:   'Cancel',
        reverseButtons:     true,
    });
}

function confirmRestore(msg) {
    return Swal.fire({
        title:              'Restore Record?',
        text:               msg || 'This record will be made active again.',
        icon:               'question',
        showCancelButton:   true,
        confirmButtonColor: '#198754',
        cancelButtonColor:  '#6c757d',
        confirmButtonText:  '<i class="bi bi-arrow-counterclockwise me-1"></i>Yes, Restore',
        cancelButtonText:   'Cancel',
        reverseButtons:     true,
    });
}

/* ── Loading helpers ─────────────────────────────────────── */
function showLoading() {
    if (!$('#loadingOverlay').length) {
        $('body').append(`
            <div id="loadingOverlay" class="loading-overlay">
                <div class="text-center">
                    <div class="spinner-border text-primary" role="status" style="width:3rem;height:3rem"></div>
                    <div class="mt-2 text-muted small">Please wait…</div>
                </div>
            </div>`);
    }
    $('#loadingOverlay').fadeIn(150);
}

function hideLoading() {
    $('#loadingOverlay').fadeOut(200, function () { $(this).remove(); });
}

/* ── AJAX helper ─────────────────────────────────────────── */
function ajaxRequest(url, data, method) {
    method = method || 'POST';
    return $.ajax({
        url:      url,
        type:     method,
        data:     data,
        dataType: 'json',
    });
}

/* ── Form validation helper ──────────────────────────────── */
function validateForm(formId) {
    const form = document.getElementById(formId);
    if (!form) return true;

    let valid = true;
    form.querySelectorAll('[required]').forEach(function (el) {
        if (!el.value.trim()) {
            el.classList.add('is-invalid');
            valid = false;
        } else {
            el.classList.remove('is-invalid');
        }
    });
    return valid;
}

function clearFormErrors(formId) {
    const form = document.getElementById(formId);
    if (form) {
        form.querySelectorAll('.is-invalid').forEach(el => el.classList.remove('is-invalid'));
        form.querySelectorAll('.invalid-feedback').forEach(el => el.textContent = '');
    }
}

function setFieldError(fieldId, msg) {
    const el = document.getElementById(fieldId);
    if (el) {
        el.classList.add('is-invalid');
        const fb = el.nextElementSibling;
        if (fb && fb.classList.contains('invalid-feedback')) fb.textContent = msg;
    }
}

/* ── DataTable default config ────────────────────────────── */
$.extend(true, $.fn.dataTable.defaults, {
    responsive:    true,
    pageLength:    10,
    lengthMenu:    [[10, 25, 50, 100, -1], [10, 25, 50, 100, 'All']],
    language: {
        emptyTable:     'No records found.',
        zeroRecords:    'No matching records found.',
        loadingRecords: 'Loading…',
        processing:     '<div class="spinner-border spinner-border-sm text-primary" role="status"></div>',
        paginate: {
            first:    '<i class="bi bi-chevron-double-left"></i>',
            last:     '<i class="bi bi-chevron-double-right"></i>',
            next:     '<i class="bi bi-chevron-right"></i>',
            previous: '<i class="bi bi-chevron-left"></i>',
        },
    },
    dom: "<'row align-items-center'<'col-sm-6'l><'col-sm-6 d-flex justify-content-end'f>>" +
         "<'row'<'col-12'tr>>" +
         "<'row align-items-center mt-2'<'col-sm-5 text-muted small'i><'col-sm-7 d-flex justify-content-end'p>>",
});

/* ── Sidebar toggle ──────────────────────────────────────── */
$(document).ready(function () {
    const sidebar  = $('#erpSidebar');
    const content  = $('#erpContent');
    const backdrop = $('#sidebarBackdrop');
    const isMobile = () => window.innerWidth < 992;

    function openMobile() {
        sidebar.addClass('mobile-open');
        backdrop.addClass('active');
        $('body').css('overflow', 'hidden');
    }

    function closeMobile() {
        sidebar.removeClass('mobile-open');
        backdrop.removeClass('active');
        $('body').css('overflow', '');
    }

    $('#sidebarToggle').on('click', function () {
        if (isMobile()) {
            sidebar.hasClass('mobile-open') ? closeMobile() : openMobile();
        } else {
            sidebar.toggleClass('collapsed');
            content.toggleClass('expanded');
            localStorage.setItem('erpSidebarCollapsed',
                sidebar.hasClass('collapsed') ? '1' : '0');
        }
    });

    /* Close on backdrop click (mobile) */
    backdrop.on('click', closeMobile);

    /* Restore desktop collapsed state */
    if (!isMobile() && localStorage.getItem('erpSidebarCollapsed') === '1') {
        sidebar.addClass('collapsed');
        content.addClass('expanded');
    }

    /* Clean up on resize back to desktop */
    let resizeTimer;
    $(window).on('resize', function () {
        clearTimeout(resizeTimer);
        resizeTimer = setTimeout(function () {
            if (!isMobile()) closeMobile();
        }, 200);
    });

});
