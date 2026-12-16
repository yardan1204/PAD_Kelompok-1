<?php

namespace App\Services;

use App\Models\AcademicUnit;
use App\Models\Building;
use App\Models\ProgramStudy;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Support\CampusIdentity;
use Illuminate\Support\Facades\DB;

class CampusCatalog
{
    public static function roomId(Room $room): string
    {
        return $room->campus_key ?: CampusBookingService::roomKey($room->code);
    }

    public function read(User $actor): array
    {
        $manager = CampusBookingService::manager($actor);
        $buildings = Building::all()->keyBy('name');
        $units = AcademicUnit::all()->keyBy('id');
        $rooms = Room::with('facilities')->get()->keyBy('id');
        $basic = fn ($record) => ['id' => CampusIdentity::key($record), 'name' => $record->name];
        $catalog = [
            'buildings' => $buildings->map($basic)->values(),
            'faculties' => $units->map(fn ($unit) => $basic($unit) + ['code' => $unit->code])->values(),
            'programs' => ProgramStudy::all()->map(fn ($p) => $basic($p) + ['code' => $p->code, 'facultyId' => CampusIdentity::key($units[$p->academic_unit_id])]),
            'rooms' => [], 'archivedRooms' => [],
            'users' => User::when(! $manager, fn ($q) => $q->whereKey($actor->id))->get()->map(function ($user) use ($actor) {
                $profile = CampusIdentity::profile($user);
                if ($actor->id !== $user->id) {
                    unset($profile['bankName'],$profile['bankAccountHolder'],$profile['bankAccountNumber'],$profile['bankVerificationNote']);
                }

                return $profile;
            }),
            'tickets' => DB::table('campus_tickets')->when(! $manager, fn ($q) => $q->where('user_id', $actor->id))
                ->pluck('details')->map(fn ($json) => json_decode($json, true)),
        ];
        foreach ($rooms as $room) {
            $meta = json_decode($room->campus_meta ?? '{}', true) ?: [];
            $facilities = $room->facilities->pluck('quantity', 'name')->all();
            $record = [
                'id' => self::roomId($room), 'name' => $room->name, 'code' => $room->code,
                'buildingId' => CampusIdentity::key($buildings[$room->building]),
                'facultyId' => CampusIdentity::key($units[$room->academic_unit_id]),
                'floor' => $room->floor ?? '', 'status' => $room->status,
                'capacity' => $meta['unlimited'] ?? false ? null : $room->capacity,
                'type' => $meta['type'] ?? ($room->type === 'laboratory' ? 'Laboratorium' : 'Ruang kelas'),
                'facilities' => array_keys($facilities), 'facilityCounts' => $facilities,
                'photo' => $meta['photo'] ?? '', 'description' => $room->description ?? '',
            ];
            $catalog[! empty($meta['archived']) ? 'archivedRooms' : 'rooms'][] = $record;
        }
        $catalog['schedules'] = Schedule::all()->map(fn ($s) => [
            'id' => CampusIdentity::key($s), 'title' => $s->title, 'state' => $s->status,
            'roomId' => self::roomId($rooms[$s->room_id]),
            'date' => $s->start_time->timezone('Asia/Jakarta')->toDateString(),
            'start' => $s->start_time->timezone('Asia/Jakarta')->format('H:i'),
            'end' => $s->end_time->timezone('Asia/Jakarta')->format('H:i'),
        ]);

        return $catalog;
    }
}
