# Campus Space React

Campus Space menyediakan booking dan jadwal ruangan TULT, Cacuk, dan Mangudu. Di situs produksi, sesi login, pengajuan, dokumen, persetujuan dan kunjungan tersimpan di D1. Pages Functions memeriksa sesi dan pemilik booking sebelum meminta simulator Seyven membuka pintu.

Super Admin dapat mencetak QR produksi melalui halaman Ruangan. QR tetap berlaku sampai diganti oleh pengelola. Check-in dibuka tepat pada jam mulai dan ditutup pada jam selesai setiap hari peminjaman (WIB). Dengan akun masing-masing, peserta dan peminjam dapat memilih Scan biasa untuk absensi. Scan dan buka kunci hanya untuk peminjam dan mencatat check-in setelah Seyven mengonfirmasi unlock. Gunakan QR yang dicetak dari versi server.

## Akun demo lokal

Gunakan mahasiswa@campus.test, dosen@campus.test, admin@campus.test, atau superadmin@campus.test dengan kata sandi demo `campus-demo`. Mahasiswa dan dosen memakai menu peminjam. Admin mengelola operasi dan Super Admin juga mengelola data master. Semua akun dan perubahan demo hanya berlaku pada browser tersebut.

## Menjalankan

Gunakan Node.js 22.13 atau lebih baru, jalankan `npm ci`, lalu `npm run dev`. Jalankan `npm test` dan `npm run build` untuk verifikasi. Cloudflare Pages otomatis membangun cabang `main` dari repositori kelompok `yardan1204/PAD_Kelompok-1`. Root build adalah `frontend`, perintah build `npm run build`, dan output `dist`. Situs produksi tersedia di [Campus Space](https://campusspaces-fri.pages.dev).

## Integrasi Seyven

Binding `DB` mengarah ke `campus-space-booking`. Setelah migrasi D1, jalankan `node scripts/provision-seyven.mjs` dari folder ini untuk memasangkan ruang yang ada di katalog Booking Ruangan dengan Seyven. ID SQLite Laravel digunakan jika kode ruangnya cocok. Script memakai kembali pintu dan akun yang sudah ada. Key unik simulator disimpan dalam secret Pages `SEYVEN_DOOR_KEYS`. Jalankan kembali setelah rotasi key di Seyven. Cetak ulang QR jika token ruangan diperbarui.

Provisioning mengambil `CLOUDFLARE_ACCOUNT_ID`, `CLOUDFLARE_API_TOKEN`, `SEYVEN_DATABASE_ID`, `WRANGLER_JS` (path CLI Wrangler) dan `CAMPUS_CREDENTIAL_FILE` (file privat di luar repositori untuk akun baru) dari environment proses administrasi.

## Operasional

Di Dashboard, pilih **Absensi** untuk mencatat ID dan nama per orang, lalu checkout dengan ID yang sama. Ruang menjadi occupied selama ada peserta di dalam. Ruang dengan jadwal aktif tanpa peserta tercatat menjadi booked. Perawatan ditandai tersendiri.

Pemakaian dihitung dari check-in pertama sampai check-out terakhir per peminjaman dan hari. Sesi aktif memakai waktu berjalan. Persentase utilisasi memakai jam tersedia Senin–Jumat pukul 07.00–17.00 WIB. Untuk sesi QR, tekan **Buka gagang** pada simulator selama jendela unlock lima detik. Campus Space mencocokkan ID scan dan pintu pada log Seyven. Scan tanpa pembukaan gagang setelah jendela berakhir tercatat sebagai ghost booking dengan durasi aktual nol. Log yang belum tersedia ditandai belum terverifikasi.

SLA awal 24 jam kalender dapat diubah untuk pengajuan berikutnya pada tab Approval & SLA. Persetujuan dan penolakan menyimpan waktu keputusan.

## Pembacaan meter

Pada tab Meter energi masukkan daya dalam watt dan total energi meter dalam kWh, atau impor file JSON keluaran gateway. Contoh satu baris data:

```json
[{"roomId":"TULT-0805","measuredAt":"2026-01-08T09:30:00+07:00","watts":710.5,"kwh":1482.63}]
```

Setiap meter diidentifikasi dengan kode ruang. Gateway harus mengirim register energi kumulatif yang meningkat secara konsisten. Catatan identik pada waktu dan ruang yang sama dapat diimpor kembali.

## PC melalui Veyon

Pada komputer operator jaringan lab, siapkan Veyon WebAPI dengan akses yang telah diotorisasi. Buat inventaris privat `inventory.local` di luar repositori, misalnya:

```json
{"gateway":"http://127.0.0.1:11080","rooms":[{"roomId":"TULT-0805","hosts":["PC-LAB-01","PC-LAB-02"]}]}
```

Tetapkan environment variable VEYON_KEY_NAME dan VEYON_KEY_FILE ke nama dan lokasi private key Veyon yang sudah diotorisasi. Kolektor membaca status login untuk host yang terdaftar. Gunakan HTTPS pada gateway nonlokal. Jalankan dari root repositori:

```sh
node scripts/veyon-snapshot.mjs inventory.local snapshot.json
```

Impor snapshot di tab PC Veyon. Kolom terpakai berarti ada sesi pengguna yang login. Respons sukses dengan login kosong dihitung tidak terpakai. Kegagalan koneksi atau pembacaan dihitung tidak diketahui. Hasil hanya memuat hitungan per ruangan dan waktu pembacaan. Input manual tersedia ketika kolektor belum terhubung. [Veyon WebAPI](https://docs.veyon.io/en/latest/developer/webapi.html)
