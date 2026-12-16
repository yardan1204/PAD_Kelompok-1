<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuperadminDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_primary_admin_accounts_can_enter_or_keep_a_session(): void
    {
        $borrower = User::factory()->create(['role' => User::ROLE_BORROWER]);
        $borrower->forceFill(['extra_roles' => ['admin', 'superadmin']])->save();

        $this->get(route('login'))->assertOk()->assertDontSee('data-theme-toggle', false);
        $this->post(route('login.store'), ['email' => $borrower->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->actingAs($borrower)->get(route('rooms.index'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->get(route('register'))->assertForbidden();
        $this->post(route('register.store'), [])->assertForbidden();

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('admin.rbac.index'))->assertOk()->assertSee('Superadmin');
        $this->post(route('profile.role'), ['role' => 'borrower'])->assertSessionHasErrors('role');
        $this->post(route('profile.role'), ['role' => 'superadmin'])->assertRedirect(route('dashboard.admin'));
        $this->put(route('admin.rbac.modules', 'superadmin'), ['modules' => []])->assertForbidden();
    }

    public function test_superadmin_can_open_operational_and_administration_pages(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]));
        foreach (['buildings.index', 'rooms.index', 'rooms.manage', 'rooms.create', 'rooms.qr.index', 'bookings.mine',
            'bookings.index', 'bookings.create', 'scan.index', 'schedules.index', 'dashboard.borrower',
            'dashboard.utilization', 'admin.rbac.index', 'admin.users.create'] as $route) {
            $this->get(route($route))->assertOk();
        }
    }

    public function test_admin_has_two_dashboard_pages_with_the_same_statistics(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        $dashboard = $this->get(route('dashboard'))->assertOk()->assertViewIs('dashboard.manager')
            ->assertSee('>Dashboard</h1>', false)->assertSee(route('dashboard.admin'), false);
        $admin = $this->get(route('dashboard.admin'))->assertOk()->assertViewIs('dashboard.admin')
            ->assertSee('>Dashboard Admin</h1>', false)->assertSee(route('dashboard'), false);
        $this->assertSame($dashboard->viewData('stats'), $admin->viewData('stats'));
    }

    public function test_daily_occupancy_counts_overlapping_slots_once_and_respects_boundaries(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $room = Room::create(['academic_unit_id' => $unit->id, 'code' => 'TULT-01', 'name' => 'R1',
            'type' => 'laboratory', 'building' => 'TULT', 'capacity' => 24, 'status' => 'available']);
        foreach ([['Kelas A', '07:15', '08:00', 'scheduled'], ['Praktikum', '07:30', '08:00', 'scheduled'],
            ['Batal', '08:00', '09:00', 'cancelled']] as [$title, $start, $end, $status]) {
            Schedule::create(['room_id' => $room->id, 'title' => $title, 'status' => $status,
                'start_time' => "2026-12-09 {$start}", 'end_time' => "2026-12-09 {$end}"]);
        }
        $response = $this->actingAs($admin)->get(route('dashboard.admin', ['date' => '2026-12-09']))
            ->assertOk()->assertSeeInOrder(['Pengajuan Disetujui', 'Pengajuan Diproses', 'Pengajuan Ditolak',
                'Perlu Tindakan', 'Riwayat Pengajuan', 'Okupansi Ruangan'])
            ->assertSee('Kelas A')->assertSee('Praktikum');
        $slots = $response->viewData('slots');
        $this->assertCount(31, $slots);
        $this->assertCount(2, $slots['07:30']->get($room->id));
        $this->assertFalse($slots['08:00']->has($room->id));
        $this->assertEqualsWithDelta(200 / 31, $response->viewData('occupancy'), 0.0001);
    }
}
