// Interaksi ringan form Campus Space (validasi klien, kapasitas, rentang waktu).
// Lihat resources/js/campus-space.js; file yang sama disisipkan layout saat mode CDN.
import './campus-space.js';

// Fitur QR (pemindai kamera & gambar QR) dipisah jadi chunk sendiri, hanya diunduh di halaman yang memakainya
// (scan.index, rooms.qr.index). Dicek saat halaman dimuat dan setelah setiap navigasi SPA (cs:page-load dari
// campus-space.js), lalu initQr(root) dipanggil karena modul hanya dieksekusi sekali.
function loadQr(root) {
    if (root && root.querySelector('[data-qr-scanner], canvas[data-qr-path]')) {
        import('./qr.js').then(({ initQr }) => initQr(root));
    }
}

loadQr(document);
document.addEventListener('cs:page-load', (event) => loadQr(event.detail?.root || document));
