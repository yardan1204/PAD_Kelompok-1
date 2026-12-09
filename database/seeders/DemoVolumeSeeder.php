<?php

namespace Database\Seeders;

use App\Models\AcademicUnit;
use App\Models\Booking;
use App\Models\Facility;
use App\Models\Room;
use App\Models\Schedule;
use App\Models\User;
use App\Services\BookingStatusSweeper;
use App\Support\OperatingHours;
use Carbon\CarbonImmutable;
use Database\Seeders\Concerns\DemoSlotTimes;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Data demo "banyak" (PR 3) untuk mendemokan kalender bulanan, pencarian ruang, dan filter peminjaman:
 * - 16 ruang tambahan di unit FIF, FTE, dan FRI (total ≥ 30 bersama DatabaseSeeder & DemoCampusSeeder),
 *   lab & kelas dengan fasilitas beragam, satu ruang sedang perawatan;
 * - 8 akun peminjam tambahan (password: password);
 * - jadwal kuliah mingguan berulang (slot pagi) selama 3 bulan (bulan lalu s.d. bulan depan);
 * - ≥ 200 booking tersebar 3 bulan dengan semua status (lampau: completed (scan & otomatis)/no_show/
 *   rejected (termasuk kedaluwarsa)/cancelled,
 *   mendatang: pending/approved/rejected/cancelled, satu checked_in yang sedang berlangsung).
 *
 * Deterministik (tanpa angka acak, selain token QR) dan aman dijalankan berulang (firstOrCreate).
 * Booking memakai slot siang/sore dan ruang berbeda per hari, sehingga tidak bentrok dengan jadwal kuliah
 * maupun dengan booking lain.
 *
 * Dipanggil DatabaseSeeder di APP_ENV=local, atau langsung:
 *   php artisan db:seed --class=DemoVolumeSeeder
 */
class DemoVolumeSeeder extends Seeder
{
    use DemoSlotTimes;

    /** [mulai, selesai]. Slot 0 khusus jadwal kuliah berulang; booking memakai slot 1-3. */
    private const SLOTS = [['07:30', '09:30'], ['10:00', '12:00'], ['13:00', '15:00'], ['15:30', '17:30']];

    private const UNITS = [
        'FRI' => 'Fakultas Rekayasa Industri',
        'FIF' => 'Fakultas Informatika',
        'FTE' => 'Fakultas Teknik Elektro',
    ];

