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

    /** Hari operasional berikutnya setelah $date (melewati hari libur), awal hari. */
    public static function nextOperatingDay(CarbonInterface $date): CarbonImmutable
    {
        $day = CarbonImmutable::instance($date)->startOfDay()->addDay();
        while (! self::isOperatingDay($day)) {
            $day = $day->addDay();
        }

        return $day;
    }

    /** Hari operasional sebelum $date (melewati hari libur), awal hari. */
    public static function previousOperatingDay(CarbonInterface $date): CarbonImmutable
    {
        $day = CarbonImmutable::instance($date)->startOfDay()->subDay();
        while (! self::isOperatingDay($day)) {
            $day = $day->subDay();
        }

        return $day;
    }

    /** Bulatkan ke bawah ke batas slot (detik 0), mis. 14.48 -> 14.30. */
    public static function floorToSlot(CarbonInterface $at): CarbonImmutable
    {
        $at = CarbonImmutable::instance($at)->startOfMinute();
        $minutes = $at->hour * 60 + $at->minute;

        return $at->startOfDay()->addMinutes($minutes - $minutes % self::slotMinutes());
    }

    /** Bulatkan ke atas ke batas slot, mis. 16.48 -> 17.00 (yang sudah pas tidak berubah). */
    public static function ceilToSlot(CarbonInterface $at): CarbonImmutable
    {
        $floor = self::floorToSlot($at);

        return $floor->eq(CarbonImmutable::instance($at)) ? $floor : $floor->addMinutes(self::slotMinutes());
    }

    /** [start, end] pas slot, dalam satu hari operasional dan jam buka–tutup. */
    public static function fitsSlots(CarbonInterface $start, CarbonInterface $end): bool
    {
        return self::isWithin($start, $end) && $end->gt($start)
            && self::isOnSlotBoundary($start) && self::isOnSlotBoundary($end);
    }

    /**
     * Slot terdekat yang valid untuk waktu lama yang tidak pas slot (form Ubah booking lama):
     * mulai dibulatkan ke bawah, selesai ke atas, keduanya dipotong ke jam operasional hari mulai, selesai > mulai.
     * Tanggal null bila hari mulai bukan hari operasional.
     *
     * @return array{date: ?string, start: string, end: string}
     */
    public static function snapToSlots(CarbonInterface $start, CarbonInterface $end): array
    {
        $day = CarbonImmutable::instance($start)->startOfDay();
        $open = self::openingMinutes();
        $close = self::closingMinutes();
        $slot = self::slotMinutes();
        $minutesOf = fn (CarbonImmutable $at) => (int) round($day->diffInMinutes($at, false));

        $from = min(max($minutesOf(self::floorToSlot($start)), $open), $close - $slot);
        $to = $end->isSameDay($start) ? $minutesOf(self::ceilToSlot($end)) : $close;
        $to = min(max($to, $from + $slot), $close);

        return [
            'date' => self::isOperatingDay($day) ? $day->toDateString() : null,
            'start' => self::format($from),
            'end' => self::format($to),
        ];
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
