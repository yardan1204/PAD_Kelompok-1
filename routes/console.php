<?php

use App\Services\BookingStatusSweeper;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Transisi status booking berbasis waktu (ghost -> no_show, auto check-out, pending kedaluwarsa -> rejected).
// Jalankan scheduler dengan `php artisan schedule:work` (lokal) atau cron `schedule:run` tiap menit (server).
Artisan::command('bookings:sweep', function (BookingStatusSweeper $sweeper) {
    $result = $sweeper->sweep();
    $this->info(sprintf(
        'Sweep status booking: %d ghost (no_show), %d check-out otomatis, %d pengajuan kedaluwarsa.',
        $result['no_show'], $result['completed'], $result['expired']
    ));
})->purpose('Perbarui status booking berbasis waktu (ghost, auto check-out, pending kedaluwarsa)');

Schedule::command('bookings:sweep')->everyMinute()->withoutOverlapping();