    /** kode => [nama, unit, tipe, gedung, lantai, kapasitas, status, fasilitas [nama => jumlah]] */
    public const ROOMS = [
        'FIF-LAB-101' => ['Lab Rekayasa Perangkat Lunak', 'FIF', 'laboratory', 'Gedung FIF', '1', 40, 'available', ['PC Komputer' => 40, 'Proyektor' => 1, 'AC' => 2]],
        'FIF-LAB-102' => ['Lab Jaringan Komputer', 'FIF', 'laboratory', 'Gedung FIF', '1', 36, 'available', ['PC Komputer' => 36, 'Router & switch' => 12, 'Proyektor' => 1]],
        'FIF-LAB-201' => ['Lab Kecerdasan Buatan', 'FIF', 'laboratory', 'Gedung FIF', '2', 30, 'available', ['PC Komputer GPU' => 30, 'Proyektor' => 1, 'AC' => 2]],
        'FIF-LAB-202' => ['Lab Sistem Informasi', 'FIF', 'laboratory', 'Gedung FIF', '2', 45, 'available', ['PC Komputer' => 45, 'Proyektor' => 1]],
        'FIF-KLS-301' => ['Ruang Kelas FIF 301', 'FIF', 'classroom', 'Gedung FIF', '3', 60, 'available', ['Proyektor' => 1, 'AC' => 2, 'Papan tulis' => 1]],
        'FIF-KLS-302' => ['Ruang Kelas FIF 302', 'FIF', 'classroom', 'Gedung FIF', '3', 60, 'available', ['Proyektor' => 1, 'AC' => 2]],
        'FIF-KLS-303' => ['Ruang Seminar FIF', 'FIF', 'classroom', 'Gedung FIF', '3', 120, 'available', ['Sound system' => 1, 'Proyektor' => 2, 'AC' => 4]],
        'FIF-KLS-304' => ['Ruang Diskusi FIF 304', 'FIF', 'classroom', 'Gedung FIF', '3', 20, 'maintenance', ['Smart TV' => 1, 'Papan tulis' => 1]],
        'FTE-LAB-101' => ['Lab Elektronika Dasar', 'FTE', 'laboratory', 'Gedung FTE', '1', 32, 'available', ['Osiloskop' => 16, 'Function generator' => 16, 'Proyektor' => 1]],
        'FTE-LAB-102' => ['Lab Sistem Kendali', 'FTE', 'laboratory', 'Gedung FTE', '1', 28, 'available', ['PC Komputer' => 14, 'PLC trainer' => 7]],
        'FTE-LAB-201' => ['Lab Telekomunikasi', 'FTE', 'laboratory', 'Gedung FTE', '2', 30, 'available', ['Spectrum analyzer' => 4, 'PC Komputer' => 15]],
        'FTE-LAB-202' => ['Lab Internet of Things', 'FTE', 'laboratory', 'Gedung FTE', '2', 24, 'available', ['Kit mikrokontroler' => 12, 'PC Komputer' => 12]],
        'FTE-KLS-301' => ['Ruang Kelas FTE 301', 'FTE', 'classroom', 'Gedung FTE', '3', 50, 'available', ['Proyektor' => 1, 'AC' => 2]],
        'FTE-KLS-302' => ['Ruang Kelas FTE 302', 'FTE', 'classroom', 'Gedung FTE', '3', 50, 'available', ['Proyektor' => 1, 'AC' => 2]],
        'FTE-KLS-303' => ['Studio Multimedia FTE', 'FTE', 'classroom', 'Gedung FTE', '3', 25, 'available', ['Kamera' => 3, 'Lampu studio' => 4, 'Green screen' => 1]],
        'FRI-KLS-401' => ['Ruang Kelas FRI 401', 'FRI', 'classroom', 'Gedung FRI', '4', 70, 'available', ['Proyektor' => 1, 'AC' => 3]],
    ];

    /** email => nama (peminjam tambahan) */
    public const BORROWERS = [
        'budi.santoso@campus.test' => 'Budi Santoso (Mahasiswa)',
        'citra.lestari@campus.test' => 'Citra Lestari (Mahasiswa)',
        'dimas.prakoso@campus.test' => 'Dimas Prakoso (Mahasiswa)',
        'eka.putri@campus.test' => 'Eka Putri (Mahasiswa)',
        'fajar.nugroho@campus.test' => 'Fajar Nugroho (Mahasiswa)',
        'gita.maharani@campus.test' => 'Gita Maharani (Mahasiswa)',
        'hendra.wijaya@campus.test' => 'Ir. Hendra Wijaya, M.T. (Dosen)',
        'indah.permata@campus.test' => 'Indah Permata, M.Kom. (Dosen)',
    ];

    private const COURSES = [
        'Algoritma dan Pemrograman', 'Jaringan Komputer', 'Kecerdasan Buatan', 'Analisis Sistem Informasi',
        'Elektronika Dasar', 'Sistem Kendali', 'Telekomunikasi Digital', 'Riset Operasi',
    ];

    private const PURPOSES = [
        'Kerja kelompok tugas besar', 'Praktikum pengganti', 'Rapat himpunan mahasiswa', 'Latihan presentasi seminar',
        'Bimbingan tugas akhir', 'Pelatihan software simulasi', 'Asistensi praktikum', 'Workshop UI/UX',
        'Ujian praktikum susulan', 'Diskusi penelitian dosen', 'Lomba internal programming', 'Sosialisasi magang',
    ];

    private const REJECTION_REASONS = [
        'Ruang dipakai kegiatan fakultas pada jam tersebut.',
        'Jumlah peserta belum sesuai dengan dokumen pengajuan.',
        BookingStatusSweeper::EXPIRED_REASON, // pengajuan kedaluwarsa (tidak diproses sebelum waktu mulai)
    ];

