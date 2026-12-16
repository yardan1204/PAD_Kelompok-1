<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\User;
use App\Support\CampusIdentity;
use Illuminate\Support\Facades\DB;

class CampusSessionService
{
    public function __construct(private CampusDoorService $doors) {}

    public function bookings(User $user): array
    {
        $manager = CampusBookingService::manager($user);
        $participants = DB::table('campus_participant_visits as v')->join('users as u', 'v.user_id', '=', 'u.id')
            ->when(! $manager, fn ($q) => $q->where('v.user_id', $user->id))
            ->select('v.*', 'u.campus_key')->get()->groupBy('booking_id');
        $rows = [];
        $audit = [];
        foreach (Booking::with(['room', 'user'])->latest('id')->get() as $booking) {
            $own = (int) $booking->user_id === $user->id;
            $visits = $participants->get($booking->id, collect());
            if (! $manager && ! $own && $visits->isEmpty() && ! in_array($booking->status, ['approved', 'pending', 'checked_in'])) {
                continue;
            }
            $start = $booking->start_time->timezone('Asia/Jakarta');
            $end = $booking->end_time->timezone('Asia/Jakarta');
            $row = [
                'id' => $booking->public_id ?: 'CS-L-'.$booking->id,
                'roomId' => $booking->room->campus_key ?: CampusBookingService::roomKey($booking->room->code),
                'date' => $start->toDateString(), 'endDate' => $end->toDateString(),
                'start' => $start->format('H:i'), 'end' => $end->format('H:i'), 'status' => $booking->status,
                'participantVisits' => $visits->map(fn ($v) => [
                    'accountId' => $v->campus_key ?: 'L-'.$v->user_id, 'date' => $v->visit_date,
                    'checkedInAt' => (int) $v->checked_in_at, 'checkedOutAt' => $v->checked_out_at ? (int) $v->checked_out_at : null,
                ])->values()->all(),
            ];
            if (! $own && ! $manager) {
                $rows[] = $row + ['title' => 'Ruangan dipesan', 'requesterId' => 'reserved'];

                continue;
            }
            $meta = json_decode($booking->campus_data ?? '{}', true) ?: [];
            $row += [
                'version' => (int) $booking->campus_version, 'participants' => $booking->participant_count,
                'title' => $booking->purpose, 'requester' => $booking->requester_name ?: $booking->user->name,
                'requesterId' => CampusIdentity::id($booking->user),
                'rejectionReason' => $booking->rejection_reason,
                'checkedInAt' => $booking->checked_in_at?->getTimestampMs(),
                'checkedOutAt' => $booking->checked_out_at?->getTimestampMs(),
            ] + $meta + ['submittedAt' => $booking->created_at?->getTimestampMs(), 'documents' => []];
            if (! isset($row['checkIns']) && $row['checkedInAt']) {
                $row['checkIns'] = [['date' => $booking->checked_in_at->timezone('Asia/Jakarta')->toDateString(),
                    'checkedInAt' => $row['checkedInAt'], 'checkedOutAt' => $row['checkedOutAt'], 'doorEvidence' => 'attendance']];
            }
            foreach ($row['checkIns'] ?? [] as $visit) {
                if (isset($visit['scanRef'])) {
                    $audit[$visit['scanRef']] = $visit;
                }
            }
            $rows[] = $row;
        }
        if ($audit) {
            $evidence = $this->doors->enrich($audit);
            foreach ($rows as &$row) {
                foreach ($row['checkIns'] ?? [] as $index => $visit) {
                    if (isset($visit['scanRef'])) {
                        $row['checkIns'][$index] = $evidence[$visit['scanRef']];
                    }
                }
            }
        }

        return $rows;
    }
}
