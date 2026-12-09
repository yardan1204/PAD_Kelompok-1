<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).

## Menjalankan MySQL di XAMPP

1. Jalankan MySQL dari XAMPP.
2. Impor `database/campus_space_xampp.sql` melalui phpMyAdmin. Skrip membuat database `campus_space_xampp` beserta tabel dan data demo.
3. Pastikan konfigurasi `.env` memakai koneksi MySQL:

   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=campus_space_xampp
   DB_USERNAME=root
   DB_PASSWORD=
   ```

   Sesuaikan username dan password jika instalasi MySQL Anda tidak memakai kredensial bawaan XAMPP.
4. Jalankan `php artisan config:clear` agar Laravel membaca konfigurasi terbaru.
5. Jalankan `php artisan migrate` untuk menerapkan migration yang lebih baru dari isi file SQL
   (mis. kolom `checkout_method`). Untuk data demo yang banyak: `php artisan db:seed --class=DemoVolumeSeeder`.

Akun demo yang diimpor hanya untuk pengembangan lokal; kata sandi semua akun demo adalah `password`.

## Status booking otomatis (scheduler)

Status booking berbasis waktu diperbarui oleh `BookingStatusSweeper`:

- booking disetujui yang tidak check-in hingga 15 menit setelah mulai menjadi **Tidak hadir** (ghost booking);
- booking yang sedang dipakai (check-in) dan melewati waktu selesai di-check-out otomatis (`checked_out_at` = waktu selesai, ditandai "Check-out otomatis");
- pengajuan yang belum diproses saat waktu mulainya tiba menjadi **Ditolak** dengan alasan "Tidak diproses sebelum waktu mulai".

Jalankan scheduler agar sweep berjalan tiap menit:

```bash
php artisan schedule:work      # lokal / pengembangan
php artisan bookings:sweep     # sekali jalan (manual)
```

Di server, pasang cron `* * * * * php /path/ke/proyek/artisan schedule:run`. Bila scheduler tidak aktif,
sweep tetap berjalan maksimal sekali per menit saat ada halaman yang dibuka (middleware `sweep`).


## Jam operasional ruang

Jam operasional diatur di satu tempat, `config/campus.php` (dibaca lewat `App\Support\OperatingHours`):
06.00–21.00, Senin–Sabtu (Minggu libur), slot 30 menit. Nilai ini dipakai untuk jam tersedia di laporan
utilisasi & XLSX (6 hari x 15 jam = 90 jam per ruang per minggu), validasi booking & jadwal, pilihan jam di
form peminjaman, dan grid jam di Jadwal Ruangan. Jam buka/tutup dapat diubah lewat `CAMPUS_OPENING_TIME`
dan `CAMPUS_CLOSING_TIME` di `.env`.
