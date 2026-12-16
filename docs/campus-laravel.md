# Campus Space di Laravel

Cloudflare Pages tetap membangun `frontend` dari branch `main`. Instalasi Laravel memakai komponen React yang sama di `/campus` dan sesi Laravel di `/campus-api`. Data peminjaman, akun, QR dan dokumen Laravel terpisah dari D1. Jadwal publik dibaca dari `frontend/src/publishedRoomSchedule.js`. Log akses Seyven dicocokkan lewat referensi scan per pintu.

## Menjalankan di lokal

1. Siapkan dependensi Composer, Node, konfigurasi database Laravel, APP_KEY dan zona waktu Asia/Jakarta. Cadangkan database yang sudah dipakai.
2. Atur `CAMPUS_UI=true` dan `CAMPUS_SUPERADMIN_ONLY=false` di `.env`. Jalankan perintah berikut dari root proyek.

```sh
php artisan config:clear
php artisan migrate
npm --prefix frontend ci
php artisan db:seed --class=CampusSpaceSeeder
npm run build:campus
php artisan serve
```

Seeder membaca inventaris dari React. Di lingkungan local dan testing saja, seeder menambahkan empat akun presentasi jika belum ada serta mengarsipkan ruang contoh lama tanpa menghapus riwayat. Jangan gunakan akun presentasi untuk akses fisik. Untuk kembali ke antarmuka Blade, atur `CAMPUS_UI=false` lalu bersihkan cache konfigurasi. Mode Campus menonaktifkan rute lama agar aturan peminjaman dan scan konsisten.

## Akses dan pelaporan

- Sediakan berkas JSON di luar web root dan Git. Atur `CAMPUS_SEYVEN_DOORS_FILE` ke lokasi absolutnya. Isinya berupa array objek dengan properti `id` numerik, `code` sesuai kode ruang, dan `apiKey` privat per pintu. Batasi pembacaan pada proses server. Pastikan batas POST server mendukung PDF 10 MB.
- Scan biasa mencatat kehadiran tanpa mengirim unlock. Unlock hanya tersedia untuk peminjam dengan pengajuan disetujui dan QR ruang yang cocok, sejak jam mulai hingga sebelum jam selesai WIB.
- Log unlock yang tidak diikuti aktivitas gagang dalam jendela lima detik atau sebelum check-out yang lebih awal menjadi ghost. Jika bukti unlock tidak tersedia, laporan menunggu verifikasi. Scan ghost tidak menambah jumlah hadir atau durasi. Kehadiran peserta lain tetap dihitung.
- Laporan menghitung akun unik per peminjaman per tanggal, termasuk peminjam yang hadir. Durasi dihitung dari check-in sah pertama sampai check-out terakhir atau waktu sekarang untuk sesi aktif. Gunakan akun berbeda untuk setiap peserta.
- Uji regresi dengan `php vendor/bin/phpunit` dan jalankan `node --test` dari folder frontend. Uji otomatis memakai SQLite sementara dan respons Seyven tiruan.
