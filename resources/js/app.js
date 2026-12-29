import '@fontsource-variable/plus-jakarta-sans';
import '@fontsource-variable/jetbrains-mono';
import './bootstrap';

import Swal from 'sweetalert2';
import 'sweetalert2/dist/sweetalert2.min.css';

import Alpine from 'alpinejs';
import { createIcons } from 'lucide';
import { icons } from './icons';

/* -------------------------------------------------------------------------- */
/* Alpine                                                                      */
/* -------------------------------------------------------------------------- */

window.Alpine = Alpine;
Alpine.start();

/* -------------------------------------------------------------------------- */
/* Lucide icons                                                                */
/* -------------------------------------------------------------------------- */

const ICON_ATTRS = {
    'stroke-width': 1.8,
    'aria-hidden': 'true',
};

function renderIcons(root = document) {
    createIcons({ icons, root, attrs: ICON_ATTRS, inTemplates: true });
}

renderIcons();

/* -------------------------------------------------------------------------- */
/* Helpers                                                                     */
/* -------------------------------------------------------------------------- */

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

/**
 * Notifikasi SweetAlert2 (toast) di pojok kanan atas.
 *
 * @param {string} message
 * @param {'success'|'error'|'warning'|'info'} tone
 * @param {number} timeout ms; 0 = tidak menutup otomatis
 */
const Toast = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    showCloseButton: true,
    timerProgressBar: true,
    didOpen: (el) => {
        el.addEventListener('mouseenter', Swal.stopTimer);
        el.addEventListener('mouseleave', Swal.resumeTimer);
    },
});

function toast(message, tone = 'success', timeout = 5500) {
    const icon = ['success', 'error', 'warning', 'info'].includes(tone) ? tone : 'info';

    Toast.fire({
        icon,
        title: message,
        timer: timeout > 0 ? timeout : undefined,
        timerProgressBar: timeout > 0,
    });
}

window.tutaxToast = toast;

function escapeHtml(value) {
    return String(value).replace(/[&<>"']/g, (character) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#039;',
    }[character]));
}

