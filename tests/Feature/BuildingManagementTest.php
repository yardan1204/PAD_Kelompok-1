<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Building;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\MultiRoleTestCase;

class BuildingManagementTest extends MultiRoleTestCase
{
    use RefreshDatabase;

    public function test_manager_can_manage_buildings_and_rename_locations_without_losing_rooms(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_LAB_HEAD]));
        $index = route('buildings.index');

        $this->get($index)->assertOk()->assertSee('Manajemen Gedung')->assertSee('Belum ada gedung');
        $this->post(route('buildings.store'), ['name' => 'Gedung C'])->assertRedirect($index);
        $building = Building::firstOrFail();
        $this->post(route('buildings.store'), ['name' => 'Gedung C'])->assertSessionHasErrors('name');

        $roomData = [
            'academic_unit_id' => AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI'])->id,
            'code' => 'C301', 'type' => 'laboratory', 'name' => 'Lab C301', 'building' => 'Gedung C',
            'floor' => '3', 'capacity' => 30, 'status' => 'available',
        ];

        $this->get(route('rooms.create'))->assertOk()->assertSee('value="Gedung C"', false);
        $this->post(route('rooms.store'), [...$roomData, 'building' => 'Gedung tidak dikenal'])
            ->assertSessionHasErrors('building');
        $this->post(route('rooms.store'), $roomData)->assertRedirect(route('rooms.manage'));
        $room = Room::firstOrFail();

        $this->get(route('buildings.edit', $building))->assertOk()->assertSee('Gedung C');
        $this->put(route('buildings.update', $building), ['name' => 'Gedung A'])
            ->assertRedirect($index)->assertSessionHasNoErrors();
        $this->assertSame('Gedung A', $room->fresh()->building);
        $this->get(route('rooms.manage'))->assertOk()->assertSee('Gedung A')->assertSee('Lantai 3');
        $this->get(route('rooms.edit', $room))->assertOk()->assertSee('value="Gedung A" selected', false);
        $this->from($index)->delete(route('buildings.destroy', $building))->assertSessionHas('error');
        $this->assertModelExists($building);

        $empty = Building::create(['name' => 'Gedung Kosong']);
        $this->delete(route('buildings.destroy', $empty))->assertRedirect($index);
        $this->assertModelMissing($empty);
    }

    public function test_building_pages_follow_role_and_module_access(): void
    {
        $index = route('buildings.index');
        $store = route('buildings.store');
        $this->get($index)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => User::ROLE_BORROWER]));
        $this->get($index)->assertForbidden();
        $this->post($store, ['name' => 'Gedung B'])->assertForbidden();

        DB::table('role_module_settings')->insert([
            'role' => User::ROLE_LAB_HEAD, 'disabled_modules' => json_encode(['buildings']),
        ]);
        $this->actingAs(User::factory()->create(['role' => User::ROLE_LAB_HEAD]));
        $this->get($index)->assertForbidden();
        $this->get(route('rooms.manage'))->assertOk()->assertDontSee($index, false);
    }
}
