<?php

namespace App\Services;

use App\Models\Booking;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Transisi status otomatis berbasis waktu (satu sumber untuk semua halaman, scheduler, dan ekspor):
 *  - ghost booking : approved tanpa check-in lewat GHOST_TOLERANCE_MINUTES setelah mulai -> no_show
 *  - auto check-out: checked_in yang melewati end_time -> completed, checked_out_at = end_time, checkout_method auto
 *  - pending kedaluwarsa: pending yang waktu mulainya sudah tiba -> rejected ("Tidak diproses sebelum waktu mulai")
 *
 * Setiap transisi adalah satu UPDATE bersyarat status (WHERE status = ...), jadi atomik, aman untuk banyak
 * request bersamaan, dan idempotent (sweep kedua tidak mengubah apa pun). $now bisa diinjeksi untuk test.
 * Dijalankan oleh command bookings:sweep (scheduler, tiap menit) dan middleware sweep (maks. sekali per menit).
 */
class BookingStatusSweeper
{
    public const EXPIRED_REASON = 'Tidak diproses sebelum waktu mulai';

    private const THROTTLE_LOCK = 'bookings:status-sweep';

    /** @return array{no_show: int, completed: int, expired: int} jumlah booking yang berubah per transisi */
    public function sweep(?CarbonInterface $now = null): array
    {
        $now ??= now();

        return DB::transaction(fn () => [
            'no_show' => $this->markGhostBookings($now),
            'completed' => $this->autoCheckOut($now),
            'expired' => $this->expirePending($now),
        ]);
    }

    /**
     * Sweep ringan saat request: maksimal sekali per menit untuk seluruh aplikasi (cache lock 60 detik yang
     * dibiarkan kedaluwarsa). Mengembalikan null bila sweep dilewati karena baru saja dijalankan.
     */
    public function sweepThrottled(?CarbonInterface $now = null): ?array
    {
        return Cache::lock(self::THROTTLE_LOCK, 60)->get() ? $this->sweep($now) : null;
    }

    // Sama dengan Booking::isGhostBooking(): tepat di menit ke-15 check-in masih dibuka, menit ke-16 no_show.
    private function markGhostBookings(CarbonInterface $now): int
    {
        return Booking::query()
            ->where('status', Booking::STATUS_APPROVED)
            ->whereNull('checked_in_at')
            ->where('start_time', '<', $now->copy()->subMinutes(Booking::GHOST_TOLERANCE_MINUTES))
            ->update(['status' => Booking::STATUS_NO_SHOW, 'updated_at' => $now]);
    }

    // checked_out_at = end_time (bukan waktu sweep) agar jam aktual utilisasi tidak membengkak.
    private function autoCheckOut(CarbonInterface $now): int
    {
        return Booking::query()
            ->where('status', Booking::STATUS_CHECKED_IN)
            ->where('end_time', '<', $now)
            ->update([
                'status' => Booking::STATUS_COMPLETED,
                'checked_out_at' => DB::raw('end_time'),
                'checkout_method' => Booking::CHECKOUT_AUTO,
                'updated_at' => $now,
            ]);
    }

    // Selaras dengan approve(): pengajuan yang waktu mulainya sudah tiba tidak bisa disetujui lagi.
    private function expirePending(CarbonInterface $now): int
    {
        return Booking::query()
            ->where('status', Booking::STATUS_PENDING)
            ->where('start_time', '<=', $now)
            ->update([
                'status' => Booking::STATUS_REJECTED,
                'rejection_reason' => self::EXPIRED_REASON,
                'updated_at' => $now,
            ]);
    }
}
