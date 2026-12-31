import '@fontsource-variable/plus-jakarta-sans';
import '@fontsource-variable/jetbrains-mono';
import './bootstrap';

import Alpine from 'alpinejs';
import Swal from 'sweetalert2';
window.Swal = Swal;
import 'sweetalert2/dist/sweetalert2.min.css';
import { createIcons } from 'lucide';
import { icons } from './icons';

/* -------------------------------------------------------------------------- */
/* Alpine                                                                      */
/* -------------------------------------------------------------------------- */

window.Alpine = Alpine;

Alpine.data('combobox', (config = {}) => ({
    options: config.options ?? [],
    value: String(config.value ?? ''),
    placeholder: config.placeholder ?? 'Pilih atau ketik...',
    name: config.name ?? '',
    autoSubmit: Boolean(config.autoSubmit),
    open: false,
    query: '',
    highlighted: 0,

    init() {
        this.query = this.selectedLabel;
    },

    get selectedLabel() {
        const selected = this.options.find((option) => option.value === this.value);
        return selected ? selected.label : '';
    },

    get filtered() {
        const query = this.query.trim().toLowerCase();

        if (!query || query === this.selectedLabel.toLowerCase()) {
            return this.options;
        }

        return this.options.filter((option) => {
            return option.label.toLowerCase().includes(query) || option.value.toLowerCase().includes(query);
        });
    },

    onFocus() {
        this.open = true;
        this.highlighted = Math.max(0, this.filtered.findIndex((option) => option.value === this.value));
        this.$nextTick(() => {
            this.$refs.input?.select();
        });
    },

    onInput() {
        this.open = true;
        this.highlighted = 0;
    },

    move(direction) {
        if (!this.open) {
            this.open = true;
        }

        const count = this.filtered.length;
        if (count === 0) {
            return;
        }

        this.highlighted = (this.highlighted + direction + count) % count;
    },

    selectHighlighted() {
        const option = this.filtered[this.highlighted];

        if (option) {
            this.select(option);
        } else if (this.open) {
            this.open = false;
        }
    },

    select(option) {
        this.value = option.value;
        this.query = option.label;
        this.open = false;
        this.$nextTick(() => this.$refs.input?.focus());
        this.$dispatch('combobox-change', { name: this.name, value: this.value });

        if (this.autoSubmit) {
            this.$root.closest('form')?.requestSubmit();
        }
    },

    close() {
        if (!this.open) {
            return;
        }

        this.open = false;
        this.query = this.selectedLabel;
    },
}));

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

const swalIcons = ['success', 'error', 'warning', 'info'];
const swalTitles = {
    success: 'Berhasil',
    error: 'Terjadi Kesalahan',
    warning: 'Perhatian',
    info: 'Informasi',
};

async function notify(message, tone = 'success', { title = null } = {}) {
    const icon = swalIcons.includes(tone) ? tone : 'info';

    return Swal.fire({
        icon,
        title: title || swalTitles[icon] || swalTitles.info,
        text: message,
        confirmButtonText: 'OK',
        confirmButtonColor: '#1d4ed8',
        customClass: { popup: 'rounded-2xl' },
    });
}

window.tutaxToast = notify;

function showFlashAlert() {
    const element = document.getElementById('flash-payload');

    if (!element) {
        return;
    }

    let payload = {};

    try {
        payload = JSON.parse(element.textContent || '{}');
    } catch {
        return;
    }

    for (const tone of ['error', 'warning', 'info', 'success']) {
        if (typeof payload[tone] === 'string' && payload[tone].trim() !== '') {
            notify(payload[tone], tone);
            return;
        }
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', showFlashAlert);
} else {
    showFlashAlert();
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
            await notify('Data permintaan tidak valid.', 'error');
            return;
        }
    }

    setButtonBusy(button, true, button.dataset.loadingText);

    try {
        const data = await apiRequest(button.dataset.url, {
            method: (button.dataset.method || 'POST').toUpperCase(),
            body,
        });

        await notify(button.dataset.successMessage || data.message || 'Permintaan berhasil diproses.', 'success');

        if (button.dataset.reload === '1') {
            window.location.reload();
            return;
        }

        setButtonBusy(button, false);
    } catch (error) {
        await notify(error.message || 'Terjadi kesalahan. Silakan coba lagi.', 'error');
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
        await notify(trigger.dataset.copyMessage || 'Disalin ke clipboard.', 'success');
    } catch {
        await notify('Gagal menyalin. Salin teks secara manual.', 'error');
    }
});

/* -------------------------------------------------------------------------- */
/* Konfirmasi global untuk form[data-confirm] via SweetAlert2                 */
/* -------------------------------------------------------------------------- */

function openConfirm(form) {
    const isDanger = (form.dataset.confirmTone || 'danger') !== 'primary';

    Swal.fire({
        icon: isDanger ? 'warning' : 'question',
        title: form.dataset.confirmTitle || 'Konfirmasi tindakan',
        text: form.dataset.confirm || 'Lanjutkan tindakan ini?',
        showCancelButton: true,
        confirmButtonText: form.dataset.confirmButton || 'Ya, lanjutkan',
        cancelButtonText: 'Batal',
        confirmButtonColor: isDanger ? '#dc2626' : '#1d4ed8',
        cancelButtonColor: '#64748b',
        reverseButtons: true,
        focusCancel: isDanger,
        customClass: { popup: 'rounded-2xl' },
    }).then((result) => {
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
    });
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

let modalScrollLocked = false;

function syncModalScrollLock() {
    const hasOpenModal = [...document.querySelectorAll('[role="dialog"]')].some((element) => {
        const style = window.getComputedStyle(element);

        return style.display !== 'none'
            && style.visibility !== 'hidden'
            && style.opacity !== '0'
            && element.getClientRects().length > 0;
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
