<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Room;
use App\Models\Schedule;
use App\Strategies\UtilizationCalculatorContext;
use App\Support\OperatingHours;
use App\Support\Utilization\UtilizationPeriod;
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

    // Isi sel grid jam (weekSlots / daySlots): satu slot = OperatingHours::slotMinutes() menit.
    public const SLOT_AVAILABLE = 'available';
    public const SLOT_SCHEDULE = 'schedule';
    public const SLOT_BOOKING = 'booking';
    public const SLOT_PENDING = 'pending';
    public const SLOT_CLOSED = 'closed';

    public const SLOT_LABELS = [
        self::SLOT_AVAILABLE => 'Tersedia',
        self::SLOT_SCHEDULE => 'Jadwal kuliah',
        self::SLOT_BOOKING => 'Peminjaman disetujui',
        self::SLOT_PENDING => 'Diajukan',
        self::SLOT_CLOSED => 'Libur',
    ];

    public const SLOT_PAST_LABEL = 'Sudah lewat';

    // Booking yang menempati slot (disetujui/berlangsung/selesai) — pending ditandai terpisah ("Diajukan").
    private const SLOT_BOOKING_STATUSES = [
        Booking::STATUS_APPROVED,
        Booking::STATUS_CHECKED_IN,
        Booking::STATUS_COMPLETED,
    ];

    public function __construct(
        private readonly UtilizationCalculatorContext $calculator
    ) {
    }

    /**
     * Grid jam satu minggu (Senin–Minggu yang memuat $date) untuk SATU ruang, slot 30 menit dari config/campus.php.
     * Satu query jadwal + satu query booking untuk seluruh minggu. Okupansi = utilisasi terjadwal ruang pada minggu
     * itu (Strategy yang sama dengan Laporan Utilisasi/XLSX), dihitung untuk minggu penuh.
     *
     * @return array{start: CarbonImmutable, end: CarbonImmutable, selected: CarbonImmutable, week_number: int,
     *               occupancy: float, times: list<string>,
     *               days: list<array{date: CarbonImmutable, key: string, closed: bool, is_today: bool, selected: bool}>,
     *               grid: array<string, list<array<string, mixed>>>}
     */
    public function weekSlots(Room $room, CarbonInterface $date, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $selected = CarbonImmutable::instance($date)->startOfDay();
        $start = $selected->startOfWeek();
        $end = $selected->endOfWeek();

        $days = [];
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $days[] = [
                'date' => $day,
                'key' => $day->toDateString(),
                'closed' => ! OperatingHours::isOperatingDay($day),
                'is_today' => $day->isSameDay($now),
                'selected' => $day->isSameDay($selected),
            ];
        }

        return [
            'start' => $start,
            'end' => $end,
            'selected' => $selected,
            'week_number' => $start->isoWeek(),
            'occupancy' => $this->calculator->calculate($room, new UtilizationPeriod($start, $end))->scheduledRate,
            'times' => OperatingHours::startSlots(),
            'days' => $days,
            'grid' => $this->slotGrid($room, $start, 7, $now),
        ];
    }

    /**
     * Slot satu tanggal untuk endpoint rooms.slots (form booking). Sama dengan satu kolom weekSlots.
     * $exceptBookingId: booking yang sedang diubah tidak menandai slotnya sendiri.
     *
     * @return list<array<string, mixed>>
     */
    public function daySlots(Room $room, CarbonInterface $date, ?CarbonInterface $now = null, ?int $exceptBookingId = null): array
    {
        $day = CarbonImmutable::instance($date)->startOfDay();

        return $this->slotGrid($room, $day, 1, $now ?? now(), $exceptBookingId)[$day->toDateString()];
    }

    /**
     * Sel per tanggal (Y-m-d => list sel urut jam). Satu sel: time, end, state (SLOT_*), title, key (kegiatan),
     * booking_status, past, rowspan (0 = tertutup sel di atasnya; kegiatan berurutan & kolom libur digabung).
     * Kegiatan yang tidak pas kelipatan slot menandai semua slot yang beririsan.
     *
     * @return array<string, list<array<string, mixed>>>
     */
    private function slotGrid(Room $room, CarbonImmutable $from, int $days, CarbonInterface $now, ?int $exceptBookingId = null): array
    {
        $to = $from->addDays($days);

        $schedules = Schedule::query()
            ->where('room_id', $room->id)
            ->where('status', '!=', 'cancelled')
            ->where('start_time', '<', $to)
            ->where('end_time', '>', $from)
            ->orderBy('start_time')
            ->get(['id', 'title', 'start_time', 'end_time']);

        $bookings = Booking::query()
            ->where('room_id', $room->id)
            ->whereIn('status', [...self::SLOT_BOOKING_STATUSES, Booking::STATUS_PENDING])
            ->where('start_time', '<', $to)
            ->where('end_time', '>', $from)
            ->when($exceptBookingId, fn (Builder $q) => $q->whereKeyNot($exceptBookingId))
            ->orderBy('start_time')
            ->get(['id', 'purpose', 'status', 'start_time', 'end_time']);

        [$approved, $pending] = $bookings->partition(fn (Booking $b) => $b->getStatus() !== Booking::STATUS_PENDING);
        $slot = OperatingHours::slotMinutes();
        $grid = [];

        for ($i = 0; $i < $days; $i++) {
            $day = $from->addDays($i);
            $closed = ! OperatingHours::isOperatingDay($day);
            $cells = [];

            foreach (OperatingHours::startSlots() as $time) {
                $slotStart = $day->setTimeFromTimeString($time);
                $slotEnd = $slotStart->addMinutes($slot);
                $overlaps = fn ($item) => $item->start_time->lt($slotEnd) && $item->end_time->gt($slotStart);

                $cell = [
                    'time' => $time,
                    'end' => $slotEnd->format('H:i'),
                    'state' => self::SLOT_AVAILABLE,
                    'title' => null,
                    'key' => null,
                    'booking_status' => null,
                    'past' => $slotEnd->lte($now),
                    'rowspan' => 1,
                ];

                if ($closed) {
                    $cell = ['state' => self::SLOT_CLOSED, 'key' => 'closed'] + $cell;
                } elseif ($schedule = $schedules->first($overlaps)) {
                    $cell = ['state' => self::SLOT_SCHEDULE, 'title' => (string) $schedule->title, 'key' => 's' . $schedule->id] + $cell;
                } elseif ($booking = $approved->first($overlaps)) {
                    $cell = ['state' => self::SLOT_BOOKING, 'title' => (string) $booking->purpose, 'key' => 'b' . $booking->id,
                        'booking_status' => $booking->getStatus()] + $cell;
                } elseif ($request = $pending->first($overlaps)) {
                    // Pengajuan orang lain: hanya "Diajukan", tanpa nama/keperluan.
                    $cell = ['state' => self::SLOT_PENDING, 'key' => 'p' . $request->id] + $cell;
                }

                $cells[] = $cell;
            }

            $grid[$day->toDateString()] = $this->mergeSlots($cells);
        }

        return $grid;
    }

    /** Gabungkan sel berurutan dengan kegiatan & status lewat yang sama (rowspan). */
    private function mergeSlots(array $cells): array
    {
        $head = null;

        foreach ($cells as $index => $cell) {
            $same = $head !== null && $cell['key'] !== null
                && $cells[$head]['key'] === $cell['key']
                && ($cell['state'] === self::SLOT_CLOSED || $cells[$head]['past'] === $cell['past']);

            if ($same) {
                $cells[$head]['rowspan']++;
                $cells[$index]['rowspan'] = 0;
            } else {
                $head = $index;
            }
        }

        return $cells;
    }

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
