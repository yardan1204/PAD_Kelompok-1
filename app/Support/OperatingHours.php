<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Jam operasional ruang dari config/campus.php (satu sumber): jam buka/tutup, hari operasional, panjang slot.
 * Dipakai UtilizationPeriod (jam tersedia), validasi booking & jadwal, pilihan jam form booking, dan grid kalender.
 */
final class OperatingHours
{
    /** Menit sejak 00.00 saat ruang buka (06:00 -> 360). */
    public static function openingMinutes(): int
    {
        return self::toMinutes((string) config('campus.opening_time', '06:00'));
    }

    /** Menit sejak 00.00 saat ruang tutup (21:00 -> 1260). */
    public static function closingMinutes(): int
    {
        return self::toMinutes((string) config('campus.closing_time', '21:00'));
    }

    public static function slotMinutes(): int
    {
        return max(1, (int) config('campus.slot_minutes', 30));
    }

    /** @return list<int> hari ISO (Senin = 1 ... Minggu = 7) */
    public static function operatingDays(): array
    {
        return array_values(array_map('intval', (array) config('campus.operating_days', [1, 2, 3, 4, 5, 6])));
    }

    public static function isOperatingDay(CarbonInterface $day): bool
    {
        return in_array($day->dayOfWeekIso, self::operatingDays(), true);
    }

    /** Jam operasional per hari (06.00–21.00 -> 15). */
    public static function dailyHours(): float
    {
        return (self::closingMinutes() - self::openingMinutes()) / 60;
    }

    public static function opensAt(CarbonInterface $day): CarbonImmutable
    {
        return CarbonImmutable::instance($day)->startOfDay()->addMinutes(self::openingMinutes());
    }

    public static function closesAt(CarbonInterface $day): CarbonImmutable
    {
        return CarbonImmutable::instance($day)->startOfDay()->addMinutes(self::closingMinutes());
    }

    /** @return list<string> jam mulai slot "HH:MM" (06:00 ... 20:30) */
    public static function startSlots(): array
    {
        return self::times(self::openingMinutes(), self::closingMinutes() - self::slotMinutes());
    }

    /** @return list<string> jam selesai slot "HH:MM" (06:30 ... 21:00) */
    public static function endSlots(): array
    {
        return self::times(self::openingMinutes() + self::slotMinutes(), self::closingMinutes());
    }

    /** Menit & detik tepat di batas slot (mis. 08.00 / 08.30). */
    public static function isOnSlotBoundary(CarbonInterface $at): bool
    {
        return $at->second === 0 && ($at->hour * 60 + $at->minute) % self::slotMinutes() === 0;
    }

    /** [start, end] jatuh pada satu hari operasional dan di dalam jam buka–tutup. */
    public static function isWithin(CarbonInterface $start, CarbonInterface $end): bool
    {
        return $start->isSameDay($end)
            && self::isOperatingDay($start)
            && $start->gte(self::opensAt($start))
            && $end->lte(self::closesAt($start));
    }

    /** "06.00–21.00" */
    public static function label(): string
    {
        return self::dotted(self::openingMinutes()) . '–' . self::dotted(self::closingMinutes());
    }

    /** "Senin–Sabtu" (rentang hari operasional berurutan) atau daftar nama hari. */
    public static function daysLabel(): string
    {
        $days = self::operatingDays();
        sort($days);
        $name = fn (int $iso) => DateFormat::dayName(CarbonImmutable::create(2024, 1, 1)->addDays($iso - 1));

        if ($days !== [] && $days === range($days[0], end($days)) && count($days) > 1) {
            return $name($days[0]) . '–' . $name(end($days));
        }

        return implode(', ', array_map($name, $days));
    }

    /** Nama hari libur, mis. "Minggu". */
    public static function closedDaysLabel(): string
    {
        $closed = array_diff(range(1, 7), self::operatingDays());

        return implode(', ', array_map(
            fn (int $iso) => DateFormat::dayName(CarbonImmutable::create(2024, 1, 1)->addDays($iso - 1)),
            $closed
        ));
    }

    /** "06:00" -> menit sejak 00.00 */
    public static function toMinutes(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time) + [0, 0]);

        return $hour * 60 + $minute;
    }

    /** 360 -> "06:00" */
    public static function format(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /** 360 -> "06.00" */
    public static function dotted(int $minutes): string
    {
        return str_replace(':', '.', self::format($minutes));
    }

    /** @return list<string> */
    private static function times(int $from, int $to): array
    {
        $times = [];
        for ($minute = $from; $minute <= $to; $minute += self::slotMinutes()) {
            $times[] = self::format($minute);
        }

        return $times;
    }
}
