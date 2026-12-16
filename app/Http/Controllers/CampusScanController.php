<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Services\CampusBookingService;
use App\Services\CampusCatalog;
use App\Services\CampusDoorService;
use App\Services\CampusSessionService;
use App\Support\CampusIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CampusScanController extends Controller
{
    public function resolve(Request $request): JsonResponse
    {
        $qr = $request->validate(['qr' => 'required|string|max:128'])['qr'];
        $room = Room::where('qr_token', $qr)->firstOrFail();

        return response()->json(['id' => CampusCatalog::roomId($room)]);
    }

    public function participantQr(Request $request): JsonResponse
    {
        $id = $request->validate(['id' => 'required|string|max:64'])['id'];
        $booking = CampusBookingService::findPublic($id);
        abort_unless($booking && (int) $booking->user_id === (int) $request->user()->id &&
            in_array($booking->status, ['approved', 'checked_in'], true), 403, 'QR hanya tersedia bagi peminjam dengan booking disetujui.');

        return response()->json(['qr' => $booking->room->qr_token]);
    }

    public function roomQr(Request $request): JsonResponse
    {
        abort_unless(in_array(CampusIdentity::role($request->user()), ['admin', 'superadmin'], true), 403);
        if ($request->isMethod('post')) {
            $id = $request->validate(['id' => 'required|string|max:128'])['id'];
            Room::where('campus_key', $id)->orWhere(fn ($query) => $query->whereNull('campus_key')->where('code', CampusBookingService::roomCode($id)))->firstOrFail()->regenerateQrToken();
        }

        return response()->json(Room::orderBy('code')->get()->reject(fn ($room) => ! empty(json_decode($room->campus_meta ?? '{}', true)['archived']))->values()->map(fn ($room) => [
            'id' => CampusCatalog::roomId($room), 'qr' => $room->qr_token,
        ]));
    }

    public function scan(Request $request, CampusDoorService $doors, CampusSessionService $sessions): JsonResponse
    {
        $input = $request->validate([
            'id' => 'required|string|max:64',
            'checkout' => 'sometimes|boolean',
            'mode' => 'nullable|in:attendance,unlock',
            'qr' => 'nullable|string|max:128',
        ]);
        $user = $request->user();
        $out = $request->boolean('checkout');
        $mode = $input['mode'] ?? null;
        abort_unless($out || $mode, 422, 'Pilih mode check-in.');

        $claim = DB::transaction(function () use ($input, $user, $out, $mode) {
            // Serialize visits by account, including attempts to attend two different bookings.
            User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            $booking = CampusBookingService::findPublic($input['id'], true);
            abort_unless($booking, 404, 'Peminjaman tidak ditemukan.');
            $owner = (int) $booking->user_id === (int) $user->id;
            abort_unless($owner || $mode === 'attendance', 403, 'Hanya peminjam yang dapat membuka kunci.');
            $data = json_decode($booking->getRawOriginal('campus_data') ?? '{}', true) ?: [];
            $now = now('Asia/Jakarta');
            $day = $now->toDateString();
            $ms = $now->getTimestampMs();
            $endDate = $data['endDate'] ?? $booking->end_time->timezone('Asia/Jakarta')->toDateString();
            if ($out) {
                if (! $owner) {
                    $changed = DB::table('campus_participant_visits')->where('booking_id', $booking->id)
                        ->where('user_id', $user->id)->whereNull('checked_out_at')->update(['checked_out_at' => $ms]);
                    abort_unless($changed, 409, 'Tidak ada sesi peserta aktif.');
                } else {
                    abort_unless($booking->status === 'checked_in', 409, 'Tidak ada sesi peminjaman aktif.');
                    $visits = $this->ownerVisits($booking, $data);
                    foreach ($visits as &$visit) {
                        if (empty($visit['checkedOutAt'])) {
                            $visit['checkedOutAt'] = $ms;
                        }
                    }
                    $data['checkIns'] = $visits;
                    $data['checkedOutAt'] = $ms;
                    $this->updateBooking($booking, $data, ['status' => $day >= $endDate ? 'completed' : 'approved', 'checked_out_at' => now()]);
                }

                return null;
            }
            $allowedStatuses = $owner ? ['approved'] : ['approved', 'checked_in'];
            abort_unless(in_array($booking->status, $allowedStatuses, true), 403, 'Pengajuan belum disetujui atau sudah selesai.');
            $room = Room::whereKey($booking->room_id)->lockForUpdate()->firstOrFail();
            abort_unless($room->status === 'available' && empty(json_decode($room->campus_meta ?? '{}', true)['archived']) && ! empty($input['qr']) &&
                hash_equals((string) $room->qr_token, $input['qr']), 403, 'Periksa QR ruangan dan ketersediaannya.');
            $first = $booking->start_time->timezone('Asia/Jakarta');
            $last = $booking->end_time->timezone('Asia/Jakarta');
            $time = $now->format('H:i');
            abort_unless($day >= ($data['date'] ?? $first->toDateString()) && $day <= $endDate &&
                $time >= ($data['start'] ?? $first->format('H:i')) && $time < ($data['end'] ?? $last->format('H:i')),
                403, 'Check-in hanya tersedia selama jadwal peminjaman.');
            $ownerBusy = Booking::where('user_id', $user->id)->where(fn ($q) => $q->where('status', 'checked_in')->orWhere('campus_scan_until', '>', $ms))->exists();
            $guestBusy = DB::table('campus_participant_visits')->where('user_id', $user->id)->whereNull('checked_out_at')->exists();
            abort_if($ownerBusy || $guestBusy, 409, 'Masih ada sesi atau permintaan unlock aktif.');
            if (! $owner) {
                $added = DB::table('campus_participant_visits')->insertOrIgnore([
                    'booking_id' => $booking->id, 'user_id' => $user->id, 'visit_date' => $day, 'checked_in_at' => $ms,
                ]);
                abort_unless($added, 409, 'Kehadiran sudah tercatat untuk tanggal ini.');

                return null;
            }
            abort_if(collect($this->ownerVisits($booking, $data))->contains('date', $day), 409, 'Check-in hari ini sudah tercatat.');
            $visit = ['date' => $day, 'checkedInAt' => $ms, 'mode' => $mode];
            if ($mode === 'attendance') {
                $this->checkInOwner($booking, $data, $visit + ['doorEvidence' => 'attendance']);

                return null;
            }
            $until = $ms + 30000;
            DB::table('bookings')->where('id', $booking->id)->update(['campus_scan_until' => $until]);

            return ['id' => $booking->id, 'code' => $room->code, 'until' => $until, 'version' => $booking->campus_version, 'visit' => $visit];
        }, 3);

        if ($claim) {
            // Commit the claim before sending the external command. A timeout leaves it in place until expiry.
            $ref = (string) Str::uuid();
            $doorId = $doors->unlock($claim['code'], $ref);
            DB::transaction(function () use ($claim, $ref, $doorId) {
                $booking = Booking::whereKey($claim['id'])->lockForUpdate()->firstOrFail();
                abort_unless((int) $booking->campus_scan_until === $claim['until'] && $booking->status === 'approved' &&
                    (int) $booking->campus_version === (int) $claim['version'], 409, 'Pengajuan berubah saat konfirmasi kunci.');
                $data = json_decode($booking->getRawOriginal('campus_data') ?? '{}', true) ?: [];
                $this->checkInOwner($booking, $data, $claim['visit'] + ['scanRef' => $ref, 'doorId' => $doorId]);
            }, 3);
        }

        return response()->json(['bookings' => $sessions->bookings($user)]);
    }

    private function ownerVisits(Booking $booking, array $data): array
    {
        if (isset($data['checkIns'])) {
            return $data['checkIns'];
        }
        if (! $booking->checked_in_at) {
            return [];
        }

        return [[
            'date' => $booking->checked_in_at->timezone('Asia/Jakarta')->toDateString(),
            'checkedInAt' => $booking->checked_in_at->getTimestampMs(),
            'checkedOutAt' => $booking->checked_out_at?->getTimestampMs(),
        ]];
    }

    private function checkInOwner(Booking $booking, array $data, array $visit): void
    {
        $data['checkIns'] = [...$this->ownerVisits($booking, $data), $visit];
        $data['checkedInAt'] = $visit['checkedInAt'];
        $data['checkedOutAt'] = null;
        $this->updateBooking($booking, $data, ['status' => 'checked_in', 'checked_in_at' => now(), 'checked_out_at' => null]);
    }

    private function updateBooking(Booking $booking, array $data, array $fields): void
    {
        DB::table('bookings')->where('id', $booking->id)->update($fields + [
            'campus_data' => json_encode($data,JSON_THROW_ON_ERROR), 'campus_version' => DB::raw('campus_version+1'),
            'campus_scan_until' => 0, 'updated_at' => now(),
        ]);
    }
}
