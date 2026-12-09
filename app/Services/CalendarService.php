<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Room;
use App\Models\Schedule;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Kegiatan ruang dalam bentuk seragam untuk view kalender / jadwal mendatang:
 * jadwal kuliah (Schedule, status != cancelled) + peminjaman yang sudah disetujui
 * (approved, checked_in, completed). Pending/rejected/cancelled/no_show tidak ditampilkan.
 *
 * Bentuk satu kegiatan:
 *   ['type' => 'schedule'|'booking', 'title' => string, 'room_id' => int, 'room_name' => string,
 *    'room_code' => string, 'start' => Carbon, 'end' => Carbon, 'status' => string]
 */
class CalendarService
{
    public const TYPE_SCHEDULE = 'schedule';
    public const TYPE_BOOKING = 'booking';

    public const TYPE_LABELS = [
        self::TYPE_SCHEDULE => 'Jadwal kuliah',
        self::TYPE_BOOKING => 'Peminjaman disetujui',
    ];

    private const VISIBLE_BOOKING_STATUSES = [
        Booking::STATUS_APPROVED,
        Booking::STATUS_CHECKED_IN,
        Booking::STATUS_COMPLETED,
    ];

    // Jumlah per sel kalender bulanan: disetujui = jadwal kuliah + booking yang terlihat di atas,
    // menunggu = booking pending (hanya angka, tanpa nama/keperluan peminjam).
    public const COUNT_APPROVED = 'approved';
    public const COUNT_PENDING = 'pending';

    public const COUNT_LABELS = [
        self::COUNT_APPROVED => 'Disetujui',
        self::COUNT_PENDING => 'Menunggu',
    ];

    /** Kegiatan terdekat sebuah ruang yang belum selesai (untuk detail ruang). */
    public function upcomingForRoom(Room $room, int $limit = 5, ?CarbonInterface $now = null): Collection
    {
        $now ??= now();

        return $this->events($now, null, $room->id)
            ->take($limit)
            ->values();
    }

    /**
     * Kalender satu minggu (Senin-Minggu) yang memuat $date (default: minggu berjalan).
     *
     * @return array{start: CarbonInterface, end: CarbonInterface, total: int,
     *               days: list<array{date: CarbonInterface, is_today: bool, events: Collection}>}
     */
    public function week(?CarbonInterface $date = null, ?int $roomId = null): array
    {
        $date ??= now();
        $start = $date->copy()->startOfWeek();
        $end = $date->copy()->endOfWeek();

        // Hanya kegiatan yang MULAI di minggu ini, dikelompokkan menurut tanggal mulai.
        $events = $this->events($start, $end, $roomId)
            ->filter(fn (array $e) => $e['start']->between($start, $end))
            ->groupBy(fn (array $e) => $e['start']->toDateString());

        $days = [];
        for ($day = $start->copy(); $day->lte($end); $day = $day->copy()->addDay()) {
            $days[] = [
                'date' => $day,
                'is_today' => $day->isSameDay(now()),
                'events' => ($events[$day->toDateString()] ?? collect())->values(),
            ];
        }

        return [
            'start' => $start,
            'end' => $end,
            'total' => $events->flatten(1)->count(),
            'days' => $days,
        ];
    }

    /**
     * Kalender satu bulan dalam grid minggu penuh (Senin-Minggu, sama dengan week()) untuk SATU ruang.
     * Jumlah dihitung dengan query agregat GROUP BY tanggal mulai dalam rentang grid (3 query, tanpa
     * memuat model). Tanpa ruang ($roomId null) tidak ada query: grid saja dengan jumlah 0, karena
     * hitungan gabungan semua ruang tidak bisa dipakai untuk melihat apakah satu ruang kosong.
     *
     * @return array{month: CarbonInterface, start: CarbonInterface, end: CarbonInterface,
     *               totals: array{approved: int, pending: int},
     *               weeks: list<list<array{date: CarbonInterface, is_today: bool, in_month: bool,
     *                                      is_past: bool, counts: array{approved: int, pending: int}}>>}
     */
    public function month(CarbonInterface $date, ?int $roomId = null): array
    {
        $month = $date->copy()->startOfMonth()->startOfDay();
        $start = $month->copy()->startOfWeek();
        $end = $month->copy()->endOfMonth()->endOfWeek();

        [$schedules, $approved, $pending] = $roomId === null ? [[], [], []] : [
            $this->countPerDay(Schedule::query()->where('status', '!=', 'cancelled'), $start, $end, $roomId),
            $this->countPerDay(Booking::query()->whereIn('status', self::VISIBLE_BOOKING_STATUSES), $start, $end, $roomId),
            $this->countPerDay(Booking::query()->where('status', Booking::STATUS_PENDING), $start, $end, $roomId),
        ];

        $today = now()->startOfDay();
        $totals = [self::COUNT_APPROVED => 0, self::COUNT_PENDING => 0];
        $weeks = [];
        $index = 0;

        for ($day = $start->copy(); $day->lte($end); $day = $day->copy()->addDay(), $index++) {
            $key = $day->toDateString();
            $inMonth = $day->isSameMonth($month);
            $counts = [
                self::COUNT_APPROVED => ($schedules[$key] ?? 0) + ($approved[$key] ?? 0),
                self::COUNT_PENDING => $pending[$key] ?? 0,
            ];

            if ($inMonth) {
                $totals[self::COUNT_APPROVED] += $counts[self::COUNT_APPROVED];
                $totals[self::COUNT_PENDING] += $counts[self::COUNT_PENDING];
            }

            $weeks[intdiv($index, 7)][] = [
                'date' => $day,
                'is_today' => $day->isSameDay($today),
                'in_month' => $inMonth,
                'is_past' => $day->lt($today),
                'counts' => $counts,
            ];
        }

        return [
            'month' => $month,
            'start' => $start,
            'end' => $end,
            'totals' => $totals,
            'weeks' => array_values($weeks),
        ];
    }

