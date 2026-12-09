<?php

namespace App\Http\Middleware;

use App\Services\BookingStatusSweeper;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Jalur cadangan bila scheduler (bookings:sweep) tidak aktif di server: sebelum halaman yang membaca status
 * booking (dashboard, utilisasi & ekspor, kalender, Jelajahi/status live ruang, peminjaman, scan), status
 * berbasis waktu disapu — maksimal sekali per menit untuk seluruh aplikasi (BookingStatusSweeper::sweepThrottled).
 */
class SweepBookingStatuses
{
    public function __construct(private readonly BookingStatusSweeper $sweeper)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->sweeper->sweepThrottled();

        return $next($request);
    }
}
