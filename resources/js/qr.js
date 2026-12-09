// Fitur QR ruangan, dimuat dinamis oleh app.js hanya bila halaman membutuhkannya, lalu app.js memanggil
// initQr(root) saat halaman dimuat DAN setelah setiap navigasi SPA (event cs:page-load). Modul hanya dieksekusi
// sekali, jadi semua inisialisasi ada di initQr (tanpa efek samping import), aman dipanggil berulang.
//  - [data-qr-scanner]  pemindai (html5-qrcode) di halaman scan.index: tombol "Izinkan Kamera" & "Pindai dari Foto"
//  - canvas[data-qr-path] gambar QR (qrcode) di halaman Cetak QR Ruangan
// Antarmuka bawaan html5-qrcode (berbahasa Inggris) tidak dipakai; semua teks dibuat sendiri dalam Bahasa Indonesia.
// Script ini tidak mengubah status booking; check-in/out tetap lewat POST ke server.
import { Html5Qrcode } from 'html5-qrcode';
import QRCode from 'qrcode';

const SCAN_PATH = /\/scan\/[A-Za-z0-9]+\/?$/;

// Pemindai yang kameranya sedang/pernah dinyalakan. Kamera (MediaStream) tetap menyala walau elemennya
// dibuang navigasi SPA, jadi dihentikan sebelum konten diganti (cs:before-navigate dari campus-space.js).
const scanners = new Set();

document.addEventListener('cs:before-navigate', () => {
    scanners.forEach((scanner) => {
        if (scanner.isScanning) {
            scanner.stop().catch(() => {});
        }
    });
    scanners.clear();
});

// POST auto=1 ke /scan/{token} (scan.confirm) lewat form biasa, sehingga hasil & redirect ditangani server.
function submitScan(action) {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    if (!token) {
        window.location.href = action; // tanpa token: halaman hasil (GET) akan mengirim sendiri
        return;
    }
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = action;
    form.hidden = true;
    [['_token', token], ['auto', '1']].forEach(([name, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
}

function initScanner(element, root) {
    const title = root.querySelector('[data-qr-scanner-title]');
    const status = root.querySelector('[data-qr-scanner-status]');
    const startButton = root.querySelector('[data-qr-start]');
    const fileLabel = root.querySelector('[data-qr-file-label]');
    const fileInput = root.querySelector('[data-qr-file]');
    const placeholder = root.querySelector('[data-qr-placeholder]');

    const say = (heading, message) => {
        if (title) title.textContent = heading;
        if (status) status.textContent = message;
    };

    const scanner = new Html5Qrcode(element.id);
    scanners.add(scanner);
    let handled = false;

    const onDecoded = (text) => {
        if (handled) return;

        let url;
        try { url = new URL(text, window.location.origin); } catch { url = null; }

        if (url && SCAN_PATH.test(url.pathname)) {
            handled = true;
            say('QR terbaca', 'Mencatat check-in / check-out Anda di ruangan ini…');
            // Check-in/out otomatis: kirim POST (CSRF) langsung ke scan.confirm di origin yang sedang dipakai,
            // agar QR tetap jalan walau dicetak dengan alamat lain. Server menolak check-out bila baru check-in.
            const go = () => submitScan(window.location.origin + url.pathname);
            scanner.isScanning ? scanner.stop().finally(go) : go();
            return;
        }

        const manual = document.getElementById('code');
        if (manual) {
            manual.value = text;
            manual.closest('details')?.setAttribute('open', '');
        }
        say('Bukan QR ruangan', 'QR terbaca tetapi bukan QR ruangan Campus Space. Isinya disalin ke input manual.');
    };

    // Pindai dari foto selalu tersedia (tidak butuh HTTPS).
    if (fileLabel && fileInput) {
        fileLabel.hidden = false;
        fileInput.addEventListener('change', () => {
            const file = fileInput.files && fileInput.files[0];
            if (!file) return;
            say('Membaca foto…', 'Mencari QR pada foto yang dipilih.');
            scanner.scanFile(file, false)
                .then(onDecoded)
                .catch(() => say('QR tidak ditemukan', 'Foto tidak berisi QR yang terbaca. Coba foto yang lebih jelas atau masukkan tautan secara manual.'))
                .finally(() => { fileInput.value = ''; });
        });
    }

    if (!window.isSecureContext) {
        say('Siap memindai', 'Kamera browser hanya berjalan di HTTPS atau localhost. Gunakan kamera bawaan ponsel, pindai dari foto, atau masukkan tautan manual.');
        return;
    }

    if (startButton) {
        startButton.hidden = false;
        startButton.addEventListener('click', () => {
            startButton.disabled = true;
            say('Membuka kamera…', 'Izinkan akses kamera bila browser meminta.');
            scanner
                .start({ facingMode: 'environment' }, { fps: 10, qrbox: 220 }, onDecoded, () => {})
                .then(() => {
                    startButton.hidden = true;
                    if (placeholder) placeholder.hidden = true;
                    say('Kamera aktif', 'Arahkan kamera ke QR di pintu ruangan.');
                })
                .catch(() => {
                    startButton.disabled = false;
                    say('Kamera tidak dapat dibuka', 'Izin ditolak atau kamera tidak tersedia. Pindai dari foto atau masukkan tautan manual.');
                });
        });
    }
}

function initQrCards(root) {
    const base = root.querySelector('[data-qr-base]');
    const canvases = root.querySelectorAll('canvas[data-qr-path]');

    const render = () => {
        const origin = (base?.value || window.location.origin).trim().replace(/\/+$/, '');

        canvases.forEach((canvas) => {
            const url = origin + canvas.dataset.qrPath;
            QRCode.toCanvas(canvas, url, { width: Number(canvas.getAttribute('width')) || 180, margin: 1 }, () => {
                // qrcode menulis ukuran inline; hapus agar ukuran tampil/cetak diatur CSS (.cs-qr-canvas).
                canvas.style.removeProperty('width');
                canvas.style.removeProperty('height');
            });

            const label = root.querySelector(`[data-qr-url-for="${canvas.dataset.qrPath}"]`);
            if (label) label.textContent = url;
        });
    };

    base?.addEventListener('input', render);
    render();
}

/**
 * Aktifkan pemindai & gambar QR di dalam root (document saat dimuat, #main-content setelah navigasi SPA).
 * Elemen yang sudah diaktifkan ditandai data-qr-ready sehingga tidak diinisialisasi dua kali.
 */
export function initQr(root = document) {
    const scannerElement = root.querySelector('[data-qr-scanner]');
    if (scannerElement && scannerElement.dataset.qrReady !== 'true') {
        scannerElement.dataset.qrReady = 'true';
        initScanner(scannerElement, root);
    }

    const firstCanvas = root.querySelector('canvas[data-qr-path]');
    if (firstCanvas && firstCanvas.dataset.qrReady !== 'true') {
        root.querySelectorAll('canvas[data-qr-path]').forEach((canvas) => { canvas.dataset.qrReady = 'true'; });
        initQrCards(root);
    }
}