    public function run(): void
    {
        $units = collect(self::UNITS)->map(fn (string $name, string $code) => AcademicUnit::firstOrCreate(['code' => $code], ['name' => $name]));
        $borrowers = $this->seedBorrowers();
        $rooms = $this->seedRooms($units->all());

        $now = CarbonImmutable::now();
        $from = $now->startOfMonth()->subMonthNoOverflow();
        $to = $now->startOfMonth()->addMonthNoOverflow()->endOfMonth();

        $this->seedSchedules($rooms, $from, $to);
        $this->seedBookings($rooms, $borrowers, $from, $to, $now);
    }

    /** @return list<User> peminjam demo (akun lama mahasiswa & dosen + akun tambahan) */
    private function seedBorrowers(): array
    {
        $users = User::whereIn('email', ['mahasiswa@campus.test', 'dosen@campus.test'])->orderBy('email')->get()->all();

        foreach (self::BORROWERS as $email => $name) {
            $users[] = User::firstOrCreate(
                ['email' => $email],
                ['name' => $name, 'role' => User::ROLE_BORROWER, 'password' => DemoAccountSeeder::PASSWORD]
            );
        }

        return $users;
    }

    /**
     * @param array<string, AcademicUnit> $units
     * @return array<string, Room> kode => Room
     */
    private function seedRooms(array $units): array
    {
        $rooms = [];

        foreach (self::ROOMS as $code => [$name, $unit, $type, $building, $floor, $capacity, $status, $facilities]) {
            $room = Room::firstOrCreate(['code' => $code], [
                'academic_unit_id' => $units[$unit]->id,
                'type' => $type,
                'name' => $name,
                'building' => $building,
                'floor' => $floor,
                'capacity' => $capacity,
                'status' => $status,
                'description' => $type === 'laboratory'
                    ? 'Laboratorium praktikum ' . self::UNITS[$unit] . '.'
                    : 'Ruang kuliah dan kegiatan ' . self::UNITS[$unit] . '.',
            ]);

            foreach ($facilities as $facility => $quantity) {
                Facility::firstOrCreate(
                    ['room_id' => $room->id, 'name' => $facility],
                    ['quantity' => $quantity, 'status' => 'available']
                );
            }

            $rooms[$code] = $room;
        }

        return $rooms;
    }

    /** Kuliah mingguan berulang di slot pagi (slot 0), 2 hari per minggu per ruang, selama rentang demo. */
    private function seedSchedules(array $rooms, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $scheduled = array_values(array_filter($rooms, fn (Room $room) => $room->getStatus() !== 'maintenance'));
        [$start, $end] = self::SLOTS[0];

        foreach (array_slice($scheduled, 0, count(self::COURSES)) as $i => $room) {
            // Senin & Rabu, Selasa & Kamis, Rabu & Jumat, ... bergantian per ruang.
            $weekdays = [1 + $i % 3, 3 + $i % 3];

            for ($day = $from; $day->lte($to); $day = $day->addDay()) {
                if (! in_array($day->dayOfWeekIso, $weekdays, true)) {
                    continue;
                }

                Schedule::firstOrCreate([
                    'room_id' => $room->id,
                    'title' => self::COURSES[$i],
                    'start_time' => $day->setTimeFromTimeString($start),
                ], [
                    'end_time' => $day->setTimeFromTimeString($end),
                    'status' => 'scheduled',
                ]);
            }
        }
    }

