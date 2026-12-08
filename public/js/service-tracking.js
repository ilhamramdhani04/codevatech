(() => {
    'use strict';

    const root = document.querySelector('.service-tracking');
    if (!root) return;

    const dialog = (options) => {
        if (window.Swal) {
            return window.Swal.fire({ customClass: { popup: 'st-dialog' }, ...options });
        }
        if (options.showCancelButton) {
            return Promise.resolve({ isConfirmed: window.confirm(`${options.title}\n\n${options.text}`) });
        }
        window.alert(options.text || options.title);
        return Promise.resolve({ isConfirmed: true });
    };

    root.querySelectorAll('form[data-service-confirm]').forEach((form) => {
        let confirming = false;
        form.addEventListener('submit', async (event) => {
            event.preventDefault();
            if (confirming || !form.reportValidity()) return;
            confirming = true;
            const selected = form.querySelector('[name="status"]');
            const delivered = selected?.value === 'diserahkan';
            const result = await dialog({
                title: delivered ? 'Konfirmasi serah terima' : form.dataset.serviceConfirm,
                text: selected
                    ? `Simpan status “${selected.selectedOptions[0].textContent.trim()}” dan catatan untuk pelanggan?${delivered ? ' Tiket akan ditutup setelah laptop diserahkan.' : ''}`
                    : 'Buat tiket penerimaan dan tautan tracking untuk pelanggan ini?',
                icon: delivered ? 'warning' : 'question',
                showCancelButton: true,
                confirmButtonText: delivered ? 'Ya, sudah diserahkan' : 'Ya, simpan',
                cancelButtonText: 'Batal',
                reverseButtons: true,
                focusCancel: true,
            });
            if (result.isConfirmed) {
                form.querySelectorAll('[type="submit"]').forEach((button) => {
                    button.disabled = true;
                    button.textContent = 'Menyimpan…';
                });
                HTMLFormElement.prototype.submit.call(form);
            } else {
                confirming = false;
            }
        });
    });

    const errors = root.querySelector('[data-service-errors]');
    if (errors) {
        dialog({ icon: 'error', title: 'Periksa kembali data tiket', text: errors.textContent.trim(), confirmButtonText: 'Periksa data' });
    }

    root.querySelectorAll('[data-copy-tracking]').forEach((button) => {
        button.addEventListener('click', async () => {
            const input = root.querySelector('#tracking-url');
            try {
                if (navigator.clipboard && window.isSecureContext) {
                    await navigator.clipboard.writeText(input.value);
                } else {
                    input.focus();
                    input.select();
                    if (!document.execCommand('copy')) throw new Error('Copy unavailable');
                }
                dialog({ icon: 'success', title: 'Tautan disalin', text: 'Tautan tracking siap diberikan kepada pelanggan.', timer: 1800, showConfirmButton: false });
            } catch {
                input.focus();
                input.select();
                dialog({ icon: 'info', title: 'Salin tautan secara manual', text: 'Pilih dan salin tautan pada kolom tracking.', confirmButtonText: 'Mengerti' });
            }
        });
    });

    const tracker = root.querySelector('[data-tracking-endpoint]');
    if (!tracker) return;
    const refresh = root.querySelector('[data-refresh-tracking]');
    const sync = root.querySelector('[data-tracking-sync]');
    const statuses = Array.from(root.querySelectorAll('[data-tracking-step]'));
    let closed = tracker.dataset.status === 'diserahkan';
    let inFlight = false;
    let timer;
    let delay = 5000;
    let terminalError = false;
    let lastChecked = null;

    const formatDate = (value) => new Intl.DateTimeFormat('id-ID', {
        dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Jakarta',
    }).format(new Date(value)) + ' WIB';

    const updateSync = () => {
        sync.dataset.error = 'false';
        if (closed) sync.textContent = 'Laptop sudah diserahkan. Tracking selesai.';
        else if (document.hidden) sync.textContent = 'Pembaruan otomatis dijeda saat halaman tidak aktif.';
        else sync.textContent = lastChecked
            ? `Terakhir dicek ${formatDate(lastChecked)}. Pembaruan otomatis setiap 5 detik.`
            : 'Pembaruan otomatis setiap 5 detik saat halaman aktif.';
    };

    const schedule = () => {
        window.clearTimeout(timer);
        if (!closed && !terminalError && !document.hidden) timer = window.setTimeout(check, delay);
    };

    const check = async () => {
        if (inFlight || document.hidden || terminalError) return;
        window.clearTimeout(timer);
        inFlight = true;
        refresh.disabled = true;
        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 10000);
        try {
            const response = await fetch(tracker.dataset.trackingEndpoint, {
                headers: { Accept: 'application/json' }, cache: 'no-store',
                credentials: 'same-origin', referrerPolicy: 'no-referrer', signal: controller.signal,
            });
            if (response.status === 404 || response.status === 410) {
                terminalError = true;
                throw new Error('Tautan tracking tidak tersedia. Hubungi teknisi untuk pengecekan.');
            }
            if (response.status === 429) {
                delay = Math.max(30000, Math.min(300000, Number(response.headers.get('Retry-After') || 60) * 1000));
                throw new Error('Pembaruan terlalu sering. Halaman akan mencoba kembali secara otomatis.');
            }
            if (!response.ok) throw new Error('Pembaruan belum berhasil. Status terakhir tetap ditampilkan; akan dicoba kembali.');
            const data = await response.json();
            const index = statuses.findIndex((step) => step.dataset.trackingStep === data.status);
            if (index < 0) throw new Error('Status belum dapat dimuat. Silakan coba kembali.');
            const badge = root.querySelector('[data-tracking-status]');
            badge.dataset.status = data.status;
            badge.textContent = data.status_label;
            root.querySelector('[data-tracking-note]').textContent = data.catatan || 'Belum ada catatan tambahan dari teknisi.';
            const updated = root.querySelector('[data-tracking-updated]');
            updated.dateTime = data.updated_at;
            updated.textContent = formatDate(data.updated_at);
            statuses.forEach((step, position) => {
                step.classList.toggle('is-current', position === index);
                step.classList.toggle('is-past', position < index);
                if (position === index) step.setAttribute('aria-current', 'step');
                else step.removeAttribute('aria-current');
            });
            closed = data.status === 'diserahkan';
            tracker.dataset.status = data.status;
            lastChecked = new Date();
            delay = 5000;
            updateSync();
        } catch (error) {
            sync.dataset.error = 'true';
            sync.textContent = error.name === 'AbortError'
                ? 'Koneksi terlalu lama. Status terakhir tetap ditampilkan; akan dicoba kembali.'
                : error instanceof TypeError
                    ? 'Koneksi terputus. Status terakhir tetap ditampilkan; akan dicoba kembali.'
                    : error.message;
            delay = Math.min(300000, Math.max(15000, delay * 2));
        } finally {
            window.clearTimeout(timeout);
            inFlight = false;
            refresh.disabled = terminalError;
            schedule();
        }
    };

    refresh.addEventListener('click', check);
    document.addEventListener('visibilitychange', () => {
        window.clearTimeout(timer);
        if (!document.hidden && !closed && !terminalError) check();
        else if (!terminalError) updateSync();
    });
    window.addEventListener('online', () => { if (!closed && !terminalError) check(); });
    updateSync();
    schedule();
})();
