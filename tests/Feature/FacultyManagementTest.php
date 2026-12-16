<?php

namespace Tests\Feature;

use App\Models\AcademicUnit;
use App\Models\Room;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\MultiRoleTestCase;

class FacultyManagementTest extends MultiRoleTestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_faculties_and_see_existing_faculties(): void
    {
        $existing = AcademicUnit::create(['code' => 'FRI', 'name' => 'Fakultas Rekayasa Industri']);
        Room::create([
            'academic_unit_id' => $existing->id, 'code' => 'C301', 'type' => 'laboratory',
            'name' => 'Lab C301', 'building' => 'Gedung C', 'capacity' => 30, 'status' => 'available',
        ]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        $index = route('admin.faculties.index');
        $this->get($index)->assertOk()->assertSee('Manajemen Fakultas')->assertSee($existing->name);
        $this->post(route('admin.faculties.store'), ['code' => 'FRI', 'name' => 'Duplikat'])
            ->assertSessionHasErrors('code');
        $this->from($index)->delete(route('admin.faculties.destroy', $existing))->assertSessionHas('error');
        $this->assertModelExists($existing);

        $this->post(route('admin.faculties.store'), ['code' => 'FIF', 'name' => 'Fakultas Informatika'])
            ->assertRedirect();
        $new = AcademicUnit::where('code', 'FIF')->firstOrFail();
        $edit = route('admin.faculties.edit', $new);
        $this->get($edit)->assertOk()->assertSee('Belum ada program studi');
        $this->put(route('admin.faculties.update', $new), ['code' => 'FIF', 'name' => 'Fakultas Ilmu Komputer'])
            ->assertRedirect($edit)->assertSessionHasNoErrors();
        $this->get(route('rooms.create'))->assertOk()->assertSee('Fakultas Ilmu Komputer');
        $this->delete(route('admin.faculties.destroy', $new))->assertRedirect($index);
        $this->assertModelMissing($new);
    }

    public function test_admin_can_add_and_remove_program_studies_only_within_their_faculty(): void
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]));
        $faculty = AcademicUnit::create(['code' => 'FRI', 'name' => 'Fakultas Rekayasa Industri']);
        $other = AcademicUnit::create(['code' => 'FIF', 'name' => 'Fakultas Informatika']);
        $edit = route('admin.faculties.edit', $faculty);
        $store = route('admin.faculties.program-studies.store', $faculty);
        $program = ['program_code' => 'TI', 'program_name' => 'Teknik Industri'];

        $this->post($store, $program)->assertRedirect($edit)->assertSessionHasNoErrors();
        $this->post($store, $program)->assertSessionHasErrors('program_code');
        $study = $faculty->programStudies()->firstOrFail();
        $this->get($edit)->assertOk()->assertSee('Teknik Industri');
        $this->get(route('admin.faculties.edit', $other))->assertOk()->assertDontSee('Teknik Industri');
        $this->from($edit)->delete(route('admin.faculties.destroy', $faculty))->assertSessionHas('error');
        $this->delete(route('admin.faculties.program-studies.destroy', [$other, $study]))->assertNotFound();
        $this->assertModelExists($study);
        $this->delete(route('admin.faculties.program-studies.destroy', [$faculty, $study]))->assertRedirect($edit);
        $this->assertModelMissing($study);
    }

    public function test_faculty_management_respects_roles_and_module_settings(): void
    {
        $index = route('admin.faculties.index');
        $this->get($index)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => User::ROLE_LAB_HEAD]))->get($index)->assertForbidden();

        DB::table('role_module_settings')->insert([
            'role' => User::ROLE_ADMIN, 'disabled_modules' => json_encode(['admin.faculties']),
        ]);
        $this->actingAs(User::factory()->create(['role' => User::ROLE_ADMIN]))->get($index)->assertForbidden();
        $this->get(route('rooms.manage'))->assertOk()->assertDontSee($index, false);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPERADMIN]))->get($index)->assertOk();
    }
}
