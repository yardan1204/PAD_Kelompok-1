<?php

namespace Database\Seeders\Concerns;

use App\Models\Booking;
use App\Support\OperatingHours;
use Carbon\CarbonImmutable;

/**
 * Waktu booking demo yang bergantung pada "sekarang" (jendela check-in & sedang dipakai), selalu pas slot 30 menit
 * dan di dalam jam/hari operasional (OperatingHours). Null = di luar jam operasional: booking itu dilewati seeder.
 */
trait DemoSlotTimes
{
    /**
     * Booking disetujui yang jendela check-in-nya terbuka: mulai = slot saat ini bila belum lewat batas check-in,
     * selain itu slot berikutnya (mulai ≤ 15 menit lagi). Selesai = mulai + 2 jam, dipotong jam tutup.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    protected function checkInWindowSlot(CarbonImmutable $now): ?array
    {
        $floor = OperatingHours::floorToSlot($now);
        $start = $now->lt($floor->addMinutes(Booking::GHOST_TOLERANCE_MINUTES))
            ? $floor
            : $floor->addMinutes(OperatingHours::slotMinutes());

        return $this->slotFrom($start, $now);
    }

    /**
     * Booking yang sedang dipakai: mulai = slot saat ini (≤ sekarang), selesai = mulai + 2 jam (dipotong jam tutup,
     * selalu > sekarang).
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    protected function inUseSlot(CarbonImmutable $now): ?array
    {
        return $this->slotFrom(OperatingHours::floorToSlot($now), $now);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable}|null */
    private function slotFrom(CarbonImmutable $start, CarbonImmutable $now): ?array
    {
        $end = min($start->addHours(2), OperatingHours::closesAt($start));

        if (! OperatingHours::fitsSlots($start, $end) || $end->lte($now)) {
            return null;
        }

        return [$start, $end];
    }

    protected function warnSkipped(string $what): void
    {
        $this->command?->warn("{$what} dilewati: di luar jam operasional (" . OperatingHours::daysLabel() . ', '
            . OperatingHours::label() . ').');
    }
}
