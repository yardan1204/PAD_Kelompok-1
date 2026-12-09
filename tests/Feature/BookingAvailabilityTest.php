<?php

namespace Tests\Feature;

use App\Exceptions\BookingException;
use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Services\BookingService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** GET bookings.availability (combobox ruang) + ?date= prefill di form pengajuan (PR 3). */
class BookingAvailabilityTest extends TestCase
{
    use RefreshDatabase;

    private const START = '2026-11-20T10:00';
    private const END = '2026-11-20T12:00';

    /** @var array<string, Room> */
    private array $rooms = [];
    private User $borrower;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-11-11 12:00', 'Asia/Jakarta'));

        $fri = AcademicUnit::create(['code' => 'FRI', 'name' => 'Fakultas Rekayasa Industri']);
        $fte = AcademicUnit::create(['code' => 'FTE', 'name' => 'Fakultas Teknik Elektro']);
        $this->borrower = User::factory()->create(['role' => User::ROLE_BORROWER]);

        foreach ([
            // kode => [unit, tipe, gedung, kapasitas, status]
            'A-FREE' => [$fri, 'laboratory', 'TULT', 40, 'available'],
            'B-BOOKED' => [$fri, 'laboratory', 'TULT', 40, 'available'],
            'C-CLASS' => [$fri, 'classroom', 'TULT', 60, 'available'],
            'D-MAINT' => [$fri, 'classroom', 'TULT', 40, 'maintenance'],
            'E-PENDING' => [$fte, 'laboratory', 'Gedung FTE', 30, 'available'],
            'F-CANCEL' => [$fte, 'classroom', 'Gedung FTE', 20, 'available'],
        ] as $code => [$unit, $type, $building, $capacity, $status]) {
            $this->rooms[$code] = Room::create([
                'academic_unit_id' => $unit->id, 'code' => $code, 'type' => $type, 'name' => "Ruang {$code}",
                'building' => $building, 'capacity' => $capacity, 'status' => $status,
            ]);
        }

        Facility::create(['room_id' => $this->rooms['E-PENDING']->id, 'name' => 'Osiloskop', 'quantity' => 8, 'status' => 'available']);

        $booking = fn (string $code, string $status) => Booking::create([
            'room_id' => $this->rooms[$code]->id, 'user_id' => $this->borrower->id, 'purpose' => 'Kegiatan',
            'participant_count' => 5, 'status' => $status,
            'start_time' => '2026-11-20 11:00', 'end_time' => '2026-11-20 13:00',
        ]);
        $schedule = fn (string $code, string $status) => Schedule::create([
            'room_id' => $this->rooms[$code]->id, 'title' => 'Kuliah', 'status' => $status,
            'start_time' => '2026-11-20 09:00', 'end_time' => '2026-11-20 10:30',
        ]);

