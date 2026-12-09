<?php

namespace Tests\Unit;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Strategies\ClassroomUtilizationStrategy;
use App\Strategies\LaboratoryUtilizationStrategy;
use App\Strategies\UtilizationCalculatorContext;
use App\Strategies\UtilizationStrategyInterface;
use App\Support\Utilization\UtilizationPeriod;
use App\Support\Utilization\UtilizationResult;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Menguji perhitungan ClassroomUtilizationStrategy dan LaboratoryUtilizationStrategy.
 *
 * Semua skenario memakai satu minggu tetap: Senin 5 Oktober 2026 s.d. Minggu 11 Oktober 2026.
 * Jam tersedia = 6 hari operasional (Senin-Sabtu; Minggu libur) x 15 jam (06.00-21.00) = 90 jam
 * (config/campus.php).
 * Angka harapan di setiap test dihitung manual (lihat komentar).
 */
class UtilizationStrategyTest extends TestCase
{
    use RefreshDatabase;

    private UtilizationPeriod $week;
    private User $borrower;
    private AcademicUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->week = new UtilizationPeriod(
            CarbonImmutable::parse('2026-10-05'),
            CarbonImmutable::parse('2026-10-11')
        );
        $this->borrower = User::create([
            'name' => 'Peminjam Uji',
            'email' => 'uji@campus.test',
            'password' => 'password',
        ]);
        $this->unit = AcademicUnit::create(['code' => 'FRI', 'name' => 'Fakultas Rekayasa Industri']);
    }

    // ------------------------------------------------------------------
    // Data bantu
    // ------------------------------------------------------------------

    private function room(string $type, int $capacity): Room
    {
        $room = Room::create([
            'academic_unit_id' => $this->unit->id,
            'code' => strtoupper(substr($type, 0, 3)) . '-' . $capacity,
            'name' => "Ruang {$type}",
            'building' => 'Gedung FRI',
            'capacity' => $capacity,
            'status' => 'available',
        ]);
        $room->forceFill(['type' => $type])->save();

        return $room;
    }

    /** Booking pada hari ke-$day minggu uji (0 = Senin). Completed berarti check-in/out tepat waktu. */
    private function booking(Room $room, int $day, string $start, string $end, int $people, string $status): Booking
    {
        $startAt = CarbonImmutable::parse('2026-10-05 ' . $start)->addDays($day);
        $endAt = CarbonImmutable::parse('2026-10-05 ' . $end)->addDays($day);
        $used = in_array($status, ['completed', 'checked_in'], true);

        return Booking::create([
            'room_id' => $room->id,
            'user_id' => $this->borrower->id,
            'purpose' => 'Kegiatan uji',
            'participant_count' => $people,
            'start_time' => $startAt,
            'end_time' => $endAt,
            'status' => $status,
            'checked_in_at' => $used ? $startAt : null,
            'checked_out_at' => $status === 'completed' ? $endAt : null,
        ]);
    }

    // ------------------------------------------------------------------
    // Ruang kelas: utilisasi = jam aktual / jam tersedia x 100
    // ------------------------------------------------------------------

    public function test_kelas_menghitung_jam_terjadwal_aktual_dan_ghost_booking(): void
    {
        $room = $this->room('classroom', 40);
        $this->booking($room, 0, '08:00', '10:00', 20, 'completed'); // 2 jam dipakai
        $this->booking($room, 1, '13:00', '16:00', 30, 'completed'); // 3 jam dipakai
        $this->booking($room, 2, '08:00', '10:00', 25, 'no_show');   // 2 jam ghost
        Schedule::create([
            'room_id' => $room->id,
            'title' => 'Kuliah PAD',
            'start_time' => '2026-10-08 07:00:00',
            'end_time' => '2026-10-08 10:00:00',
        ]);                                                            // 3 jam jadwal

        $result = (new ClassroomUtilizationStrategy())->calculate($room, $this->week);

        $this->assertSame(90.0, $result->availableHours);
        $this->assertSame(10.0, $result->scheduledHours);   // 2 + 3 + 2 + 3
        $this->assertSame(11.1, $result->scheduledRate);    // 10 / 90
        $this->assertSame(5.0, $result->actualHours);       // 2 + 3
        $this->assertSame(5.6, $result->utilizationRate);   // 5 / 90
        $this->assertSame(3, $result->approvedBookings);
        $this->assertSame(1, $result->ghostBookings);
        $this->assertSame(33.3, $result->ghostRate);        // 1 / 3
        $this->assertSame(2.0, $result->metrics['ghost_booking_hours']);
        $this->assertSame(50.0, $result->metrics['ghost_opportunity_loss_seat_hours']);
        $this->assertSame(2.2, $result->metrics['ghost_opportunity_loss_rate']); // 2 / 90
        $this->assertSame('insufficient_data', $result->metrics['capacity_recommendation']);
        $this->assertNull($result->metrics['recommended_capacity']);
        $this->assertSame(UtilizationResult::CATEGORY_UNDERUTILIZED, $result->category); // 5,6% < 30%
    }

    public function test_kelas_menghitung_rasio_realisasi_dan_okupansi_kursi(): void
    {
        $room = $this->room('classroom', 40);
        $this->booking($room, 0, '08:00', '10:00', 20, 'completed');
        $this->booking($room, 1, '13:00', '16:00', 30, 'completed');
        $this->booking($room, 2, '08:00', '10:00', 25, 'no_show');

        $result = (new ClassroomUtilizationStrategy())->calculate($room, $this->week);

        $this->assertSame(71.4, $result->metrics['realization_ratio']);    // 5 / 7 jam terjadwal
        $this->assertSame(65.0, $result->metrics['seat_occupancy_ratio']); // (20x2 + 30x3) / (40x5)
        $this->assertSame(3.6, $result->metrics['seat_occupancy_efficiency']); // 130 / (40x90)
    }

    public function test_rekomendasi_kapasitas_menggunakan_p90_checkin_dan_buffer(): void
    {
        $room = $this->room('classroom', 40);
        foreach ([18, 20, 20, 22, 25] as $day => $participants) {
            $this->booking($room, $day, '08:00', '10:00', $participants, 'completed');
        }

        $result = (new ClassroomUtilizationStrategy())->calculate($room, $this->week);

        $this->assertSame(5, $result->metrics['capacity_sample_sessions']);
        $this->assertSame(28, $result->metrics['recommended_capacity']); // ceil(P90 25 x 1,1)
        $this->assertSame('consider_smaller_room', $result->metrics['capacity_recommendation']);
    }

    public function test_kelas_penuh_setiap_hari_termasuk_overutilized(): void
    {
        $room = $this->room('classroom', 40);
        foreach (range(0, 5) as $day) {
            $this->booking($room, $day, '06:00', '18:00', 35, 'completed'); // 12 jam x 6 hari (Senin-Sabtu)
        }

        $result = (new ClassroomUtilizationStrategy())->calculate($room, $this->week);

        $this->assertSame(80.0, $result->utilizationRate); // 72 / 90
        $this->assertSame(UtilizationResult::CATEGORY_OVERUTILIZED, $result->category); // >= 80%
    }

    public function test_jam_di_luar_jam_operasional_tidak_dihitung(): void
    {
        $room = $this->room('classroom', 40);
        $this->booking($room, 0, '20:00', '23:00', 10, 'completed'); // hanya 20.00-21.00 yang dihitung

        $result = (new ClassroomUtilizationStrategy())->calculate($room, $this->week);

        $this->assertSame(1.0, $result->actualHours);
        $this->assertSame(1.1, $result->utilizationRate); // 1 / 90
    }

    public function test_booking_pending_dan_rejected_tidak_dihitung(): void
    {
        $room = $this->room('classroom', 40);
        $this->booking($room, 0, '08:00', '10:00', 20, 'pending');
        $this->booking($room, 1, '08:00', '10:00', 20, 'rejected');

        $result = (new ClassroomUtilizationStrategy())->calculate($room, $this->week);

        $this->assertSame(0.0, $result->scheduledHours);
        $this->assertSame(0, $result->approvedBookings);
    }

    // ------------------------------------------------------------------
    // Laboratorium: (jam aktual + setup 30 menit/sesi - 0,5 x jam ghost) / jam tersedia
    // ------------------------------------------------------------------

    public function test_lab_menambah_waktu_setup_dan_mengurangi_penalti_ghost(): void
    {
        $room = $this->room('laboratory', 30);
        $this->booking($room, 0, '08:00', '11:00', 28, 'completed'); // 3 jam
        $this->booking($room, 1, '08:00', '12:00', 30, 'completed'); // 4 jam
        $this->booking($room, 3, '13:00', '16:00', 26, 'completed'); // 3 jam
        $this->booking($room, 2, '13:00', '15:00', 20, 'no_show');   // 2 jam ghost

        $result = (new LaboratoryUtilizationStrategy())->calculate($room, $this->week);

        $this->assertSame(10.0, $result->actualHours);                 // 3 + 4 + 3
        $this->assertSame(1.5, $result->metrics['setup_hours']);       // 3 sesi x 0,5 jam
        $this->assertSame(1.0, $result->metrics['ghost_penalty_hours']); // 2 jam x 0,5
        $this->assertSame(2.0, $result->metrics['ghost_booking_hours']);
        $this->assertSame(40.0, $result->metrics['ghost_opportunity_loss_seat_hours']);
        $this->assertSame(11.7, $result->utilizationRate);             // (10 + 1,5 - 1) / 90
        $this->assertSame(11.1, $result->metrics['raw_actual_rate']);  // 10 / 90
        $this->assertSame(13.3, $result->scheduledRate);               // 12 / 90
        $this->assertSame(25.0, $result->ghostRate);                   // 1 / 4
    }

    public function test_lab_tidak_pernah_bernilai_negatif(): void
    {
        $room = $this->room('laboratory', 30);
        $this->booking($room, 0, '08:00', '12:00', 20, 'no_show'); // hanya ghost, tanpa pemakaian

        $result = (new LaboratoryUtilizationStrategy())->calculate($room, $this->week);

        $this->assertSame(0.0, $result->utilizationRate);
    }

    // ------------------------------------------------------------------
    // Bukti pola Strategy
    // ------------------------------------------------------------------

    public function test_data_sama_menghasilkan_angka_berbeda_sesuai_jenis_ruang(): void
    {
        $room = $this->room('laboratory', 30);
        $this->booking($room, 0, '08:00', '11:00', 28, 'completed');
        $this->booking($room, 1, '08:00', '12:00', 30, 'completed');
        $this->booking($room, 3, '13:00', '16:00', 26, 'completed');
        $this->booking($room, 2, '13:00', '15:00', 20, 'no_show');

        $asClassroom = (new ClassroomUtilizationStrategy())->calculate($room, $this->week);
        $asLaboratory = (new LaboratoryUtilizationStrategy())->calculate($room, $this->week);

        $this->assertSame(11.1, $asClassroom->utilizationRate);  // 10 / 90
        $this->assertSame(11.7, $asLaboratory->utilizationRate); // (10 + 1,5 - 1) / 90
    }

    public function test_context_memilih_strategy_sesuai_tipe_ruang(): void
    {
        $context = $this->app->make(UtilizationCalculatorContext::class);

        $this->assertInstanceOf(ClassroomUtilizationStrategy::class, $context->strategyFor($this->room('classroom', 40)));
        $this->assertInstanceOf(LaboratoryUtilizationStrategy::class, $context->strategyFor($this->room('laboratory', 30)));
    }

    public function test_semua_strategy_terdaftar_memakai_interface_yang_sama(): void
    {
        $context = $this->app->make(UtilizationCalculatorContext::class);

        $this->assertContains('classroom', $context->supportedTypes());
        $this->assertContains('laboratory', $context->supportedTypes());
        $this->assertTrue(is_subclass_of(ClassroomUtilizationStrategy::class, UtilizationStrategyInterface::class));
        $this->assertTrue(is_subclass_of(LaboratoryUtilizationStrategy::class, UtilizationStrategyInterface::class));
    }

    public function test_context_menolak_tipe_ruang_yang_belum_punya_strategy(): void
    {
        $context = $this->app->make(UtilizationCalculatorContext::class);

        $this->expectException(InvalidArgumentException::class);

        $context->strategyFor($this->room('kolam-renang', 20));
    }
}
