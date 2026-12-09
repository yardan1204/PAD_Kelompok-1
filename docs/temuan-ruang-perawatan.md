# Temuan R5 — Ruang perawatan masih bisa "dibooking"

Reproduksi dilakukan sebelum perbaikan, dengan feature test sementara pada SQLite in-memory dan waktu dibekukan
di Selasa, 8 Desember 2026 pukul 09.00 WIB. Skenarionya sebagai berikut:

1. Ruang `R-M` awalnya tersedia.
2. Ada satu booking **approved** pukul 09.05 dan satu booking **pending** untuk besok.
3. Status ruang lalu diubah menjadi **perawatan**.
4. Setiap jalur dicoba sebagai peminjam atau kepala lab.

## Hasil reproduksi

| Jalur | Hasil sebelum perbaikan | Lokasi |
|---|---|---|
| Ajukan booking baru (`POST bookings.store`) | Ditolak: "Ruangan sedang dalam perawatan." | `BookingService::submitBooking` → `checkRoomAvailability` |
| Ubah booking pending ke ruang itu (`PUT bookings.update`) | Ditolak (pesan sama) | `BookingService::updateBooking` |
| Setujui booking pending di ruang itu (`bookings.approve`) | Ditolak (pesan sama) | `BookingService::approve` |
| **Tambah jadwal kuliah** di ruang itu (`POST schedules.store`) | **Diterima**, jadwal tersimpan | `ScheduleService::create` tidak memeriksa status ruang |
| **Check-in** booking approved di ruang itu (scan QR / `scan.confirm`) | **Diterima**, status menjadi `checked_in` | `BookingService::evaluateScan` / `scanRoom` dan `Booking::performCheckIn` tidak memeriksa status ruang |
| Endpoint `bookings.availability` | Ruang perawatan **tetap dikirim** (`selectable: false`) | `BookingService::roomAvailability` |
| Form Ajukan (`bookings.create`) | Ruang perawatan **tetap ada** di `<select>` (hanya `disabled`) | `BookingService::roomsForBooking` memuat semua ruang |
| `bookings.create?room_id=<ruang perawatan>` | Diabaikan **tanpa pesan** | `BookingController::create` |
| Form Ubah booking yang ruangnya kini perawatan | Opsi ruang itu **diaktifkan** (`@disabled(... && $selectedRoom != $room->id)`); submit lalu ditolak server tanpa penjelasan sebelumnya | `bookings/partials/form.blade.php` |

## Penyebab

1. **Klien: `choose()` di sumber combobox `booking-rooms`** (`resources/js/campus-space.js`)
   menjalankan `option.disabled = false` untuk ruang apa pun yang dipilih dari hasil pencarian.
   - Opsi `<select>` yang sengaja dinonaktifkan server (ruang perawatan) bisa aktif kembali bila data pencarian
     berbeda dari HTML awal, misalnya status ruang berubah setelah halaman dimuat.
   - Setelah itu, opsi tersebut tetap aktif di `<select>` asli yang menjadi fallback bila pencarian gagal.
   - Pengajuan tetap ditolak server, tetapi pengguna baru tahu setelah mengirim form.
2. **Server: dua jalur tanpa pemeriksaan status ruang.**
   - Pembuatan dan perubahan jadwal (`ScheduleService`).
   - Check-in, baik lewat scan QR ruangan maupun kode cadangan.

   Akibatnya ruang perawatan tetap bisa "terpakai": jadwal kuliah masuk ke ruang itu, dan booking yang disetujui
   sebelum ruang masuk perawatan masih bisa check-in.
3. **Ruang perawatan tetap tampil** di pilihan form booking dan endpoint availability, jadi masih terlihat seperti
   pilihan yang sah.
4. **Kebingungan dengan status fasilitas "Perawatan".**
   - `Facility::STATUS_LABELS['maintenance']` juga berlabel **"Perawatan"**.
   - Ruang yang salah satu fasilitasnya (mis. proyektor) sedang perawatan tetap berstatus *available*.
   - Di detail ruang, badge "Perawatan" milik fasilitas tampil berdampingan dengan tombol "Ajukan Peminjaman".
   - Ini **bukan** bug status ruang; ruang tersebut memang boleh dipinjam. Namun label yang sama membuatnya
     tampak seperti ruang perawatan.

## Perbaikan (commit R5)

- **Ruang perawatan tidak lagi ditampilkan** di pilihan ruang form booking, form jadwal, endpoint
  `bookings.availability`, dan endpoint slot. Pengecualiannya form Ubah booking: bila ruang booking itu kini
  perawatan, tampil peringatan "Ruang ini sedang perawatan, pilih ruang lain."
- **`choose()` tidak lagi mengaktifkan opsi yang dinonaktifkan server.**
- **Server menolak dengan pesan yang sama** ("Ruangan sedang dalam perawatan.") pada:
  - submit, update, dan approve booking (sudah ada sebelumnya);
  - pembuatan dan perubahan jadwal;
  - check-in lewat scan QR dan kode cadangan.

  Check-out tetap diizinkan agar peminjam yang sedang di ruangan bisa menutup sesinya.
- **`bookings.create?room_id=<ruang perawatan>`** diabaikan dan menampilkan pesan.
- **Tombol atau tautan ajukan disembunyikan** untuk ruang perawatan di:
  - detail ruang;
  - detail tanggal dan grid jam kalender;
  - halaman hasil pindai.
- **Saat status ruang diubah menjadi perawatan**, halaman ubah ruang menampilkan daftar booking pending/approved
  mendatang di ruang itu sebagai peringatan. Tidak ada booking yang dibatalkan otomatis.
- **Label status fasilitas di detail ruang diperjelas** menjadi "Fasilitas perawatan", supaya tidak tertukar
  dengan status ruang.
