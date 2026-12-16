<?php

namespace App\Http\Controllers;

use App\Models\AcademicUnit;
use App\Models\Building;
use App\Models\ProgramStudy;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Services\CampusBookingService;
use App\Services\CampusCalendar;
use App\Services\CampusCatalog;
use App\Services\ScheduleService;
use App\Support\CampusIdentity;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CampusCatalogController extends Controller
{
    private const MODELS = [
        'rooms' => Room::class, 'buildings' => Building::class, 'faculties' => AcademicUnit::class,
        'programs' => ProgramStudy::class, 'users' => User::class, 'schedules' => Schedule::class,
    ];

    public function save(Request $request, CampusCatalog $catalog)
    {
        $changes = $request->validate(['changes' => 'required|array|min:1|max:50', 'changes.*.kind' => 'required|string',
            'changes.*.before' => 'nullable|array', 'changes.*.after' => 'nullable|array'])['changes'];
        $actor = $request->user();
        try {
            DB::transaction(function () use ($changes, $actor) {
                foreach ($changes as $change) {
                    $this->apply($actor, $change['kind'], $change['before'] ?? null, $change['after'] ?? null);
                }
            }, 3);
        } catch (QueryException $e) {
            if (! str_starts_with((string) $e->getCode(), '23')) {
                throw $e;
            }

            return response()->json(['error' => 'Data sudah ada atau masih digunakan.'], 409);
        }

        return response()->json(['catalog' => $catalog->read($actor->fresh())]);
    }

    private function lookup(string $kind, string $id)
    {
        $model = self::MODELS[$kind];
        $query = $model::query()->lockForUpdate();
        if (preg_match('/^L-(\d+)$/D', $id, $match)) {
            return $query->whereNull('campus_key')->findOrFail($match[1]);
        }
        if ($kind === 'rooms') {
            $query->where('campus_key', $id)->orWhere(fn ($q) => $q->whereNull('campus_key')
                ->where('code', CampusBookingService::roomCode($id)));
        } else {
            $query->where('campus_key', $id);
        }

        return $query->firstOrFail();
    }

    private function apply(User $actor, string $kind, ?array $before, ?array $after): void
    {
        $id = $before['id'] ?? $after['id'] ?? null;
        abort_unless(is_string($id) && strlen($id) <= 130 && (! $after || $after['id'] === $id), 422);
        if ($kind === 'tickets') {
            abort_if($before || ! $after, 403);
            $ticket = Validator::make($after, ['id' => 'required|uuid', 'roomId' => 'required|string',
                'issue' => 'required|string|max:4000', 'facility' => 'required|string|max:100'])->validate();
            $room = $this->lookup('rooms', $ticket['roomId']);
            $ticket += ['reporterId' => CampusIdentity::id($actor), 'time' => now()->getTimestampMs(),
                'buildingName' => $room->building, 'roomName' => $room->name, 'closed' => null];
            DB::table('campus_tickets')->insert(['id' => $id, 'user_id' => $actor->id, 'details' => json_encode($ticket, JSON_THROW_ON_ERROR)]);

            return;
        }
        $self = $kind === 'users' && $id === CampusIdentity::id($actor);
        $super = CampusIdentity::role($actor) === 'superadmin';
        abort_unless(isset(self::MODELS[$kind]) && ($super || ($self && $before && $after)), 403);
        $model = self::MODELS[$kind];
        if (! $before) {
            abort_unless(Str::isUuid($id) || ($kind === 'schedules' && (new CampusCalendar)->editable($id)), 422);
        }
        $row = $before ? $this->lookup($kind, $id) : new $model;
        if (! $after) {
            abort_if($kind === 'buildings' && $row->rooms()->exists(), 409);
            abort_if(! $before || $self || ($kind === 'rooms' && ($row->bookings()->exists() || $row->schedules()->exists())), 409);
            $row->delete();

            return;
        }
        if (! $before) {
            $row->campus_key = $id;
        }
        if ($kind === 'schedules') {
            $fields = Validator::make($after, ['title' => 'required|string|max:150', 'roomId' => 'required|string',
                'date' => 'required|date_format:Y-m-d', 'start' => 'required|date_format:H:i', 'end' => 'required|date_format:H:i|after:start'])->validate();
            $room = $this->lookup('rooms', $fields['roomId']);
            $start = CarbonImmutable::parse($fields['date'].' '.$fields['start'], 'Asia/Jakarta')->timezone(config('app.timezone'));
            $end = CarbonImmutable::parse($fields['date'].' '.$fields['end'], 'Asia/Jakarta')->timezone(config('app.timezone'));
            $row->status = in_array($after['state'] ?? '', ['cancelled', 'deleted']) ? 'cancelled' : 'scheduled';
            if ($row->status === 'scheduled') {
                (new CampusCalendar)->assertFree($fields['roomId'], $fields['date'], $fields['start'], $fields['end'], $id);
                app(ScheduleService::class)->assertNoConflict($room->id, $start, $end, $row->id);
            }
            $row->fill(['room_id' => $room->id, 'title' => $fields['title'], 'start_time' => $start, 'end_time' => $end]);
            $row->save();

            return;
        }
        Validator::make($after, ['name' => 'required|string|max:150'])->validate();
        $row->name = $after['name'];
        if ($kind === 'buildings' && $row->exists && $row->isDirty('name')) {
            Room::where('building', $row->getOriginal('name'))->update(['building' => $row->name]);
        }
        if (in_array($kind, ['rooms', 'faculties', 'programs'])) {
            $row->code = Validator::make($after, ['code' => 'required|string|max:30'])->validate()['code'];
        }
        if ($kind === 'users') {
            $this->writeUser($row, $after, $super, $self);
        } elseif ($kind === 'programs') {
            $row->academic_unit_id = $this->lookup('faculties', $after['facultyId'])->id;
        } elseif ($kind === 'rooms') {
            $fields = Validator::make($after, [
                'type' => 'required|in:Laboratorium,Ruang kelas,Studio,Workshop', 'status' => 'required|in:maintenance,available',
                'capacity' => 'required|integer|min:1', 'description' => 'nullable|string', 'floor' => 'nullable|max:30',
                'photo' => 'nullable|string|max:3000000', 'buildingId' => 'required|string', 'facultyId' => 'required|string',
                'facilities' => 'array', 'facilities.*' => 'string|max:100',
            ])->validate();
            $row->campus_key = $id;
            $row->fill(Arr::only($fields, ['capacity', 'description', 'floor', 'status']));
            $row->building = $this->lookup('buildings', $fields['buildingId'])->name;
            $row->academic_unit_id = $this->lookup('faculties', $fields['facultyId'])->id;
            $row->type = $fields['type'] === 'Laboratorium' ? 'laboratory' : 'classroom';
            $row->campus_meta = json_encode(Arr::only($fields, ['type', 'photo']), JSON_THROW_ON_ERROR);
            $row->save();
            $selected = $fields['facilities'] ?? [];
            $row->facilities()->whereIn('name', ['Komputer', 'Proyektor', 'AC'])->whereNotIn('name', $selected)->delete();
            foreach ($selected as $name) {
                $row->facilities()->firstOrCreate(['name' => $name], ['quantity' => 1, 'status' => 'available']);
            }

            return;
        }
        $row->save();
    }

    private function writeUser(User $row, array $after, bool $super, bool $self): void
    {
        if ($super) {
            $fields = Validator::make($after, [
                'email' => 'required|email|max:255', 'role' => 'required|in:superadmin,admin,dosen,mahasiswa',
                'active' => 'required|boolean', 'password' => ($row->exists ? 'sometimes' : 'required').'|string|min:8|max:128',
            ])->validate();
            $row->email = $fields['email'];
            if (! $self) {
                $row->role = $fields['role'];
                $row->is_active = $fields['active'];
            }
            if (isset($fields['password'])) {
                $row->password = $fields['password'];
            }
        }
        $meta = json_decode($row->campus_meta ?? '{}', true) ?: [];
        $allowed = ['phone', 'nim', 'facultyId'];
        if ($self && CampusIdentity::role($row) === 'mahasiswa') {
            $allowed = [...$allowed, 'bankName', 'bankAccountNumber', 'bankAccountHolder'];
        }
        $changes = Validator::make($after, array_fill_keys($allowed, 'nullable|string|max:150'))->validate();
        $row->campus_meta = json_encode(array_replace($meta, $changes), JSON_THROW_ON_ERROR);
    }
}
