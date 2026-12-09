<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Http\Middleware\SweepBookingStatuses;
use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** R2: form booking/jadwal berbasis tanggal + slot 30 menit, dan endpoint rooms.slots. */
class BookingSlotFormTest extends TestCase
{
    use RefreshDatabase;

    private Room $room;
    private User $andi;
    private User $head;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(SweepBookingStatuses::class);
        // Rabu 9 Des 2026 12.10 WIB
        $this->travelTo(CarbonImmutable::parse('2026-12-09 12:10', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $this->room = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'LAB-S', 'type' => 'laboratory', 'name' => 'Lab Slot',
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->andi = User::factory()->create(['role' => User::ROLE_BORROWER]);
        $this->head = User::factory()->create(['role' => User::ROLE_LAB_HEAD]);

        Schedule::create(['room_id' => $this->room->id, 'title' => 'Kuliah', 'start_time' => '2026-12-10 10:00', 'end_time' => '2026-12-10 12:00']);
        Booking::create([
            'room_id' => $this->room->id, 'user_id' => $this->head->id, 'purpose' => 'Rahasia', 'participant_count' => 5,
            'status' => Booking::STATUS_PENDING, 'start_time' => '2026-12-10 14:00', 'end_time' => '2026-12-10 15:00',
        ]);
    }

    private function submit(array $override = [])
    {
        return $this->actingAs($this->andi)->post(route('bookings.store'), [
            'room_id' => $this->room->id, 'participant_count' => 10, 'purpose' => 'Uji slot',
            'date' => '2026-12-10', 'start_slot' => '08:00', 'end_slot' => '09:30', ...$override,
        ]);
    }

    public function test_tanggal_dan_slot_digabung_menjadi_waktu_mulai_selesai(): void
    {
        $this->submit()->assertSessionHasNoErrors();

        $booking = Booking::where('purpose', 'Uji slot')->firstOrFail();
        $this->assertSame('2026-12-10 08:00:00', $booking->start_time->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-10 09:30:00', $booking->end_time->format('Y-m-d H:i:s'));

        // Ubah: slot baru digabung juga.
        $this->actingAs($this->andi)->put(route('bookings.update', $booking), [
            'room_id' => $this->room->id, 'participant_count' => 10, 'purpose' => 'Uji slot',
            'date' => '2026-12-11', 'start_slot' => '20:00', 'end_slot' => '21:00',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-11 20:00', $booking->fresh()->start_time->format('Y-m-d H:i'));
    }

    public function test_slot_bukan_kelipatan_30_menit_ditolak(): void
    {
        $this->submit(['start_slot' => '08:15'])->assertSessionHasErrors(['start_slot', 'start_time']);
        $this->submit(['end_slot' => '09:45'])->assertSessionHasErrors('end_slot');

        // Kiriman langsung start_time/end_time tetap divalidasi sama (detik & menit).
        $direct = fn (string $start, string $end) => $this->actingAs($this->andi)->post(route('bookings.store'), [
            'room_id' => $this->room->id, 'participant_count' => 10, 'purpose' => 'Langsung', 'start_time' => $start, 'end_time' => $end,
        ]);
        $direct('2026-12-10 08:15', '2026-12-10 09:00')->assertSessionHasErrors(['start_time' => 'Waktu mulai harus tepat di kelipatan 30 menit (mis. 08.00 atau 08.30).']);
        $direct('2026-12-10 08:00:30', '2026-12-10 09:00')->assertSessionHasErrors('start_time');
        $this->assertSame(0, Booking::where('purpose', 'Langsung')->count());
    }

    public function test_di_luar_jam_operasional_ditolak(): void
    {
        $this->submit(['start_slot' => '05:30'])->assertSessionHasErrors('start_slot');
        $this->submit(['start_slot' => '21:00', 'end_slot' => '21:00'])->assertSessionHasErrors('start_slot');

        $direct = fn (string $start, string $end) => $this->actingAs($this->andi)->post(route('bookings.store'), [
            'room_id' => $this->room->id, 'participant_count' => 10, 'purpose' => 'Langsung', 'start_time' => $start, 'end_time' => $end,
        ]);
        $direct('2026-12-10 05:30', '2026-12-10 07:00')->assertSessionHasErrors(['start_time' => 'Waktu mulai harus dalam jam operasional 06.00–21.00 pada hari yang sama.']);
        $direct('2026-12-10 20:00', '2026-12-10 21:30')->assertSessionHasErrors('end_time');
        $direct('2026-12-10 20:00', '2026-12-11 08:00')->assertSessionHasErrors('end_time'); // beda hari
        $this->assertSame(0, Booking::where('purpose', 'Langsung')->count());
    }

    public function test_hari_minggu_ditolak(): void
    {
        $this->submit(['date' => '2026-12-13'])->assertSessionHasErrors(['date' => 'Hari Minggu libur, pilih Senin–Sabtu.']);

        $this->actingAs($this->andi)->post(route('bookings.store'), [
            'room_id' => $this->room->id, 'participant_count' => 10, 'purpose' => 'Langsung',
            'start_time' => '2026-12-13 08:00', 'end_time' => '2026-12-13 10:00',
        ])->assertSessionHasErrors(['start_time' => 'Hari Minggu libur, pilih Senin–Sabtu.']);

        $this->assertSame(0, Booking::whereIn('purpose', ['Uji slot', 'Langsung'])->count());
    }

    public function test_selesai_tidak_setelah_mulai_dan_slot_terisi_ditolak(): void
    {
        $this->submit(['start_slot' => '09:00', 'end_slot' => '09:00'])->assertSessionHasErrors(['end_time' => 'Jam selesai harus setelah jam mulai.']);
        // Slot terisi jadwal kuliah 10.00–12.00.
        $this->submit(['start_slot' => '11:30', 'end_slot' => '12:30'])
            ->assertSessionHasErrors(['start_time' => 'Jadwal bentrok dengan jadwal atau peminjaman lain di ruangan yang sama.']);
        // Hari ini, slot yang sudah lewat.
        $this->submit(['date' => '2026-12-09', 'start_slot' => '12:00', 'end_slot' => '13:00'])
            ->assertSessionHasErrors(['start_time' => 'Waktu mulai harus setelah saat ini.']);
        // Pending orang lain tidak menghalangi (hanya peringatan di form).
        $this->submit(['start_slot' => '14:00', 'end_slot' => '15:00'])->assertSessionHasNoErrors();
    }

    public function test_tanpa_jam_menampilkan_pesan_jam_wajib_dipilih(): void
    {
        $this->submit(['start_slot' => '', 'end_slot' => ''])
            ->assertSessionHasErrors(['start_time' => 'Jam mulai wajib dipilih.', 'end_time' => 'Jam selesai wajib dipilih.']);
    }

    public function test_booking_service_mengecek_jam_operasional_sebagai_pertahanan_kedua(): void
    {
        $this->expectException(BookingException::class);
        $this->expectExceptionMessage('Waktu harus dalam jam operasional 06.00–21.00, Senin–Sabtu, dengan kelipatan 30 menit.');

        app(BookingService::class)->submitBooking($this->andi, [
            'room_id' => $this->room->id, 'purpose' => 'Lewat service', 'participant_count' => 5,
            'start_time' => CarbonImmutable::parse('2026-12-10 08:10'), 'end_time' => CarbonImmutable::parse('2026-12-10 09:00'),
        ]);
    }

    public function test_jadwal_kuliah_memakai_aturan_slot_yang_sama(): void
    {
        $post = fn (array $override) => $this->actingAs($this->head)->post(route('schedules.store'), [
            'room_id' => $this->room->id, 'title' => 'Praktikum', 'date' => '2026-12-11', 'start_slot' => '07:00', 'end_slot' => '09:00', ...$override,
        ]);

        $post([])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-11 07:00', Schedule::where('title', 'Praktikum')->firstOrFail()->start_time->format('Y-m-d H:i'));

        $post(['date' => '2026-12-13'])->assertSessionHasErrors(['date' => 'Hari Minggu libur, pilih Senin–Sabtu.']);
        $post(['start_slot' => '07:15'])->assertSessionHasErrors('start_slot');
        $post(['end_slot' => '21:30'])->assertSessionHasErrors('end_slot');
        $this->assertSame(1, Schedule::where('title', 'Praktikum')->count());
    }

    public function test_endpoint_slots_menandai_terisi_diajukan_dan_lewat(): void
    {
        $json = $this->actingAs($this->andi)->getJson(route('rooms.slots', ['room' => $this->room, 'date' => '2026-12-10']))
            ->assertOk()->json();

        $slots = collect($json['slots'])->keyBy('start');
        $this->assertFalse($json['closed']);
        $this->assertCount(30, $slots);
        $this->assertSame(['start' => '10:00', 'end' => '10:30', 'state' => 'schedule', 'label' => 'Jadwal kuliah', 'blocked' => true, 'past' => false], $slots['10:00']);
        $this->assertTrue($slots['11:30']['blocked']);
        $this->assertFalse($slots['12:00']['blocked']);
        $this->assertSame(['pending', false], [$slots['14:00']['state'], $slots['14:00']['blocked']]);
        $this->assertArrayNotHasKey('title', $slots['14:00']); // tanpa keperluan orang lain

        // Hari ini: slot yang jam mulainya sudah lewat.
        $today = collect($this->getJson(route('rooms.slots', ['room' => $this->room, 'date' => '2026-12-09']))->json('slots'))->keyBy('start');
        $this->assertTrue($today['12:00']['past']);
        $this->assertFalse($today['12:30']['past']);

        // Booking yang sedang diubah tidak menandai slotnya sendiri.
        $own = Booking::create([
            'room_id' => $this->room->id, 'user_id' => $this->andi->id, 'purpose' => 'Milik sendiri', 'participant_count' => 5,
            'status' => Booking::STATUS_PENDING, 'start_time' => '2026-12-10 16:00', 'end_time' => '2026-12-10 17:00',
        ]);
        $this->assertSame('pending', collect($this->getJson(route('rooms.slots', ['room' => $this->room, 'date' => '2026-12-10']))->json('slots'))->keyBy('start')['16:00']['state']);
        $this->assertSame('available', collect($this->getJson(route('rooms.slots', ['room' => $this->room, 'date' => '2026-12-10', 'except' => $own->id]))->json('slots'))->keyBy('start')['16:00']['state']);
    }

    public function test_endpoint_slots_hari_libur_perawatan_dan_akses(): void
    {
        $this->actingAs($this->andi)->getJson(route('rooms.slots', ['room' => $this->room, 'date' => '2026-12-13']))
            ->assertOk()->assertJson(['closed' => true, 'message' => 'Hari Minggu libur, pilih Senin–Sabtu.', 'slots' => []]);
        $this->getJson(route('rooms.slots', ['room' => $this->room, 'date' => '13-12-2026']))->assertStatus(422);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_LEADER]))
            ->getJson(route('rooms.slots', ['room' => $this->room, 'date' => '2026-12-10']))->assertForbidden();

        $this->room->update(['status' => 'maintenance']);
        $this->actingAs($this->andi)->getJson(route('rooms.slots', ['room' => $this->room, 'date' => '2026-12-10']))
            ->assertStatus(422)->assertJson(['message' => 'Ruangan sedang dalam perawatan.']);
    }

    public function test_form_menampilkan_tanggal_dan_select_jam_dari_config_tanpa_keterangan_dinamis(): void
    {
        $html = $this->actingAs($this->andi)
            ->get(route('bookings.create', ['room_id' => $this->room->id, 'date' => '2026-12-10', 'start' => '08:00']))
            ->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/name="date" type="date" value="2026-12-10"[^>]*min="2026-12-09"/', $html);
        $this->assertStringContainsString('data-operating-days="1,2,3,4,5,6"', $html);
        $this->assertStringContainsString('<option value="08:00" data-label="08.00" selected>08.00</option>', $html);
        $this->assertStringContainsString('<option value="09:00" data-label="09.00" selected>09.00</option>', $html);
        $this->assertStringContainsString('<option value="20:30" data-label="20.30"', $html);
        $startSelect = explode('id="end_slot"', explode('id="start_slot"', $html)[1])[0];
        $this->assertStringNotContainsString('value="21:00"', $startSelect); // jam mulai terakhir 20.30
        $this->assertStringNotContainsString('value="05:30"', $startSelect);
        $this->assertStringContainsString(route('rooms.slots', ['room' => '__ROOM__']), $html);
        $this->assertStringNotContainsString('Ruang yang sedang perawatan tidak dapat dipilih.', $html);
        $this->assertStringNotContainsString('Kapasitas min.', $html);
        $this->assertStringNotContainsString('Kapasitas ruang terpilih', $html);
        $this->assertMatchesRegularExpression('/id="participant_count-capacity" class="sr-only" aria-live="polite"/', $html);

        // Form Ubah mengisi nilai dari booking yang ada.
        $booking = Booking::create([
            'room_id' => $this->room->id, 'user_id' => $this->andi->id, 'purpose' => 'Ubah saya', 'participant_count' => 5,
            'status' => Booking::STATUS_PENDING, 'start_time' => '2026-12-11 13:30', 'end_time' => '2026-12-11 15:00',
        ]);
        $edit = $this->get(route('bookings.edit', $booking))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/name="date" type="date" value="2026-12-11"/', $edit);
        $this->assertStringContainsString('<option value="13:30" data-label="13.30" selected>', $edit);
        $this->assertStringContainsString('<option value="15:00" data-label="15.00" selected>', $edit);
        $this->assertStringContainsString('data-except="' . $booking->id . '"', $edit);
    }
}
