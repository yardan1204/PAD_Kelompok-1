<?php

namespace Database\Seeders;

use App\Models\AcademicUnit;
use App\Models\Building;
use App\Models\Room;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

class CampusSpaceSeeder extends Seeder
{
    public function run(): void
    {
        $script = <<<'JS'
import {rooms} from './frontend/src/campus.js';
import {addRoleAccounts} from './frontend/src/roleAccounts.js';
const users = addRoleAccounts({users:[]}).users.map(({id,name,email,nim,role})=>({id,name,email,nim,role}));
console.log(JSON.stringify({rooms,users}));
JS;
        $data = json_decode(Process::path(base_path())->run(['node', '--input-type=module', '-e', $script])->throw()->output(), true, flags: JSON_THROW_ON_ERROR);
        DB::transaction(function () use ($data) {
            $faculty = AcademicUnit::firstOrCreate(['code' => 'FRI'], ['name' => 'Fakultas Rekayasa Industri']);
            $buildings = ['tult' => 'Telkom University Landmark Tower (TULT)', 'ku2' => 'Grha Wiyata Cacuk Sudarijanto B (KU2)', 'manuf' => 'Gedung Mangudu (Gd. Manuf)'];
            foreach ($buildings as $id => $name) {
                $building = Building::firstOrCreate(['name' => $name]);
                $building->campus_key ??= $id;
                $building->save();
            }
            foreach ($data['rooms'] as $item) {
                if (Room::where('campus_key', $item['id'])->exists()) {
                    continue;
                }
                $room = Room::firstOrNew(['code' => $item['code']]);
                if ($room->campus_key) {
                    continue;
                }
                $room->forceFill([
                    'campus_key' => $item['id'], 'academic_unit_id' => $faculty->id,
                    'name' => $item['name'], 'building' => $buildings[$item['buildingId']],
                    'type' => $item['type'] === 'Laboratorium' ? 'laboratory' : 'classroom',
                    'floor' => $item['floor'] ?: null, 'capacity' => $item['capacity'] ?? 9999,
                    'status' => $room->status ?? 'available',
                    'campus_meta' => json_encode(['type' => $item['type'], 'unlimited' => $item['capacity'] === null]),
                ])->save();
                foreach ($item['facilityCounts'] as $name => $count) {
                    $room->facilities()->updateOrCreate(['name' => $name], ['quantity' => $count]);
                }
            }
            if (! app()->environment('local', 'testing')) {
                return;
            }
            // Hide old classroom fixtures locally without deleting related historical records.
            Room::whereNull('campus_key')->whereNull('campus_meta')->whereIn('code', [
                'LAB-KOM-01', 'LAB-MAN-01', 'KLS-201', 'KLS-202', 'KLS-203', 'TULT-0914', 'TULT-1005', 'TULT-1007', 'TULT-1019', 'TULT-1106', 'TULT-1112', 'TULT-1113', 'TULT-1114',
            ])->update(['campus_meta' => json_encode(['archived' => true])]);
            $data['users'][] = ['id' => 'demo', 'role' => 'superadmin', 'name' => 'Super Admin', 'email' => 'superadmin.demo@campus.test', 'nim' => ''];
            foreach ($data['users'] as $item) {
                if (User::where('campus_key', $item['id'])->exists()) {
                    continue;
                }
                $email = User::where('email', $item['email'])->exists() ? $item['role'].'.local@campus.test' : $item['email'];
                (new User)->forceFill([
                    'campus_key' => $item['id'], 'name' => $item['name'], 'email' => $email,
                    'role' => in_array($item['role'], ['dosen', 'mahasiswa']) ? User::ROLE_BORROWER : $item['role'],
                    'password' => $item['role'], 'is_active' => true,
                    'campus_meta' => json_encode(['nim' => $item['nim']]),
                ])->save();
            }
        });
    }
}
