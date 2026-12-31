import '@fontsource-variable/plus-jakarta-sans';
import '@fontsource-variable/jetbrains-mono';
import './bootstrap';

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
 * Toast ringan di pojok kanan atas. Semua teks dimasukkan lewat textContent
 * sehingga aman dari HTML injection.
 *
 * @param {string} message
 * @param {'success'|'error'|'warning'|'info'} tone
 * @param {number} timeout ms; 0 = tidak menutup otomatis
 */
function toast(message, tone = 'success', timeout = 5500) {
    const root = document.getElementById('toast-root');

    if (!root) {
        return;
    }

    const tones = {
        success: {
            box: 'border-emerald-200 bg-white text-ink-800',
            icon: 'circle-check',
            iconClass: 'text-emerald-600',
        },
        error: {
            box: 'border-red-200 bg-white text-ink-800',
            icon: 'circle-alert',
            iconClass: 'text-red-600',
        },
        warning: {
            box: 'border-amber-200 bg-white text-ink-800',
            icon: 'triangle-alert',
            iconClass: 'text-amber-600',
        },
        info: {
            box: 'border-sky-200 bg-white text-ink-800',
            icon: 'info',
            iconClass: 'text-sky-600',
        },
    };

    const style = tones[tone] ?? tones.info;

    const el = document.createElement('div');
    el.className = `pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-2xl border px-4 py-3 text-sm shadow-pop transition duration-300 ${style.box}`;
    el.setAttribute('role', tone === 'error' ? 'alert' : 'status');
    el.style.opacity = '0';
    el.style.transform = 'translateY(-6px)';

    const icon = document.createElement('i');
    icon.setAttribute('data-lucide', style.icon);
    icon.className = `mt-0.5 h-[18px] w-[18px] shrink-0 ${style.iconClass}`;

    const text = document.createElement('p');
    text.className = 'min-w-0 flex-1 leading-relaxed';
    text.textContent = message;

    const close = document.createElement('button');
    close.type = 'button';
    close.className = '-mr-1 -mt-0.5 rounded-lg p-1 text-ink-400 transition hover:bg-ink-100 hover:text-ink-700';
    close.setAttribute('aria-label', 'Tutup notifikasi');

    const closeIcon = document.createElement('i');
    closeIcon.setAttribute('data-lucide', 'x');
    closeIcon.className = 'h-4 w-4';
    close.appendChild(closeIcon);

    el.append(icon, text, close);
    root.appendChild(el);

    // Ikon di dalam toast dibuat setelah elemen masuk DOM.
    renderIcons(el);

    requestAnimationFrame(() => {
        el.style.opacity = '1';
        el.style.transform = 'translateY(0)';
    });

    let removed = false;

    const dismiss = () => {
        if (removed) {
            return;
        }
        removed = true;
        el.style.opacity = '0';
        el.style.transform = 'translateY(-6px)';
        window.setTimeout(() => el.remove(), 320);
    };

    close.addEventListener('click', dismiss);

    if (timeout > 0) {
        window.setTimeout(dismiss, timeout);
    }
}

window.tutaxToast = toast;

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
/* Modal konfirmasi global untuk form[data-confirm]                            */
/* -------------------------------------------------------------------------- */

const confirmModal = document.getElementById('confirm-modal');
const confirmTitle = document.getElementById('confirm-title');
const confirmMessage = document.getElementById('confirm-message');
const confirmAccept = document.getElementById('confirm-accept');
const confirmCancel = document.getElementById('confirm-cancel');
const confirmIconWrap = document.getElementById('confirm-icon-wrap');

let pendingForm = null;
let lastFocused = null;

function styleConfirmIcon(tone) {
    if (!confirmIconWrap) {
        return;
    }

    const isDanger = tone !== 'primary';

    confirmIconWrap.className = `icon-tile ring-1 ring-inset ${isDanger ? 'bg-red-50 text-red-600 ring-red-600/10' : 'bg-forest-50 text-forest-700 ring-forest-600/10'}`;

    const iconName = isDanger ? 'triangle-alert' : 'circle-help';
    confirmIconWrap.innerHTML = '';
    const icon = document.createElement('i');
    icon.setAttribute('data-lucide', iconName);
    icon.className = 'h-5 w-5';
    confirmIconWrap.appendChild(icon);
    renderIcons(confirmIconWrap);
}

function openConfirm(form) {
    if (!confirmModal || !confirmAccept) {
        // Tanpa modal (seharusnya tidak terjadi), lanjutkan saja.
        form.dataset.confirmed = '1';
        form.requestSubmit();
        return;
    }

    pendingForm = form;
    lastFocused = document.activeElement;

    const isDanger = (form.dataset.confirmTone || 'danger') !== 'primary';

    if (confirmTitle) {
        confirmTitle.textContent = form.dataset.confirmTitle || 'Konfirmasi tindakan';
    }

    if (confirmMessage) {
        confirmMessage.textContent = form.dataset.confirm || 'Lanjutkan tindakan ini?';
    }

    confirmAccept.textContent = form.dataset.confirmButton || 'Ya, lanjutkan';
    confirmAccept.className = `btn ${isDanger ? 'btn-danger' : 'btn-primary'}`;

    styleConfirmIcon(form.dataset.confirmTone);

    confirmModal.classList.remove('hidden');
    confirmModal.classList.add('flex');
    document.body.classList.add('overflow-hidden');

    confirmAccept.focus();
}

function closeConfirm() {
    if (!confirmModal) {
        return;
    }

    confirmModal.classList.add('hidden');
    confirmModal.classList.remove('flex');
    document.body.classList.remove('overflow-hidden');

    pendingForm = null;

    if (lastFocused && typeof lastFocused.focus === 'function') {
        lastFocused.focus();
    }

    lastFocused = null;
}

if (confirmAccept) {
    confirmAccept.addEventListener('click', () => {
        const form = pendingForm;

        if (!form) {
            closeConfirm();
            return;
        }

        closeConfirm();
        form.dataset.confirmed = '1';
        startNavProgress();

        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
            // Bila submit dibatalkan (mis. validasi browser), form bisa dipakai lagi.
            window.setTimeout(() => {
                if (form.isConnected) {
                    delete form.dataset.confirmed;
                }
            }, 0);
        } else {
            form.submit();
        }
    });
}

if (confirmCancel) {
    confirmCancel.addEventListener('click', closeConfirm);
}

if (confirmModal) {
    confirmModal.addEventListener('click', (event) => {
        if (event.target === confirmModal) {
            closeConfirm();
        }
    });
}

document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && confirmModal && !confirmModal.classList.contains('hidden')) {
        closeConfirm();
    }
});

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

let modalScrollLocked = false;

function syncModalScrollLock() {
    const hasOpenModal = [...document.querySelectorAll('[role="dialog"]')].some((element) => {
        const style = window.getComputedStyle(element);

        return style.display !== 'none' && style.visibility !== 'hidden' && style.opacity !== '0';
    });

    if (hasOpenModal === modalScrollLocked) {
        return;
    }

    modalScrollLocked = hasOpenModal;
    document.documentElement.classList.toggle('overflow-hidden', hasOpenModal);
    document.body.classList.toggle('overflow-hidden', hasOpenModal);
}

const modalObserver = new MutationObserver(syncModalScrollLock);
modalObserver.observe(document.documentElement, {
    subtree: true,
    childList: true,
    attributes: true,
    attributeFilter: ['style', 'class', 'hidden'],
});
document.addEventListener('alpine:initialized', syncModalScrollLock);
document.addEventListener('DOMContentLoaded', syncModalScrollLock);