async function showFlashMessages() {
    const element = document.getElementById('flash-data');

    if (!element) {
        return;
    }

    let payload;

    try {
        payload = JSON.parse(element.textContent || '{}');
    } catch {
        return;
    }

    const tones = [
        ['success', 'success'],
        ['warning', 'warning'],
        ['error', 'error'],
        ['info', 'info'],
        ['status', 'info'],
    ];

    for (const [key, icon] of tones) {
        if (payload?.[key]) {
            await Swal.fire({
                icon,
                title: key === 'status' || key === 'info' ? 'Informasi' : undefined,
                text: String(payload[key]),
                confirmButtonText: 'Mengerti',
                confirmButtonColor: '#1a5cf0',
            });
        }
    }

    if (Array.isArray(payload?.errors) && payload.errors.length > 0) {
        const list = payload.errors.map((message) => `<li>${escapeHtml(message)}</li>`).join('');

        await Swal.fire({
            icon: 'error',
            title: 'Periksa kembali data yang Anda kirim.',
            html: `<ul style="margin:0;padding-left:1.15rem;text-align:left;line-height:1.7;">${list}</ul>`,
            confirmButtonText: 'Mengerti',
            confirmButtonColor: '#1a5cf0',
        });
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', showFlashMessages);
} else {
    showFlashMessages();
}

/**
 * Menjalankan request JSON ke API internal dengan header CSRF dan menerima
 * pesan error yang ramah.
 *
 * @param {string} url
 * @param {{ method?: string, body?: unknown }} options
 * @returns {Promise<any>}
 */
async function apiRequest(url, { method = 'GET', body = null } = {}) {
    const headers = {
        Accept: 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
        'X-CSRF-TOKEN': csrfToken(),
    };

    const options = {
        method,
        headers,
        credentials: 'same-origin',
    };

    if (body !== null && method !== 'GET' && method !== 'HEAD') {
        headers['Content-Type'] = 'application/json';
        options.body = JSON.stringify(body);
    }

    let response;

    try {
        response = await fetch(url, options);
    } catch {
        const error = new Error('Tidak dapat terhubung ke server. Periksa koneksi Anda lalu coba lagi.');
        error.status = 0;
        throw error;
    }

    let payload = null;
    const raw = await response.text();

    if (raw) {
        try {
            payload = JSON.parse(raw);
        } catch {
            payload = null;
        }
    }

    if (!response.ok) {
        const fallback = {
            401: 'Sesi Anda telah berakhir. Silakan masuk kembali.',
            403: 'Anda tidak memiliki akses untuk tindakan ini.',
            404: 'Data yang diminta tidak ditemukan.',
            419: 'Sesi halaman sudah kedaluwarsa. Muat ulang halaman lalu coba lagi.',
            429: 'Terlalu banyak permintaan. Tunggu sebentar lalu coba lagi.',
        }[response.status] ?? `Permintaan gagal diproses (HTTP ${response.status}).`;

        const firstValidationError = payload?.errors
            ? Object.values(payload.errors).flat().find((value) => typeof value === 'string')
            : null;

        const error = new Error(payload?.message || firstValidationError || fallback);
        error.status = response.status;
        error.payload = payload;
        throw error;
    }

    return payload ?? {};
}

window.tutaxApi = apiRequest;

/* -------------------------------------------------------------------------- */
/* Tombol aksi API: [data-api-action]                                          */
/* -------------------------------------------------------------------------- */

function setButtonBusy(button, busy, loadingText) {
    if (busy) {
        button.dataset.originalHtml = button.innerHTML;
        button.dataset.busy = '1';
        button.disabled = true;
        button.classList.add('is-loading');

        const spinner = document.createElement('span');
        spinner.className = 'spinner';
        spinner.setAttribute('aria-hidden', 'true');

        const label = document.createElement('span');
        label.className = 'btn-label';
        label.textContent = loadingText || 'Memproses...';

        button.replaceChildren(spinner, label);
        return;
    }

    button.dataset.busy = '';
    button.disabled = false;
    button.classList.remove('is-loading');

    if (button.dataset.originalHtml) {
        button.innerHTML = button.dataset.originalHtml;
        delete button.dataset.originalHtml;
    }
}

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-api-action]');

    if (!button || button.disabled || button.dataset.busy === '1') {
        return;
    }

    event.preventDefault();

    let body = null;

    if (button.dataset.body) {
        try {
            body = JSON.parse(button.dataset.body);
        } catch {
            toast('Data permintaan tidak valid.', 'error');
            return;
        }
    }

    setButtonBusy(button, true, button.dataset.loadingText);

    try {
        const data = await apiRequest(button.dataset.url, {
            method: (button.dataset.method || 'POST').toUpperCase(),
            body,
        });

        toast(button.dataset.successMessage || data.message || 'Permintaan berhasil diproses.', 'success');

        if (button.dataset.reload === '1') {
            window.setTimeout(() => window.location.reload(), 700);
            return;
        }

        setButtonBusy(button, false);
    } catch (error) {
        toast(error.message || 'Terjadi kesalahan. Silakan coba lagi.', 'error');
        setButtonBusy(button, false);

        if (error.status === 401) {
            window.setTimeout(() => window.location.assign('/login'), 1400);
        }
    }
});

/* -------------------------------------------------------------------------- */
/* Salin ke clipboard: [data-copy]                                             */
/* -------------------------------------------------------------------------- */

document.addEventListener('click', async (event) => {
    const trigger = event.target.closest('[data-copy]');

    if (!trigger) {
        return;
    }

    event.preventDefault();

    const value = trigger.dataset.copy ?? '';

    try {
        await navigator.clipboard.writeText(value);
        toast(trigger.dataset.copyMessage || 'Disalin ke clipboard.', 'success', 2500);
    } catch {
        toast('Gagal menyalin. Salin teks secara manual.', 'error');
    }
});

/* -------------------------------------------------------------------------- */
/* Konfirmasi SweetAlert2 untuk form[data-confirm]                             */
/* -------------------------------------------------------------------------- */