    /**
     * Kegiatan satu ruang per tanggal (Y-m-d => Collection kegiatan, urut jam) dalam grid bulan $date:
     * jadwal kuliah + peminjaman disetujui (pending tidak dirinci). Untuk detail tanggal di kalender bulanan.
     *
     * @return array<string, Collection>
     */
    public function monthEvents(CarbonInterface $date, int $roomId): array
    {
        $start = $date->copy()->startOfMonth()->startOfDay()->startOfWeek();
        $end = $date->copy()->endOfMonth()->endOfWeek();

        return $this->events($start, $end, $roomId)
            ->filter(fn (array $e) => $e['start']->between($start, $end))
            ->groupBy(fn (array $e) => $e['start']->toDateString())
            ->map(fn (Collection $events) => $events->values())
            ->all();
    }

    /**
     * Pilihan tahun kalender: dari tahun data jadwal/peminjaman paling awal sampai tahun ini + 1
     * (tahun yang sedang ditampilkan selalu ikut).
     *
     * @return list<int>
     */
    public function yearRange(?CarbonInterface $include = null): array
    {
        $now = now()->year;
        $first = collect([Schedule::query()->min('start_time'), Booking::query()->min('start_time')])
            ->filter()
            ->map(fn ($at) => CarbonImmutable::parse($at)->year)
            ->min() ?? $now;

        return range(min($first, $now, $include?->year ?? $now), max($now + 1, $include?->year ?? $now));
    }

    /**
     * Jumlah baris per tanggal mulai (Y-m-d => int) dalam [$from, $to].
     *
     * @return array<string, int>
     */
    private function countPerDay(Builder $query, CarbonInterface $from, CarbonInterface $to, ?int $roomId): array
    {
        return $query
            ->selectRaw('DATE(start_time) as day, COUNT(*) as total')
            ->whereBetween('start_time', [$from, $to])
            ->when($roomId, fn (Builder $q) => $q->where('room_id', $roomId))
            ->groupByRaw('DATE(start_time)')
            ->pluck('total', 'day')
            ->map(fn ($total) => (int) $total)
            ->all();
    }

    /**
     * @return Collection<int, array<string, mixed>> diurutkan dari waktu mulai
     */
    protected function events(CarbonInterface $from, ?CarbonInterface $to = null, ?int $roomId = null): Collection
    {
        $schedules = Schedule::query()
            ->with('room')
            ->where('status', '!=', 'cancelled')
            ->where('end_time', '>=', $from)
            ->when($to, fn ($q) => $q->where('start_time', '<=', $to))
            ->when($roomId, fn ($q) => $q->where('room_id', $roomId))
            ->get()
            ->map(fn (Schedule $schedule) => $this->event(
                self::TYPE_SCHEDULE,
                (string) $schedule->title,
                $schedule->room,
                $schedule->start_time,
                $schedule->end_time,
                (string) $schedule->status
            ));

        $bookings = Booking::query()
            ->with('room')
            ->whereIn('status', self::VISIBLE_BOOKING_STATUSES)
            ->where('end_time', '>=', $from)
            ->when($to, fn ($q) => $q->where('start_time', '<=', $to))
            ->when($roomId, fn ($q) => $q->where('room_id', $roomId))
            ->get()
            ->map(fn (Booking $booking) => $this->event(
                self::TYPE_BOOKING,
                (string) $booking->purpose,
                $booking->room,
                $booking->start_time,
                $booking->end_time,
                $booking->getStatus()
            ));

        return $schedules->concat($bookings)->sortBy(fn (array $e) => $e['start']->getTimestamp())->values();
    }

    private function event(string $type, string $title, ?Room $room, CarbonInterface $start, CarbonInterface $end, string $status): array
    {
        return [
            'type' => $type,
            'title' => $title,
            'room_id' => $room?->id,
            'room_name' => (string) $room?->name,
            'room_code' => (string) $room?->code,
            'start' => $start,
            'end' => $end,
            'status' => $status,
        ];
    }
}