    /**
     * 3 booking per hari (Senin-Sabtu) di ruang berbeda dan slot 1-3, status ditentukan dari indeks
     * (deterministik) dan posisi terhadap sekarang. Satu ruang dicadangkan untuk booking checked_in.
     *
     * @param array<string, Room> $rooms
     * @param list<User> $borrowers
     */
    private function seedBookings(array $rooms, array $borrowers, CarbonImmutable $from, CarbonImmutable $to, CarbonImmutable $now): void
    {
        $bookable = array_values(array_filter($rooms, fn (Room $room) => $room->getStatus() !== 'maintenance'));
        $live = array_pop($bookable);
        $count = count($bookable);
        $index = 0;

        for ($day = $from; $day->lte($to); $day = $day->addDay()) {
            if (! OperatingHours::isOperatingDay($day)) {
                continue;
            }

            foreach ([0, 1, 2] as $j) {
                $room = $bookable[($index * 5 + $j * 3) % $count];
                $user = $borrowers[($index + $j * 4) % count($borrowers)];
                [$startAt, $endAt] = array_map(
                    fn (string $time) => $day->setTimeFromTimeString($time),
                    self::SLOTS[1 + ($index + $j) % 3]
                );
                $status = $this->statusFor(($index * 7 + $j * 13) % 20, $startAt, $endAt, $now);

                Booking::firstOrCreate([
                    'room_id' => $room->id,
                    'start_time' => $startAt,
                ], [
                    'user_id' => $user->id,
                    'requester_name' => $user->name,
                    'requester_role' => $user->roleLabel(),
                    'purpose' => self::PURPOSES[($index + $j) % count(self::PURPOSES)],
                    'participant_count' => max(5, (int) round($room->getCapacity() * (0.4 + (($index + $j) % 5) * 0.12))),
                    'end_time' => $endAt,
                    'status' => $status,
                    'qr_token' => in_array($status, Booking::APPROVED_STATUSES, true) ? Str::random(40) : null,
                    // Check-in tidak pernah di masa depan (booking yang sedang berjalan baru saja dimulai).
                    'checked_in_at' => in_array($status, [Booking::STATUS_COMPLETED, Booking::STATUS_CHECKED_IN], true) ? min($startAt->addMinutes(5), $now) : null,
                    // Sebagian peminjam lupa check-out: ditutup otomatis pada waktu selesai.
                    'checked_out_at' => $status === Booking::STATUS_COMPLETED ? ($index % 4 === 0 ? $endAt : $endAt->subMinutes(10)) : null,
                    'checkout_method' => $status === Booking::STATUS_COMPLETED
                        ? ($index % 4 === 0 ? Booking::CHECKOUT_AUTO : Booking::CHECKOUT_SCAN)
                        : null,
                    'rejection_reason' => $status === Booking::STATUS_REJECTED
                        ? self::REJECTION_REASONS[$index % count(self::REJECTION_REASONS)]
                        : null,
                ]);
            }

            $index++;
        }

        // Satu kegiatan yang sedang berlangsung (checked_in) di ruang cadangan; diperbarui tiap seeding.
        // Pas slot & dalam jam operasional; di luar jam operasional dilewati.
        $slot = $this->inUseSlot($now->startOfMinute());
        if ($slot === null) {
            $this->warnSkipped('Booking demo volume sedang berlangsung');

            return;
        }
        $user = $borrowers[0];
        [$startAt, $endAt] = $slot;

        Booking::updateOrCreate([
            'room_id' => $live->id,
            'purpose' => 'Praktikum Internet of Things (sedang berlangsung)',
        ], [
            'user_id' => $user->id,
            'requester_name' => $user->name,
            'requester_role' => $user->roleLabel(),
            'participant_count' => min(20, $live->getCapacity()),
            'start_time' => $startAt,
            'end_time' => $endAt,
            'status' => Booking::STATUS_CHECKED_IN,
            'qr_token' => Str::random(40),
            'checked_in_at' => min($startAt->addMinutes(5), $now),
            'checked_out_at' => null,
        ]);
    }

    /** Status realistis: lampau = sudah diproses, mendatang = menunggu/disetujui, berlangsung = checked_in. */
    private function statusFor(int $bucket, CarbonImmutable $start, CarbonImmutable $end, CarbonImmutable $now): string
    {
        if ($start->lte($now) && $end->gt($now)) {
            return Booking::STATUS_CHECKED_IN;
        }

        if ($end->lte($now)) {
            return match (true) {
                $bucket < 11 => Booking::STATUS_COMPLETED,
                $bucket < 14 => Booking::STATUS_NO_SHOW,
                $bucket < 17 => Booking::STATUS_REJECTED,
                default => Booking::STATUS_CANCELLED,
            };
        }

        return match (true) {
            $bucket < 8 => Booking::STATUS_PENDING,
            $bucket < 15 => Booking::STATUS_APPROVED,
            $bucket < 17 => Booking::STATUS_REJECTED,
            default => Booking::STATUS_CANCELLED,
        };
    }
}
