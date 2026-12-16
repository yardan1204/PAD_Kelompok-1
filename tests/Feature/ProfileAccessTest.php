<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\MultiRoleTestCase;

class ProfileAccessTest extends MultiRoleTestCase
{
    use RefreshDatabase;

    public function test_assigned_role_switch_and_revocation_apply_to_protected_routes(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $borrower = User::factory()->create(['role' => User::ROLE_BORROWER]);
        $this->actingAs($borrower)->get(route('admin.rbac.index'))->assertForbidden();
        $this->post(route('profile.role'), ['role' => 'admin'])->assertSessionHasErrors('role');

        $this->actingAs($admin)->get(route('admin.rbac.index'))->assertOk()->assertSee($borrower->email);
        $this->put(route('admin.rbac.assign', $borrower), ['roles' => ['admin']])->assertSessionHasNoErrors();
        $this->actingAs($borrower->fresh())->get(route('dashboard.borrower'))->assertOk()->assertSee('Ganti peran');
        $this->post(route('profile.role'), ['role' => 'admin'])->assertRedirect(route('dashboard.admin'));
        $this->get(route('dashboard.admin'))->assertOk();
        $this->get(route('dashboard.borrower'))->assertForbidden();

        $this->actingAs($admin)->put(route('admin.rbac.assign', $borrower), [])->assertSessionHasNoErrors();
        $this->actingAs($borrower->fresh())->get(route('admin.rbac.index'))->assertForbidden();
        $this->get(route('dashboard.borrower'))->assertOk()->assertDontSee('Ganti peran');
    }

    public function test_module_settings_control_direct_access_and_calendar_times_reach_booking_form(): void
    {
        $this->seed();
        $admin = User::where('role', 'admin')->firstOrFail();
        $borrower = User::where('role', 'borrower')->firstOrFail();
        $room = Room::where('status', 'available')->firstOrFail();
        $day = today()->addMonth()->toDateString();
        $this->actingAs($borrower)->get(route('schedules.index', ['date' => $day, 'room_id' => $room->id]))
            ->assertOk()->assertSee('id="slot-confirm"', false)->assertSee('data-start="'.$day.'T08:30"', false);
        $this->get(route('bookings.create', ['room_id' => $room->id, 'start_time' => $day.'T08:30', 'end_time' => $day.'T09:30']))
            ->assertOk()->assertSee('value="'.$day.'T08:30"', false)->assertSee('value="'.$day.'T09:30"', false);
        $this->actingAs($admin)->put(route('admin.rbac.modules', 'borrower'), ['modules' => ['bookings']])->assertSessionHasNoErrors();
        $this->actingAs($borrower)->get(route('schedules.index'))->assertForbidden();
        $this->get(route('rooms.show', $room))->assertOk()->assertSee('Google Maps');
    }
    public function test_single_module_editor_preserves_other_permissions(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin);
        $url = route('admin.rbac.modules', 'borrower');
        $this->put($url, ['module' => 'scan'])->assertSessionHasNoErrors();
        $this->put($url, ['module' => 'schedules'])->assertSessionHasNoErrors();
        $this->put($url, ['module' => 'scan', 'enabled' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(['schedules'], \App\Services\ModuleAccess::disabled('borrower'));
        $this->get(route('admin.rbac.index', ['role' => 'borrower', 'module' => 'schedules', 'tab' => 'permissions']))
            ->assertOk()->assertSee('Simpan hak akses')->assertSee('name="module" value="schedules"', false);
    }

    public function test_room_map_resolves_the_supplied_building_pins(): void
    {
        $this->seed();
        $this->actingAs(User::where('role', 'borrower')->firstOrFail());
        $room = Room::where('code', 'like', 'TULT-%')->firstOrFail();
        $this->get(route('rooms.show', $room))->assertOk()->assertSee('-6.969282%2C107.628157')
            ->assertSee('https://share.google/Tj6woZ4yBDRkDnynD');
        $room->update(['building' => 'Gedung Cacuk B']);
        $this->get(route('rooms.show', $room))->assertOk()->assertSee('-6.9749778%2C107.6311952')
            ->assertSee('https://maps.app.goo.gl/NG39gFP4FhaAwz4D9');
    }
}
