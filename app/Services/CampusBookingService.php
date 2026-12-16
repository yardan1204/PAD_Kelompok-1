<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Support\CampusIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CampusBookingService
{
    private const ROOM_CODES = ['TULT-ELOG' => 'E-Log', 'MANUF-M1' => 'M1', 'MANUF-WAREHOUSE' => 'Warehouse', 'KU2-APKE' => 'APK&E'];

    public static function roomCode(string $id): string
    {
        return self::ROOM_CODES[$id] ?? $id;
    }

    public static function roomKey(string $code): string
    {
        foreach (self::ROOM_CODES as $key => $value) {
            if (strcasecmp($value, $code) === 0) {
                return $key;
            }
        }

        return $code;
    }

    public static function findPublic(string $id, bool $lock = false): ?Booking
    {
        $query = Booking::query();
        if ($lock) {
            $query->lockForUpdate();
        }
        if (preg_match('/^CS-L-(\d+)$/D', $id, $match)) {
            return $query->whereNull('public_id')->find($match[1]);
        }

        return $query->where('public_id', $id)->first();
    }

    public static function fail(string $message, int $status = 422): never
    {
        throw new HttpResponseException(response()->json(['error' => $message], $status));
    }

    public static function manager(User $user): bool
    {
        return in_array(CampusIdentity::role($user), ['admin', 'superadmin'], true);
    }

    public function mutate(User $user, array $input): void
    {
        $id = $input['id'] ?? null;
        if (! is_string($id) || ! preg_match('/^CS-[A-Z0-9-]{1,48}$/D', $id)) {
            self::fail('ID pengajuan tidak valid.');
        }
        DB::transaction(function () use ($user, $input, $id) {
            $booking = self::findPublic($id, true);
            if (($input['version'] ?? null) !== (int) ($booking?->campus_version ?? 0) || ($booking?->campus_scan_until ?? 0) > now()->getTimestampMs()) {
                self::fail('Data telah berubah. Muat ulang pengajuan.', 409);
            }
            $item = $input['item'] ?? null;
            $owner = $booking && (int) $booking->user_id === (int) $user->id;
            $manager = self::manager($user);
            $before = $booking?->status;
            if ($item === null) {
                if (! ($owner || $manager) || ! in_array($before, Booking::DELETABLE_STATUSES, true)) {
                    self::fail('Pengajuan tidak dapat dihapus.', 403);
                }
                $booking->delete();

                return;
            }
            $target = $item['status'] ?? null;
            $data = json_decode($booking?->campus_data ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            $now = now()->getTimestampMs();
            if ($target === 'pending' && (! $booking || ($owner && in_array($before, ['pending', 'revision'], true)))) {
                if (! $booking && str_starts_with($id, 'CS-L-')) {
                    self::fail('ID khusus pengajuan lama.');
                }
                $draft = $this->draft($item, $user, $booking);
                $room = Room::where('campus_key', $draft['roomId'])->orWhere(fn ($query) => $query->whereNull('campus_key')->where('code', self::roomCode($draft['roomId']))
                )->lockForUpdate()->first();
                $this->assertAvailable($room, $draft, $booking);
                $booking ??= new Booking;
                $data = $draft + ['submittedAt' => $data['submittedAt'] ?? $booking->created_at?->getTimestampMs() ?? $now];
                if ($before) {
                    $data['editedAt'] = $now;
                }
                $booking->forceFill([
                    'public_id' => $before ? $booking->public_id : $id, 'user_id' => $user->id, 'room_id' => $room->id,
                    'participant_count' => $draft['participants'], 'purpose' => $draft['title'], 'requester_name' => $user->name,
                    'requester_role' => CampusIdentity::role($user), 'rejection_reason' => null,
                    'start_time' => $this->dbTime($draft['date'], $draft['start']),
                    'end_time' => $this->dbTime($draft['endDate'], $draft['end']),
                ]);
            } elseif ($manager && (($before === 'pending' && in_array($target, ['approved', 'revision', 'rejected'], true)) || ($before === 'approved' && $target === 'rejected'))) {
                if ($target === 'approved') {
                    $room = Room::whereKey($booking->room_id)->lockForUpdate()->first();
                    $draft = ['date' => $booking->start_time->copy()->tz('Asia/Jakarta')->toDateString(),
                        'endDate' => $booking->end_time->copy()->tz('Asia/Jakarta')->toDateString(),
                        'start' => $booking->start_time->copy()->tz('Asia/Jakarta')->format('H:i'),
                        'end' => $booking->end_time->copy()->tz('Asia/Jakarta')->format('H:i'), 'participants' => $booking->participant_count];
                    $this->assertAvailable($room, $draft, $booking);
                    $booking->qr_token ??= Str::random(48);
                } else {
                    $field = $target === 'revision' ? 'revisionNote' : 'rejectionReason';
                    $note = $item[$field] ?? null;
                    if (! is_string($note) || trim($note) === '') {
                        self::fail('Isi catatan keputusan.');
                    }
                    $data[$field] = mb_substr(trim($note), 0, 1000);
                    if ($target === 'rejected') {
                        $booking->rejection_reason = $data[$field];
                    }
                    if ($before === 'approved') {
                        $data['approvedAt'] = $data['decidedAt'] ?? $booking->updated_at?->getTimestampMs();
                    }
                }
                $data['decidedAt'] = $now;
            } elseif (! ($owner && $target === 'cancelled' && in_array($before, ['pending', 'revision', 'approved'], true))) {
                self::fail('Perubahan status tidak diizinkan.', 403);
            }

            $data['lastActor'] = CampusIdentity::id($user);
            $booking->status = $target;
            $booking->campus_data = json_encode($data, JSON_THROW_ON_ERROR);
            $booking->campus_version = ($booking->campus_version ?? 0) + 1;
            $booking->save();
            if ($target === 'pending') {
                $keys = array_column($data['documents'], 'key');
                DB::table('campus_documents')->where('booking_id', $booking->id)->whereNotIn('id', $keys)->update(['booking_id' => null]);
                DB::table('campus_documents')->whereIn('id', $keys)->update(['booking_id' => $booking->id]);
            }
        }, 3);
    }

    private function draft(array $item, User $user, ?Booking $booking): array
    {
        $manager = self::manager($user);
        $rules = [
            'title' => 'required|string|max:255', 'participants' => 'required|integer|min:1', 'roomId' => 'required|string|max:100',
            'date' => 'required|date_format:Y-m-d', 'endDate' => 'nullable|date_format:Y-m-d|after_or_equal:date',
            'start' => 'required|date_format:H:i', 'end' => 'required|date_format:H:i|after:start',
            'documents' => ($manager ? 'present|array|max:5' : 'required|array|size:1'),
            'documents.*.key' => 'required|uuid|distinct', 'contactId' => ($manager ? 'nullable' : 'required').'|regex:/^[0-9]{1,30}$/',
            'contactPhone' => ($manager ? 'nullable' : 'required').'|regex:/^\+?[0-9]{8,15}$/',
            'contactName' => ($manager ? 'nullable' : 'required').'|string|max:120',
            'practicum' => ($manager ? 'sometimes' : 'required').'|boolean',
            'practicumProgram' => 'required_if:practicum,true|nullable|in:S1 Teknik Industri',
            'practicumLab' => 'required_if:practicum,true|nullable|in:ENSYSE,APK&E,PROSMAN,PDEV,SIMBI,SIPO,SISPROMASI,TEKMI,PFT,GTX',
            'contactChoice' => 'nullable|in:account,other', 'slaHours' => 'nullable|numeric|min:0',
        ];
        $validator = Validator::make($item, $rules);
        if ($validator->fails()) {
            self::fail($validator->errors()->first());
        }
        $draft = Arr::only($item, array_keys($rules));
        $draft['endDate'] ??= $draft['date'];
        $documents = DB::table('campus_documents')->where('user_id', $user->id)
            ->whereIn('id', array_column($draft['documents'], 'key'))->lockForUpdate()->get();
        if ($documents->count() !== count($draft['documents']) || $documents->contains(fn ($d) => $d->booking_id !== null && (int) $d->booking_id !== $booking?->id)) {
            self::fail('Dokumen pengajuan tidak tersedia.');
        }
        if (($manager && $documents->sum('bytes') > 1048576) || (! $manager && $documents->contains(fn ($d) => $d->mime !== 'application/pdf'))) {
            self::fail('Dokumen melebihi batas atau format tidak sesuai.');
        }
        $draft['documents'] = $documents->map(fn ($d) => ['key' => $d->id, 'name' => $d->name])->all();

        return $draft;
    }

    private function dbTime(string $day, string $hour): CarbonImmutable
    {
        return CarbonImmutable::parse("$day $hour", 'Asia/Jakarta')->timezone(config('app.timezone'));
    }

    private function assertAvailable(?Room $room, array $draft, ?Booking $except): void
    {
        $meta = json_decode($room?->campus_meta ?? '{}', true);
        if (! $room || ! empty($meta['archived']) || $room->status !== 'available' || $draft['participants'] > $room->capacity) {
            self::fail('Ruangan tidak tersedia atau kapasitas terlampaui.', 409);
        }
        $start = CarbonImmutable::parse($draft['date'].' '.$draft['start'], 'Asia/Jakarta');
        $end = CarbonImmutable::parse($draft['endDate'].' '.$draft['end'], 'Asia/Jakarta');
        if ($start->lte(now()) || $end->lte($start) || $start->startOfDay()->diffInDays($end->startOfDay()) > 366) {
            self::fail('Jadwal peminjaman tidak valid.', 409);
        }
        $range = [$start->timezone(config('app.timezone')), $end->timezone(config('app.timezone'))];
        $schedules = Schedule::where('room_id', $room->id)->where('status', '!=', 'cancelled')->where('start_time', '<', $range[1])->where('end_time', '>', $range[0])->get();
        $others = Booking::where('room_id', $room->id)->whereIn('status', ['pending', 'approved', 'checked_in'])
            ->when($except, fn ($q) => $q->whereKeyNot($except->id))->where('start_time', '<', $range[1])->where('end_time', '>', $range[0])->get();
        $calendar = new CampusCalendar;
        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            if ($day->isSunday()) {
                self::fail('Peminjaman tidak tersedia pada hari Minggu.', 409);
            }
            $calendar->assertFree(CampusCatalog::roomId($room), $date, $draft['start'], $draft['end']);
            $until = $this->dbTime($date, $draft['end']);
            foreach ($schedules as $event) {
                if ($event->start_time->lt($until) && $event->end_time->gt($day)) {
                    self::fail("Jadwal kuliah berbenturan pada $date.", 409);
                }
            }
            foreach ($others as $event) {
                if (! $event->start_time->lt($until) || ! $event->end_time->gt($day)) {
                    continue;
                }
                $meta = json_decode($event->campus_data ?? '{}', true);
                if (! isset($meta['start'],$meta['end']) || ($meta['start'] < $draft['end'] && $meta['end'] > $draft['start'])) {
                    self::fail("Jadwal berbenturan dengan peminjaman pada $date.", 409);
                }
            }
        }
    }
}
