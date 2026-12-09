<?php

namespace Tests\Feature;

use App\Http\Middleware\SweepBookingStatuses;
use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Support\OperatingHours;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** B4: form Ubah booking pending lama yang jamnya tidak pas slot memilih slot terdekat + peringatan. */
class LegacyBookingEditTest extends TestCase
{
    use RefreshDatabase;

    private Room $room;
    private User $andi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(SweepBookingStatuses::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-09 10:00', 'Asia/Jakarta'));

        $unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'FRI']);
        $this->room = Room::create([
            'academic_unit_id' => $unit->id, 'code' => 'LAB-L', 'type' => 'laboratory', 'name' => 'Lab Lama',
            'building' => 'TULT', 'capacity' => 40, 'status' => 'available',
        ]);
        $this->andi = User::factory()->create(['role' => User::ROLE_BORROWER]);
    }

    private function booking(string $start, string $end): Booking
    {
        return Booking::create([
            'room_id' => $this->room->id, 'user_id' => $this->andi->id, 'requester_name' => $this->andi->name,
            'purpose' => 'Booking lama', 'participant_count' => 10, 'status' => Booking::STATUS_PENDING,
            'start_time' => $start, 'end_time' => $end,
        ]);
    }

    public function test_form_ubah_memilih_slot_terdekat_dan_menampilkan_peringatan(): void
    {
        $booking = $this->booking('2026-12-10 14:48', '2026-12-10 16:48');

        $html = $this->actingAs($this->andi)->get(route('bookings.edit', $booking))->assertOk()
            ->assertSee('Jam lama 14.48–16.48 tidak sesuai slot 30 menit atau jam operasional 06.00–21.00. Sudah disesuaikan menjadi 14.30–17.00; periksa sebelum menyimpan.')
            ->getContent();

        $this->assertStringContainsString('<div id="slot-adjust-note" role="status"', $html);
        $this->assertMatchesRegularExpression('/name="date" type="date" value="2026-12-10"/', $html);
        $this->assertStringContainsString('<option value="14:30" data-label="14.30" selected>', $html);
        $this->assertStringContainsString('<option value="17:00" data-label="17.00" selected>', $html);
        $this->assertMatchesRegularExpression('/id="start_slot"[^>]*aria-describedby="slot-adjust-note"/', $html);
        $this->assertMatchesRegularExpression('/id="end_slot"[^>]*aria-describedby="slot-adjust-note"/', $html);
        $this->assertMatchesRegularExpression('/id="date"[^>]*aria-describedby="slot-adjust-note date-hint/s', $html);
    }

    public function test_simpan_tanpa_mengubah_apa_pun_menyimpan_waktu_yang_disesuaikan(): void
    {
        $booking = $this->booking('2026-12-10 14:48', '2026-12-10 16:48');

        $this->actingAs($this->andi)->put(route('bookings.update', $booking), [
            'room_id' => $this->room->id, 'participant_count' => 10, 'purpose' => 'Booking lama',
            'date' => '2026-12-10', 'start_slot' => '14:30', 'end_slot' => '17:00',
        ])->assertSessionHasNoErrors()->assertRedirect(route('bookings.show', $booking));

        $fresh = $booking->fresh();
        $this->assertSame(['2026-12-10 14:30', '2026-12-10 17:00'], [$fresh->start_time->format('Y-m-d H:i'), $fresh->end_time->format('Y-m-d H:i')]);
    }

    public function test_booking_pas_slot_tanpa_peringatan_dan_old_diprioritaskan(): void
    {
        $booking = $this->booking('2026-12-10 13:00', '2026-12-10 15:00');

        $html = $this->actingAs($this->andi)->get(route('bookings.edit', $booking))->assertOk()
            ->assertDontSee('slot-adjust-note', false)->getContent();
        $this->assertStringContainsString('<option value="13:00" data-label="13.00" selected>', $html);

        // Validasi gagal: nilai old() tetap dipakai, bukan hasil penyesuaian.
        $legacy = $this->booking('2026-12-11 14:48', '2026-12-11 16:48');
        $this->from(route('bookings.edit', $legacy))->put(route('bookings.update', $legacy), [
            'room_id' => $this->room->id, 'participant_count' => 10, 'purpose' => '',
            'date' => '2026-12-11', 'start_slot' => '09:00', 'end_slot' => '10:00',
        ])->assertSessionHasErrors('purpose');
        $html = $this->get(route('bookings.edit', $legacy))->getContent();
        $this->assertStringContainsString('<option value="09:00" data-label="09.00" selected>', $html);
        $this->assertStringContainsString('<option value="10:00" data-label="10.00" selected>', $html);
    }

    public function test_jam_di_luar_operasional_dan_hari_libur(): void
    {
        $late = $this->booking('2026-12-10 20:15', '2026-12-10 22:00');
        $this->actingAs($this->andi)->get(route('bookings.edit', $late))
            ->assertSee('Sudah disesuaikan menjadi 20.00–21.00')
            ->assertSee('<option value="21:00" data-label="21.00" selected>', false);

        $sunday = $this->booking('2026-12-13 08:10', '2026-12-13 09:00');
        $html = $this->get(route('bookings.edit', $sunday))
            ->assertSee('jatuh di hari libur. Pilih tanggal Senin–Sabtu; jam sudah disesuaikan menjadi 08.00–09.00.')
            ->getContent();
        $this->assertMatchesRegularExpression('/name="date" type="date" value=""/', $html);

        // Helper: mulai ke bawah, selesai ke atas, dipotong jam operasional.
        $this->assertSame(['date' => '2026-12-10', 'start' => '06:00', 'end' => '07:00'],
            OperatingHours::snapToSlots(CarbonImmutable::parse('2026-12-10 05:10'), CarbonImmutable::parse('2026-12-10 06:40')));
    }
}
