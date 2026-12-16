<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Data dashboard per role (terpisah dari Laporan Utilisasi):
 *  - peminjam  : ringkasan peminjaman miliknya + peminjaman berikutnya
 *  - pengelola : ruang aktif, status live, antrean persetujuan (juga dipakai admin & pimpinan)
 */
class DashboardService
{
    public function __construct(
        private readonly RoomStatusService $roomStatus,
        private readonly CalendarService $calendar
    ) {
    }

    /** @return array<string, mixed> */
    public function borrower(User $user, ?CarbonInterface $now = null): array
    {
        $now ??= now();

        $counts = Booking::query()
            ->where('user_id', $user->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $next = Booking::with('room')
            ->where('user_id', $user->id)
            ->whereIn('status', [Booking::STATUS_APPROVED, Booking::STATUS_CHECKED_IN])
            ->where('end_time', '>=', $now)
            ->orderBy('start_time')
            ->first();

        return [
            'stats' => [
                'total' => (int) $counts->sum(),
                'pending' => (int) ($counts[Booking::STATUS_PENDING] ?? 0),
                'active' => (int) (($counts[Booking::STATUS_APPROVED] ?? 0) + ($counts[Booking::STATUS_CHECKED_IN] ?? 0)),
                'completed' => (int) ($counts[Booking::STATUS_COMPLETED] ?? 0),
            ],
            'recentBookings' => Booking::with('room')
                ->where('user_id', $user->id)
                ->orderByDesc('start_time')
                ->limit(5)
                ->get(),
            'nextBooking' => $next,
            // Tombol "Pindai QR" aktif bila sedang checked_in (check-out) atau dalam jendela check-in.
            'nextBookingScannable' => $next !== null && (
                $next->getStatus() === Booking::STATUS_CHECKED_IN
                || ($now->gte($next->checkInOpensAt()) && $now->lte($next->checkInClosesAt()))
            ),
        ];
    }

    /** @return array<string, mixed> */
    public function manager(?CarbonInterface $date = null): array
    {
        $day = ($date ?? now())->copy()->startOfDay();
        $rooms = Room::orderBy('building')->orderBy('code')->get();
        $events = $this->calendar->calendarDays($day, $day->copy()->endOfDay(), null)
            ->first()['events'];
        $slots = [];
        $occupiedSlots = 0;
        $lastSlot = $day->copy()->setTime(21, 0);
        for ($start = $day->copy()->setTime(6, 0); $start->lte($lastSlot); $start->addMinutes(30)) {
            $end = $start->copy()->addMinutes(30);
            $activities = $events->filter(fn ($event) => $event['start']->lt($end) && $event['end']->gt($start))
                ->groupBy('room_id');
            $occupiedSlots += $activities->count();
            $slots[$start->format('H:i')] = $activities;
        }
        $capacity = $rooms->count() * count($slots);
        $buildings = $rooms->groupBy(fn (Room $room) => $room->building ?: 'Tanpa lokasi');
        $firstRoom = $events->first(fn ($event) =>
            $event['end']->gt($day->copy()->setTime(6, 0)) && $event['start']->lt($lastSlot->copy()->addMinutes(30))
        );
        $initialBuilding = $firstRoom ? $rooms->find($firstRoom['room_id'])?->building : null;
        $liveStatuses = $this->roomStatus->forRooms($rooms);
        $counts = $this->roomStatus->countByStatus($liveStatuses);
        $bookingCounts = Booking::query()->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')->pluck('total', 'status');

        return [
            'stats' => [
                'rooms_active' => $rooms->count() - $counts[Room::LIVE_MAINTENANCE],
                'available_now' => $counts[Room::LIVE_AVAILABLE],
                'occupied_now' => $counts[Room::LIVE_OCCUPIED],
                'approved' => $bookingCounts->only(Booking::APPROVED_STATUSES)->sum(),
                'pending' => (int) ($bookingCounts[Booking::STATUS_PENDING] ?? 0),
                'rejected' => (int) ($bookingCounts[Booking::STATUS_REJECTED] ?? 0),
            ],
            'bookingHistory' => Booking::with(['room', 'user'])->latest()->orderByDesc('id')
                ->paginate(5, ['*'], 'history')->withQueryString()->fragment('approval'),
            'day' => $day,
            'slots' => $slots,
            'buildings' => $buildings,
            'initialBuilding' => $initialBuilding ?: $buildings->keys()->first(),
            'occupancy' => $capacity ? 100 * $occupiedSlots / $capacity : 0,
            'rooms' => $rooms,
            'liveStatuses' => $liveStatuses,
        ];
    }
}
