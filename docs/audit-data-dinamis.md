# Audit Data Dinamis di View (PR 3, tahap 4)

Audit seluruh `resources/views` untuk angka, daftar opsi, label status, ringkasan, atau teks data yang
ditulis manual padahal sudah ada di database atau konstanta model/service. Nomor baris mengacu pada kode
sebelum perbaikan tahap 4 (setelah commit tahap 3, `2ec20a8`).

## Temuan yang diperbaiki

| No | Lokasi | Nilai manual | Sumber yang dipakai |
|----|--------|--------------|---------------------|
| A1 | `resources/views/rooms/index.blade.php:62` | Badge `FRI · Telkom University` | Nama unit akademik yang sedang difilter (`?unit=`); badge disembunyikan bila semua unit ditampilkan (Tugas 1A) |
| A2 | `resources/views/rooms/partials/form.blade.php:127-128` | Opsi status `available` "Tersedia" / `maintenance` "Perawatan" | `Room::STATUSES` + `Room::LIVE_STATUS_SHORT_LABELS` |
| A3 | `resources/views/dashboard/utilization.blade.php:169` | "Utilisasi aktual di bawah 30%" | `AbstractUtilizationStrategy::UNDERUTILIZED_BELOW` (dijadikan `public`) |
| A4 | `resources/views/dashboard/utilization.blade.php:192` | "Utilisasi aktual 80% atau lebih" | `AbstractUtilizationStrategy::OVERUTILIZED_FROM` (dijadikan `public`) |
| A5 | `resources/views/dashboard/borrower.blade.php:53` | Zona waktu `WIB` | Zona waktu aplikasi (`config('app.timezone')`, format `T`) |
| A6 | `resources/views/dashboard/utilization.blade.php:104` | Zona waktu `WIB` | Zona waktu aplikasi |
| A7 | `resources/views/schedules/index.blade.php:244` | Zona waktu `WIB` | Zona waktu aplikasi |
| A8 | `resources/views/bookings/partials/form.blade.php:88` | Label "sedang perawatan" | `Room::LIVE_STATUS_LABELS[Room::LIVE_MAINTENANCE]` |
| A9 | `resources/views/schedules/index.blade.php:37` (sebelum tahap 1) | "WIB · N kegiatan" | Diperbaiki di tahap 1 (zona waktu aplikasi) |

Tahap 1–3 juga mengganti data manual yang terkait fitur baru: label jumlah kalender
(`CalendarService::COUNT_LABELS`), opsi filter status (`Booking::STATUS_LABELS`), label ketersediaan ruang
(`BookingService::AVAILABILITY_LABELS`), serta daftar ruang filter dari tabel `rooms`.

## Sengaja tidak diubah

| Lokasi | Alasan |
|--------|--------|
| `resources/views/layouts/app.blade.php:54, 111, 126`, `layouts/guest.blade.php:32, 37, 42`, `rooms/qr.blade.php:51` ("Laboratorium FRI", "Campus Space · FRI", "Fakultas Rekayasa Industri") | Identitas aplikasi/institusi. Akun belum terhubung ke unit akademik (sudah dicatat di komentar layout), jadi nama fakultas per pengguna butuh perubahan skema `users`. Ini di luar lingkup PR 3. |
| `resources/views/admin/units/partials/form.blade.php:4, 11`, `rooms/partials/form.blade.php:91` | Placeholder contoh isian, bukan data. |
| `resources/views/dashboard/utilization.blade.php:44-49` | Label nama metrik untuk UI, bukan nilai data. |
| Caption `x-stat-card` di dashboard | Teks penjelas statis, sedangkan angkanya sudah berasal dari service. |

## Seeder / factory

`DatabaseSeeder` + `DemoCampusSeeder` hanya berisi 19 ruang dan 21 booking, terpusat di minggu lalu, minggu ini,
dan besok. Data ini terlalu sedikit untuk mendemokan kalender bulanan, pencarian, dan filter. Karena itu ditambahkan
`DemoVolumeSeeder`: ≥30 ruang lintas unit dan tipe, ≥200 booking tersebar 3 bulan dengan semua status,
serta jadwal kuliah mingguan berulang.

## Audit lanjutan (Revisi B4)

Nomor baris mengacu pada kode setelah commit B2 (`e703597`), sebelum perbaikan B4.

| No | Lokasi | Nilai manual | Sumber pengganti |
|----|--------|--------------|------------------|
| C1 | `resources/views/bookings/edit.blade.php:34` | Label status "Menunggu persetujuan" | `Booking::STATUS_LABELS[Booking::STATUS_PENDING]` |
| C2 | `resources/views/bookings/partials/actions/checked_in.blade.php:22` | "Sedang digunakan" | `Room::LIVE_STATUS_LABELS[Room::LIVE_OCCUPIED]` |
| C3 | `resources/views/dashboard/manager.blade.php:47` | Judul "Menunggu persetujuan" | `Booking::STATUS_LABELS[Booking::STATUS_PENDING]` |
| C4 | `resources/views/dashboard/utilization.blade.php:366` | Kolom "Tidak hadir" | `Booking::STATUS_LABELS[Booking::STATUS_NO_SHOW]` |
| C5 | `resources/js/campus-space.js` (initLiveResults, `length >= 2`) & `resources/views/rooms/index.blade.php:56` | Minimal 2 karakter kata kunci | `RoomSuggestRequest::MIN_CHARS` lewat `data-min-chars` combobox |
| C6 | `resources/views/rooms/partials/form.blade.php:50, 158` | "maksimal 30 karakter", "maksimal 2 MB" (duplikat aturan validasi) | `Room::CODE_MAX_LENGTH`, `Room::PHOTO_MAX_KB` (dipakai juga `StoreRoomRequest`) |
| C7 | `resources/views/layouts/app.blade.php:56, 113, 128`, `layouts/guest.blade.php:32, 37, 42` | Teks unit "Laboratorium FRI", "Campus Space · FRI", "Fakultas Rekayasa Industri" | Tabel `academic_units` (view composer `campusUnits`): kode unit, atau nama bila hanya satu unit |
| C8 | `resources/views/rooms/qr.blade.php:51` | "Campus Space · FRI" pada kartu QR | Kode unit akademik ruang tersebut |

Catatan: teks hint validasi lain (mis. "Wajib diisi") dan placeholder contoh isian tetap ditulis di view karena bukan data.