        $booking('B-BOOKED', Booking::STATUS_APPROVED);   // bentrok
        $schedule('C-CLASS', 'scheduled');                // bentrok dengan jadwal kuliah
        $booking('E-PENDING', Booking::STATUS_PENDING);   // pending tidak membuat bentrok
        $schedule('F-CANCEL', 'cancelled');               // jadwal batal tidak membuat bentrok
    }

    private function availability(array $query = []): array
    {
        return $this->actingAs($this->borrower)
            ->getJson(route('bookings.availability', $query))
            ->assertOk()
            ->json();
    }

    /** @return array<string, string> kode => availability */
    private function byCode(array $json): array
    {
        return collect($json['data'])->pluck('availability', 'code')->all();
    }

    public function test_ruang_bentrok_dan_tersedia_pada_slot_terpilih(): void
    {
        $json = $this->availability(['start' => self::START, 'end' => self::END]);

        $this->assertSame([
            'A-FREE' => 'available',
            'E-PENDING' => 'available',
            'F-CANCEL' => 'available',
            'B-BOOKED' => 'conflict',
            'C-CLASS' => 'conflict',
        ], $this->byCode($json)); // urutan: tersedia dulu, lalu bentrok; ruang perawatan tidak dikirim (R5)
        $this->assertSame(['total' => 5, 'available' => 3, 'slot_checked' => true], $json['meta']);

        $first = $json['data'][0];
        $this->assertSame(['id', 'code', 'name', 'capacity', 'type', 'type_label', 'unit', 'building', 'facilities',
            'availability', 'availability_label'], array_keys($first));
    }

    public function test_hasil_endpoint_sama_dengan_cek_bentrok_saat_pengajuan(): void
    {
        $json = $this->availability(['start' => self::START, 'end' => self::END]);
        $service = app(BookingService::class);

        foreach ($json['data'] as $room) {
            try {
                $service->submitBooking($this->borrower, [
                    'room_id' => $room['id'], 'purpose' => 'Uji', 'participant_count' => 5,
                    'start_time' => self::START, 'end_time' => self::END,
                ]);
                $this->assertSame('available', $room['availability'], $room['code']);
            } catch (BookingException $e) {
                $this->assertSame('conflict', $room['availability'], $room['code']);
            }
        }
    }

    public function test_ruang_perawatan_tidak_dikirim_dan_tanpa_slot_status_belum_dicek(): void
    {
        $json = $this->availability();
        $rooms = collect($json['data'])->keyBy('code');

        $this->assertArrayNotHasKey('D-MAINT', $rooms->all());
        $this->assertSame('unknown', $rooms['A-FREE']['availability']);
        $this->assertFalse($json['meta']['slot_checked']);
        $this->assertSame(5, $json['meta']['total']);
    }

    public function test_pencarian_kode_nama_tipe_unit_gedung_fasilitas_dan_kapasitas(): void
    {
        $codes = fn (array $query) => array_keys($this->byCode($this->availability($query)));

        $this->assertSame(['A-FREE'], $codes(['q' => 'a-free']));
        $this->assertSame(['B-BOOKED'], $codes(['q' => 'Ruang B']));
        $this->assertSame(['E-PENDING'], $codes(['q' => 'osilos']));
        $this->assertEqualsCanonicalizing(['E-PENDING', 'F-CANCEL'], $codes(['q' => 'Teknik Elektro']));
        $this->assertEqualsCanonicalizing(['E-PENDING', 'F-CANCEL'], $codes(['q' => 'Gedung FTE']));
        $this->assertEqualsCanonicalizing(['A-FREE', 'B-BOOKED', 'E-PENDING'], $codes(['q' => 'Computer Lab']));
        $this->assertSame([], $codes(['q' => 'tidak-ada']));
    }

    public function test_validasi_slot_terbalik_ditolak_422(): void
    {
        $this->actingAs($this->borrower)
            ->getJson(route('bookings.availability', ['start' => self::END, 'end' => self::START]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('end');
    }

    public function test_akses_per_role_sama_dengan_form_pengajuan(): void
    {
        foreach ([User::ROLE_BORROWER, User::ROLE_LAB_HEAD, User::ROLE_ADMIN] as $role) {
            $this->actingAs(User::factory()->create(['role' => $role]))
                ->getJson(route('bookings.availability'))
                ->assertOk();
        }

        $this->actingAs(User::factory()->create(['role' => User::ROLE_LEADER]))
            ->getJson(route('bookings.availability'))
            ->assertForbidden();

        auth()->logout();
        $this->getJson(route('bookings.availability'))->assertUnauthorized();
    }

    public function test_form_pengajuan_menampilkan_combobox_dan_prefill_tanggal_dari_kalender(): void
    {
        $this->actingAs($this->borrower);

        $html = $this->get(route('bookings.create', ['date' => '2026-11-20', 'room_id' => $this->rooms['A-FREE']->id]))
            ->assertOk()
            // Komponen x-search-combobox yang sama dengan Jelajahi Ruangan (role ARIA dipasang campus-space.js).
            ->assertSee('data-search-combobox', false)
            ->assertSee('data-source="booking-rooms"', false)
            ->assertSee('data-select="room_id"', false)
            ->assertSee('data-endpoint="' . route('bookings.availability') . '"', false)
            ->assertViewHas('selectedRoomId', $this->rooms['A-FREE']->id)
            ->getContent();

        // R2: Tanggal + Jam mulai/selesai (select per 30 menit); tanpa ?start jam belum dipilih, tanpa kapasitas min.
        $this->assertMatchesRegularExpression('/name="date" type="date" value="2026-11-20"/', $html);
        $this->assertStringNotContainsString('<option value="08:00" data-label="08.00" selected', $html);
        $this->assertStringNotContainsString('Kapasitas min.', $html);
        $this->assertStringNotContainsString('type="datetime-local"', $html);
        // <select> asli tetap ada sebagai fallback tanpa JavaScript (data-capacity untuk cek kapasitas).
        $this->assertMatchesRegularExpression('/<select id="room_id" name="room_id" required/', $html);
        $this->assertStringContainsString('data-capacity="40"', $html);

        // ?start=HH:MM dari grid kalender: jam mulai terpilih, jam selesai 1 jam kemudian. Slot tidak valid diabaikan.
        $this->assertSame(['date' => '2026-11-20', 'start' => '08:30', 'end' => '09:30'],
            $this->get(route('bookings.create', ['date' => '2026-11-20', 'start' => '08:30']))->viewData('prefill'));
        $this->assertSame(['date' => '2026-11-20', 'start' => '20:30', 'end' => '21:00'],
            $this->get(route('bookings.create', ['date' => '2026-11-20', 'start' => '20:30']))->viewData('prefill'));
        $this->assertSame(['date' => '2026-11-20', 'start' => null, 'end' => null],
            $this->get(route('bookings.create', ['date' => '2026-11-20', 'start' => '08:15']))->viewData('prefill'));
        $this->get(route('bookings.create', ['date' => '2026-11-10']))->assertViewHas('prefill', null);
        $this->get(route('bookings.create', ['date' => '20-11-2026']))->assertViewHas('prefill', null);
    }
}
