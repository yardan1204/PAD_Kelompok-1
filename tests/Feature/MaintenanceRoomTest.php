<?php

namespace Tests\Feature;

use App\Http\Middleware\SweepBookingStatuses;
use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** R5: ruang perawatan tidak bisa dibooking/dijadwalkan/check-in dan tidak muncul di pilihan ruang. */
class MaintenanceRoomTest extends TestCase
{
    use RefreshDatabase;

    private const MESSAGE = 'Ruangan sedang dalam perawatan.';

    private Room $room;
    private Room $other;
    private User $andi;
    private User $head;
    private Booking $approved;
    private Booking $pending;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(SweepBookingStatuses::class);
        // Selasa 8 Des 2026 09.00 WIB
        $this->travelTo(CarbonImmutable::parse('2026-12-08 09:00', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $make = fn (string $code, string $name) => Room::create([
            'academic_unit_id' => $unit->id, 'code' => $code, 'type' => 'laboratory', 'name' => $name,
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->room = $make('LAB-RAWAT', 'Lab Dirawat');
        $this->other = $make('LAB-OKE', 'Lab Normal');
        $this->andi = User::factory()->create(['role' => User::ROLE_BORROWER]);
        $this->head = User::factory()->create(['role' => User::ROLE_LAB_HEAD]);

        $this->approved = Booking::create([
            'room_id' => $this->room->id, 'user_id' => $this->andi->id, 'purpose' => 'Praktikum disetujui',
            'participant_count' => 5, 'status' => Booking::STATUS_APPROVED, 'qr_token' => str_repeat('a', 40),
            'start_time' => '2026-12-08 09:00', 'end_time' => '2026-12-08 11:00',
        ]);
        $this->pending = Booking::create([
            'room_id' => $this->room->id, 'user_id' => $this->andi->id, 'purpose' => 'Rapat menunggu',
            'participant_count' => 5, 'status' => Booking::STATUS_PENDING,
            'start_time' => '2026-12-09 09:00', 'end_time' => '2026-12-09 11:00',
        ]);
        $this->room->update(['status' => 'maintenance']);
    }

    private function bookingPayload(array $override = []): array
    {
        return [
            'room_id' => $this->room->id, 'participant_count' => 5, 'purpose' => 'Uji perawatan',
            'start_time' => '2026-12-10 08:00', 'end_time' => '2026-12-10 10:00', ...$override,
        ];
    }

    public function test_ajukan_ubah_dan_setujui_booking_di_ruang_perawatan_ditolak(): void
    {
        $this->actingAs($this->andi)->post(route('bookings.store'), $this->bookingPayload())
            ->assertSessionHasErrors(['room_id' => self::MESSAGE]);
        $this->actingAs($this->andi)->put(route('bookings.update', $this->pending), $this->bookingPayload())
            ->assertSessionHasErrors(['room_id' => self::MESSAGE]);
        $this->actingAs($this->head)->post(route('bookings.approve', $this->pending))
            ->assertSessionHas('error', self::MESSAGE);

        $this->assertSame(Booking::STATUS_PENDING, $this->pending->fresh()->status);
        $this->assertSame(0, Booking::where('purpose', 'Uji perawatan')->count());
    }

    public function test_tambah_dan_ubah_jadwal_di_ruang_perawatan_ditolak(): void
    {
        $this->actingAs($this->head)->post(route('schedules.store'), [
            'room_id' => $this->room->id, 'title' => 'Kuliah', 'start_time' => '2026-12-11 08:00', 'end_time' => '2026-12-11 10:00',
        ])->assertSessionHasErrors(['room_id' => self::MESSAGE]);
        $this->assertSame(0, Schedule::count());

        $schedule = Schedule::create([
            'room_id' => $this->other->id, 'title' => 'Kuliah lain', 'start_time' => '2026-12-11 08:00', 'end_time' => '2026-12-11 10:00',
        ]);
        $this->actingAs($this->head)->put(route('schedules.update', $schedule), [
            'room_id' => $this->room->id, 'title' => 'Kuliah lain', 'start_time' => '2026-12-11 08:00', 'end_time' => '2026-12-11 10:00',
        ])->assertSessionHasErrors(['room_id' => self::MESSAGE]);
        $this->assertSame($this->other->id, $schedule->fresh()->room_id);
    }

    public function test_check_in_di_ruang_perawatan_ditolak_lewat_scan_dan_kode_cadangan(): void
    {
        $this->actingAs($this->andi)->get(route('scan.room', $this->room->qr_token))
            ->assertOk()->assertSee(self::MESSAGE);
        $this->actingAs($this->andi)->post(route('scan.confirm', $this->room->qr_token));
        $this->actingAs($this->andi)->post(route('bookings.checkin', $this->approved), ['qr_token' => $this->approved->qr_token])
            ->assertSessionHas('error', self::MESSAGE);

        $this->assertSame(Booking::STATUS_APPROVED, $this->approved->fresh()->status);
    }

    public function test_ruang_perawatan_tidak_muncul_di_pilihan_ruang(): void
    {
        $create = $this->actingAs($this->andi)->get(route('bookings.create'))->assertOk();
        $this->assertFalse($create->viewData('rooms')->contains('id', $this->room->id));
        $create->assertDontSee('LAB-RAWAT — Lab Dirawat')->assertSee('LAB-OKE — Lab Normal');

        $codes = collect($this->getJson(route('bookings.availability'))->json('data'))->pluck('code');
        $this->assertSame(['LAB-OKE'], $codes->all());

        $schedules = $this->actingAs($this->head)->get(route('schedules.index'))->assertOk();
        $this->assertFalse($schedules->viewData('rooms')->contains('id', $this->room->id));
    }

    public function test_room_id_ruang_perawatan_diabaikan_dengan_pesan(): void
    {
        $this->actingAs($this->andi)->get(route('bookings.create', ['room_id' => $this->room->id]))
            ->assertOk()
            ->assertViewHas('selectedRoomId', null)
            ->assertSee('LAB-RAWAT — Lab Dirawat sedang perawatan dan tidak dapat dipinjam. Pilih ruang lain.');
    }

    public function test_form_ubah_booking_di_ruang_perawatan_menampilkan_peringatan(): void
    {
        $this->actingAs($this->andi)->get(route('bookings.edit', $this->pending))
            ->assertOk()
            ->assertSee('Ruang ini sedang perawatan, pilih ruang lain.');
    }

    public function test_tombol_ajukan_disembunyikan_untuk_ruang_perawatan(): void
    {
        $ajukanRuang = route('bookings.create', ['room_id' => $this->room->id]);

        $this->actingAs($this->andi)->get(route('rooms.show', $this->room))->assertOk()
            ->assertDontSee($ajukanRuang, false);
        $this->actingAs($this->andi)->get(route('schedules.index', ['month' => '2026-12', 'room_id' => $this->room->id]))
            ->assertOk()
            ->assertSee('sedang perawatan dan tidak dapat dipinjam')
            ->assertDontSee('Ajukan peminjaman di tanggal ini');
    }

    public function test_ubah_status_ke_perawatan_menampilkan_booking_mendatang_tanpa_membatalkan(): void
    {
        $this->room->update(['status' => 'available']);

        $this->actingAs($this->head)->put(route('rooms.update', $this->room), [
            'academic_unit_id' => $this->room->academic_unit_id, 'code' => 'LAB-RAWAT', 'type' => 'laboratory',
            'name' => 'Lab Dirawat', 'building' => 'TULT', 'capacity' => 40, 'status' => 'maintenance',
        ])->assertRedirect(route('rooms.edit', $this->room));

        $this->get(route('rooms.edit', $this->room))->assertOk()
            ->assertSee('peminjaman mendatang perlu ditindaklanjuti')
            ->assertSee('Rapat menunggu')
            ->assertDontSee('Praktikum disetujui'); // sudah mulai pukul 09.00: bukan "mendatang"

        $this->assertSame(Booking::STATUS_PENDING, $this->pending->fresh()->status);
        $this->assertSame(Booking::STATUS_APPROVED, $this->approved->fresh()->status);
    }

    public function test_fasilitas_perawatan_tidak_membuat_ruang_perawatan(): void
    {
        Facility::create(['room_id' => $this->other->id, 'name' => 'Proyektor', 'quantity' => 1, 'status' => 'maintenance']);

        $this->actingAs($this->andi)->get(route('rooms.show', $this->other))->assertOk()
            ->assertSee('fasilitas perawatan')
            ->assertSee(route('bookings.create', ['room_id' => $this->other->id]), false);
    }
}