async function openConfirm(form) {
    const isDanger = (form.dataset.confirmTone || 'danger') !== 'primary';

    const result = await Swal.fire({
        title: form.dataset.confirmTitle || 'Konfirmasi tindakan',
        text: form.dataset.confirm || 'Lanjutkan tindakan ini?',
        icon: isDanger ? 'warning' : 'question',
        showCancelButton: true,
        confirmButtonText: form.dataset.confirmButton || 'Ya, lanjutkan',
        cancelButtonText: 'Batal',
        confirmButtonColor: isDanger ? '#dc2626' : '#1a5cf0',
        cancelButtonColor: '#60758a',
        reverseButtons: true,
        focusCancel: true,
    });

    if (!result.isConfirmed) {
        return;
    }

    form.dataset.confirmed = '1';
    startNavProgress();

    if (typeof form.requestSubmit === 'function') {
        form.requestSubmit();
        window.setTimeout(() => {
            if (form.isConnected) {
                delete form.dataset.confirmed;
            }
        }, 0);
    } else {
        form.submit();
    }
}

/* -------------------------------------------------------------------------- */
/* Status loading untuk form biasa + intersepsi form[data-confirm]             */
/* -------------------------------------------------------------------------- */

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (form.dataset.confirm && form.dataset.confirmed !== '1') {
        event.preventDefault();
        openConfirm(form);
        return;
    }

    const submitter = event.submitter || form.querySelector('button[type="submit"]');

    if (submitter && !submitter.disabled) {
        submitter.classList.add('is-loading');

        // Nonaktifkan setelah event submit selesai agar nilai tombol tetap terkirim.
        window.setTimeout(() => {
            submitter.disabled = true;

            if (!submitter.querySelector('.spinner')) {
                const spinner = document.createElement('span');
                spinner.className = 'spinner';
                spinner.setAttribute('aria-hidden', 'true');
                submitter.prepend(spinner);
            }

            const label = submitter.querySelector('.btn-label');
            if (label) {
                label.dataset.originalLabel = label.textContent;
                label.textContent = form.dataset.loadingText || submitter.dataset.loadingText || 'Memproses...';
            }
        }, 0);

        if (!form.hasAttribute('data-no-progress')) {
            startNavProgress();
        }
    }
});

// Kembalikan tombol bila halaman dipulihkan dari back/forward cache.
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        window.location.reload();
    }
});

/* -------------------------------------------------------------------------- */
/* Indikator navigasi halus (#nav-progress)                                    */
/* -------------------------------------------------------------------------- */

const navProgress = document.getElementById('nav-progress');

function startNavProgress() {
    if (!navProgress) {
        return;
    }

    navProgress.style.transitionDuration = '200ms';
    navProgress.style.transform = 'scaleX(0.6)';
}

function finishNavProgress() {
    if (!navProgress) {
        return;
    }

    navProgress.style.transitionDuration = '300ms';
    navProgress.style.transform = 'scaleX(0)';
}

document.addEventListener('click', (event) => {
    const link = event.target.closest('a[href]');

    if (!link) {
        return;
    }

    if (
        event.defaultPrevented ||
        event.button !== 0 ||
        event.metaKey ||
        event.ctrlKey ||
        event.shiftKey ||
        event.altKey ||
        link.target === '_blank' ||
        link.hasAttribute('download') ||
        (link.dataset.noProgress !== undefined)
    ) {
        return;
    }

    let url;

    try {
        url = new URL(link.href, window.location.href);
    } catch {
        return;
    }

    if (url.origin !== window.location.origin) {
        return;
    }

    // Anchor di halaman yang sama tidak memicu navigasi.
    if (url.pathname === window.location.pathname && url.search === window.location.search && url.hash) {
        return;
    }

    startNavProgress();
});

window.addEventListener('pageshow', finishNavProgress);
window.addEventListener('pagehide', () => {
    if (navProgress) {
        navProgress.style.transitionDuration = '0ms';
        navProgress.style.transform = 'scaleX(1)';
    }
});
