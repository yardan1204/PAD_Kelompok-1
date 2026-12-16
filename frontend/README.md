# Campus Space React

Demo Super Admin dengan 15 ruang awal di TULT, KU2, dan Gedung Mangudu. Klik Login pada akun demo yang telah terisi. Dropdown Data Master berisi Gedung, Fakultas, Ruangan, Pengguna, serta Role dan Hak Akses. Cetak QR Ruangan tersedia di halaman Ruangan. Perubahan ruangan langsung tersedia di katalog, peminjaman, kalender, dan dashboard.

Data dan token QR tersimpan pada browser dan alamat aplikasi yang sama. Untuk mencoba QR, buka tautan dari Cetak QR Ruangan atau pindai gambarnya melalui halaman Pindai QR pada browser tersebut. Check-in memerlukan peminjaman yang sudah disetujui milik akun aktif, dengan jendela 15 menit sebelum hingga 15 menit sesudah jam mulai. Check-out juga tersedia melalui Kampusku. Akun tambahan menggunakan email dan kata sandi yang dibuat di halaman Pengguna.

## Akun demo

Gunakan mahasiswa@campus.test, dosen@campus.test, admin@campus.test, atau superadmin@campus.test dengan kata sandi demo `campus-demo`. Mahasiswa dan dosen memakai menu peminjam. Admin mengelola operasi dan Super Admin juga mengelola data master. Semua akun dan perubahan demo hanya berlaku pada browser tersebut.

## Menjalankan

Gunakan Node.js 22, jalankan `npm ci`, lalu `npm run dev`. Jalankan `npm test` dan `npm run build` untuk verifikasi. Cloudflare Pages otomatis membangun cabang `main` dari repositori kelompok `yardan1204/PAD_Kelompok-1`. Root build adalah `frontend`, perintah build `npm run build`, dan output `dist`. Situs produksi tersedia di [Campus Space](https://final-tubes-react.pages.dev).

## Operasional

Di Dashboard, pilih **Absensi** untuk mencatat ID dan nama per orang, lalu checkout dengan ID yang sama. Ruang menjadi occupied selama ada peserta di dalam. Ruang dengan jadwal aktif tanpa peserta tercatat menjadi booked. Perawatan ditandai tersendiri.

Utilisasi membandingkan gabungan interval pemakaian dengan gabungan interval jadwal, terhadap jam tersedia Senin–Jumat pukul 07.00–17.00 WIB. Minggu berjalan hanya mencakup waktu yang telah berlalu. Durasi beberapa peserta yang hadir bersama dihitung sekali. SLA awal 24 jam kalender dapat diubah untuk pengajuan berikutnya pada tab Approval & SLA. Persetujuan dan penolakan menyimpan waktu keputusan.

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
