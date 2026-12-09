<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\Room;
use App\Models\User;
use App\Support\OperatingHours;
use App\Support\Scan\ScanResult;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Abstraction: menyembunyikan alur peminjaman yang rumit dari controller
 * (validasi ruangan, kapasitas, bentrok jadwal, approval, QR check-in/out).
 */
class BookingService
{
    // Ketersediaan ruang pada slot terpilih untuk combobox form peminjaman (bookings.availability).
    public const AVAILABILITY_AVAILABLE = 'available';
    public const AVAILABILITY_CONFLICT = 'conflict';
    public const AVAILABILITY_UNKNOWN = 'unknown';

    public const AVAILABILITY_LABELS = [
        self::AVAILABILITY_AVAILABLE => 'Tersedia pada slot ini',
        self::AVAILABILITY_UNKNOWN => 'Isi waktu untuk cek ketersediaan',
        self::AVAILABILITY_CONFLICT => 'Bentrok pada slot ini',
    ];

    // Label status di board "Sedang berlangsung".
    public const ONGOING_LABELS = [
        Booking::STATUS_CHECKED_IN => 'Sedang dipakai',
        Booking::STATUS_APPROVED => 'Siap check-in',
    ];

    /**
     * Board "Sedang berlangsung" (Peminjaman Saya / Kelola Peminjaman): booking yang sedang dipakai (checked_in,
     * belum lewat waktu selesai) dan booking disetujui yang jendela check-in-nya terbuka sekarang
     * (mulai - CHECK_IN_OPENS_BEFORE_MINUTES s.d. mulai + GHOST_TOLERANCE_MINUTES). Satu query + eager load.
     * Status berbasis waktu sudah disapu middleware `sweep` (BookingStatusSweeper) sebelum halaman dibaca.
     *
     * @param User|null $owner null = semua peminjam (Kelola Peminjaman)
     */
    public function ongoingBookings(?User $owner = null, ?CarbonInterface $now = null): EloquentCollection
    {
        $now ??= now();

        return Booking::with(['room', 'user'])
            ->when($owner, fn ($q) => $q->where('user_id', $owner->id))
            ->where(function ($q) use ($now) {
                $q->where(fn ($w) => $w->where('status', Booking::STATUS_CHECKED_IN)->where('end_time', '>', $now))
                    ->orWhere(fn ($w) => $w->where('status', Booking::STATUS_APPROVED)
                        ->whereBetween('start_time', [
                            $now->copy()->subMinutes(Booking::GHOST_TOLERANCE_MINUTES),
                            $now->copy()->addMinutes(Booking::CHECK_IN_OPENS_BEFORE_MINUTES),
                        ]));
            })
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();
    }

    /**
     * Daftar peminjaman untuk Kelola Peminjaman: pengajuan terbaru lebih dulu (id sebagai pemecah seri).
     * $exceptIds = booking yang sudah tampil di board "Sedang berlangsung" (tidak diulang di riwayat).
     */
    public function paginateBookings(int $perPage = 10, array $exceptIds = []): LengthAwarePaginator
    {
        return Booking::with(['room', 'user'])
            ->when($exceptIds !== [], fn ($q) => $q->whereNotIn('id', $exceptIds))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /** Riwayat peminjaman milik satu user (Peminjaman Saya): pengajuan terbaru lebih dulu, tanpa booking board. */
    public function paginateBookingsOf(User $owner, int $perPage = 10, array $exceptIds = []): LengthAwarePaginator
    {
        return Booking::with(['room', 'user'])
            ->where('user_id', $owner->id)
            ->when($exceptIds !== [], fn ($q) => $q->whereNotIn('id', $exceptIds))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /** Jumlah pengajuan yang menunggu persetujuan pengelola. */
    public function pendingCount(): int
    {
        return Booking::query()->where('status', Booking::STATUS_PENDING)->count();
    }

    /**
     * Antrean persetujuan: pengajuan pending dengan waktu mulai paling dekat lebih dulu
     * (yang sudah lewat waktu mulainya tetap ikut agar bisa ditolak / dihapus).
     */
    public function pendingQueue(int $limit = 5): EloquentCollection
    {
        return Booking::with(['room', 'user'])
            ->where('status', Booking::STATUS_PENDING)
            ->orderBy('start_time')
            ->limit($limit)
            ->get();
    }

    /** Ruangan untuk pilihan di form peminjaman & jadwal: ruang perawatan tidak ditampilkan sama sekali (R5). */
    public function roomsForBooking(): EloquentCollection
    {
        return Room::query()->bookable()->orderBy('name')->get();
    }

    /**
     * Ruang yang cocok dengan pencarian, ditandai tersedia/bentrok pada [start, end), ruang tersedia lebih dulu.
     * Bentrok memakai aturan yang sama dengan pengajuan (Booking::overlappingSchedules / overlappingBookings),
     * dihitung untuk semua ruang dalam 2 query (bukan per ruang). Ruang perawatan tidak ikut (R5).
     *
     * @param array{q?:?string,start?:?CarbonInterface,end?:?CarbonInterface} $filters
     * @return SupportCollection<int, array<string, mixed>>
     */
    public function roomAvailability(array $filters): SupportCollection
    {
        $start = $filters['start'] ?? null;
        $end = $filters['end'] ?? null;
        $hasSlot = $start && $end && $end->gt($start);

        $conflicts = $hasSlot
            ? Booking::overlappingSchedules($start, $end)->distinct()->pluck('room_id')
                ->merge(Booking::overlappingBookings($start, $end)->distinct()->pluck('room_id'))
                ->flip()
            : collect();

        $order = array_flip(array_keys(self::AVAILABILITY_LABELS));

        return Room::query()
            ->with(['academicUnit', 'facilities'])
            ->bookable()
            ->search($filters['q'] ?? null)
            ->orderBy('code')
            ->get()
            ->map(function (Room $room) use ($hasSlot, $conflicts) {
                $availability = match (true) {
                    ! $hasSlot => self::AVAILABILITY_UNKNOWN,
                    $conflicts->has($room->id) => self::AVAILABILITY_CONFLICT,
                    default => self::AVAILABILITY_AVAILABLE,
                };

                return [
                    'id' => $room->id,
                    'code' => (string) $room->code,
                    'name' => (string) $room->name,
                    'capacity' => $room->getCapacity(),
                    'type' => (string) $room->type,
                    'type_label' => $room->typeLabel(),
                    'unit' => $room->academicUnit?->name,
                    'building' => $room->building,
                    'facilities' => $room->facilities->pluck('name')->unique()->values()->all(),
                    'availability' => $availability,
                    'availability_label' => self::AVAILABILITY_LABELS[$availability],
                ];
            })
            ->sortBy(fn (array $room) => sprintf('%d|%s', $order[$room['availability']], $room['code']))
            ->values();
    }

    /**
     * Ajukan peminjaman baru (status awal: pending) atas nama user yang login.
     * Nama & peran pemohon diambil dari akun, bukan dari input form.
     *
     * @param array{room_id:int,purpose:string,participant_count:int,start_time:mixed,end_time:mixed} $data
     *
     * @throws BookingException
     */
    public function submitBooking(User $user, array $data): Booking
    {
        $room = Room::findOrFail($data['room_id']);

        $booking = new Booking([
            'room_id' => $room->id,
            'user_id' => $user->id,
            'requester_name' => $user->name,
            'requester_role' => $user->roleLabel(),
            'purpose' => $data['purpose'],
            'participant_count' => $data['participant_count'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'status' => Booking::STATUS_PENDING,
        ]);

        $this->checkStartInFuture($booking);
        $this->checkOperatingHours($booking);
        $this->checkRoomAvailability($room);
        $this->checkCapacity($room, $booking->participant_count);
        $this->checkScheduleConflict($booking);

        return $this->saveBooking($booking);
    }

    /**
     * Ubah booking (C2): hanya pemilik, hanya selama pending. Validasi diulang penuh.
     *
     * @param array{room_id:int,purpose:string,participant_count:int,start_time:mixed,end_time:mixed} $data
     *
     * @throws BookingException
     */
    public function updateBooking(Booking $booking, User $user, array $data): Booking
    {
        $this->assertOwner($booking, $user);
        $this->assertPending($booking, 'diubah');

        $room = Room::findOrFail($data['room_id']);

        $booking->fill([
            'room_id' => $room->id,
            'purpose' => $data['purpose'],
            'participant_count' => $data['participant_count'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
        ]);

        $this->checkStartInFuture($booking);
        $this->checkOperatingHours($booking);
        $this->checkRoomAvailability($room);
        $this->checkCapacity($room, $booking->participant_count);
        $this->checkScheduleConflict($booking);

        return $this->saveBooking($booking);
    }

    /**
     * Batalkan booking (C2): hanya pemilik, status pending/approved, dan belum dimulai.
     *
     * @throws BookingException
     */
    public function cancelBooking(Booking $booking, User $user, ?CarbonInterface $now = null): Booking
    {
        $this->assertOwner($booking, $user);

        if (! in_array($booking->getStatus(), [Booking::STATUS_PENDING, Booking::STATUS_APPROVED], true)) {
            throw BookingException::invalidState('dibatalkan', $booking->getStatus());
        }

        if ($booking->start_time->lte($now ?? now())) {
            throw BookingException::cannotCancelStarted();
        }

        $booking->setStatus(Booking::STATUS_CANCELLED);
        $booking->save();

        return $booking;
    }

    /**
     * Hapus booking (C2, pengelola/admin). Hanya untuk booking yang tidak dipakai laporan
     * utilisasi (pending, rejected, cancelled); riwayat approved/checked_in/completed/no_show dijaga.
     *
     * @throws BookingException
     */
    public function deleteBooking(Booking $booking): void
    {
        if (! in_array($booking->getStatus(), Booking::DELETABLE_STATUSES, true)) {
            throw BookingException::invalidState('dihapus', $booking->getStatus());
        }

        $booking->delete();
    }

    /**
     * Setujui peminjaman (khusus Kepala Lab / Admin) dan terbitkan token QR.
     * Bentrok dicek ulang karena booking lain mungkin disetujui lebih dulu.
     *
     * @throws BookingException
     */
    public function approve(Booking $booking, User $approver): Booking
    {
        $this->assertIsApprover($approver);

        return DB::transaction(function () use ($booking) {
            // Kunci ruangan agar dua approval bersamaan tidak lolos bentrok.
            $room = Room::query()->lockForUpdate()->findOrFail($booking->room_id);

            // Baca ulang SETELAH kunci: approval lain mungkin sudah memprosesnya.
            $booking->refresh();
            $this->assertPending($booking, 'disetujui');
            // Pengajuan yang waktu mulainya sudah lewat tidak boleh disetujui.
            $this->checkStartInFuture($booking, BookingException::approvalStartPassed());

            $this->checkRoomAvailability($room);
            $this->checkCapacity($room, $booking->participant_count);
            $this->checkScheduleConflict($booking);

            $booking->setStatus(Booking::STATUS_APPROVED);
            $booking->qr_token = Str::random(40);
            $booking->rejection_reason = null;
            $booking->save();

            return $booking;
        });
    }

    /**
     * Tolak peminjaman beserta alasannya (khusus Kepala Lab / Admin).
     *
     * @throws BookingException
     */
    public function reject(
        Booking $booking,
        User $approver,
        string $reason
    ): Booking {
        $this->assertIsApprover($approver);

        return DB::transaction(function () use ($booking, $reason) {
            // Kunci baris booking, lalu baca ulang agar status tidak basi.
            Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            $booking->refresh();
            $this->assertPending($booking, 'ditolak');

            $booking->setStatus(Booking::STATUS_REJECTED);
            $booking->rejection_reason = $reason;
            $booking->save();

            return $booking;
        });
    }

    /** @throws BookingException */
    public function checkIn(
        Booking $booking,
        string $qrToken,
        ?CarbonInterface $at = null
    ): Booking {
        $this->checkRoomAvailability($booking->room()->firstOrFail());
        $booking->performQrCheckIn($qrToken, $at);

        return $booking;
    }

    /** @throws BookingException */
    public function checkOut(
        Booking $booking,
        string $qrToken,
        ?CarbonInterface $at = null
    ): Booking {
        $booking->performQrCheckOut($qrToken, $at);

        return $booking;
    }

    /**
     * Evaluasi scan QR ruangan TANPA mengubah data (dipakai halaman hasil pindai).
     * Hanya booking milik $user di ruangan ini yang dipertimbangkan (B3):
     *  - status checked_in             -> check-out
     *  - approved & dalam jendela      -> check-in
     *  - selain itu                    -> alasan penolakan yang spesifik
     */
    public function evaluateScan(User $user, Room $room, ?CarbonInterface $now = null): ScanResult
    {
        $now ??= now();
        $roomName = (string) $room->name;

        $mine = fn () => Booking::query()
            ->where('user_id', $user->id)
            ->where('room_id', $room->id);

        $checkedIn = $mine()
            ->where('status', Booking::STATUS_CHECKED_IN)
            ->orderBy('start_time')
            ->first();

        if ($checkedIn) {
            return ScanResult::checkOut(
                $checkedIn,
                "Anda sedang memakai ruang {$roomName} sejak pukul {$checkedIn->checked_in_at?->format('H.i')}. "
                . 'Konfirmasi check-out bila sudah selesai.'
            );
        }

        // Booking hari ini (overlap dengan tanggal $now).
        $today = fn () => $mine()
            ->where('start_time', '<=', $now->copy()->endOfDay())
            ->where('end_time', '>=', $now->copy()->startOfDay())
            ->orderBy('start_time');

        $approved = $today()->where('status', Booking::STATUS_APPROVED)->get();

        $open = $approved->first(
            fn (Booking $b) => $now->gte($b->checkInOpensAt()) && $now->lte($b->checkInClosesAt())
        );

        // Ruang perawatan: tidak boleh check-in (check-out di atas tetap boleh untuk menutup sesi).
        if ($open && $room->getStatus() === Room::LIVE_MAINTENANCE) {
            return ScanResult::denied(BookingException::roomUnderMaintenance()->getMessage(), $open);
        }

        if ($open) {
            return ScanResult::checkIn(
                $open,
                "Peminjaman Anda di ruang {$roomName} pukul {$open->start_time->format('H.i')}"
                . "–{$open->end_time->format('H.i T')} siap check-in."
            );
        }

        if ($upcoming = $approved->first(fn (Booking $b) => $now->lt($b->checkInOpensAt()))) {
            return ScanResult::denied(
                BookingException::checkInNotYetOpen($upcoming->checkInOpensAt())->getMessage(),
                $upcoming
            );
        }

        if ($missed = $approved->first()) {
            return ScanResult::denied(
                BookingException::checkInClosed($missed->checkInClosesAt())->getMessage(),
                $missed
            );
        }

        // Sudah ditandai tidak hadir oleh BookingStatusSweeper: alasan tetap spesifik (batas check-in lewat).
        if ($ghost = $today()->where('status', Booking::STATUS_NO_SHOW)->first()) {
            return ScanResult::denied(
                BookingException::checkInClosed($ghost->checkInClosesAt())->getMessage(),
                $ghost
            );
        }

        if ($pending = $today()->where('status', Booking::STATUS_PENDING)->first()) {
            return ScanResult::denied(
                BookingException::bookingStillPending($roomName)->getMessage(),
                $pending
            );
        }

        return ScanResult::denied(BookingException::noApprovedBookingToday($roomName)->getMessage());
    }

    /**
     * Token konfirmasi sekali pakai untuk halaman konfirmasi scan (R3). Disimpan di cache selama
     * ScanResult::CONFIRM_TTL_SECONDS dan berisi user, ruang, booking, aksi, serta status booking saat halaman
     * konfirmasi dibuat. Data baru berubah setelah token ini dikirim lewat tombol konfirmasi (confirmScan).
     */
    public function issueScanConfirmation(User $user, Room $room, ScanResult $result, ?CarbonInterface $now = null): string
    {
        $now ??= now();
        $token = Str::random(40);

        Cache::put(self::scanTokenKey($token), [
            'user_id' => (int) $user->id,
            'room_id' => (int) $room->id,
            'booking_id' => (int) $result->booking->id,
            'action' => $result->action,
            'status' => $result->booking->getStatus(),
            'expires_at' => $now->copy()->addSeconds(ScanResult::CONFIRM_TTL_SECONDS)->getTimestamp(),
        ], ScanResult::CONFIRM_TTL_SECONDS);

        return $token;
    }

    /**
     * Jalankan check-in / check-out setelah tombol konfirmasi ditekan (POST scan.confirm). Token diambil
     * (sekali pakai) lalu divalidasi: milik user & ruang ini, belum kedaluwarsa, dan status booking belum berubah
     * sejak halaman konfirmasi dibuat. Aturan check-in (jendela waktu, ruang perawatan) dicek ulang.
     *
     * @throws BookingException token tidak valid / kedaluwarsa / dipakai ulang, status berubah, atau aturan gagal
     */
    public function confirmScan(User $user, Room $room, string $token, ?CarbonInterface $now = null): ScanResult
    {
        $now ??= now();
        $data = Cache::pull(self::scanTokenKey($token));

        if (! is_array($data) || $data['expires_at'] < $now->getTimestamp()) {
            throw BookingException::scanConfirmationExpired();
        }

        if ($data['user_id'] !== (int) $user->id || $data['room_id'] !== (int) $room->id) {
            throw BookingException::scanConfirmationExpired();
        }

        return DB::transaction(function () use ($data, $room, $now) {
            $booking = Booking::query()->lockForUpdate()->findOrFail($data['booking_id']);

            if ($booking->getStatus() !== $data['status']) {
                throw BookingException::scanStatusChanged($booking->getStatus());
            }

            if ($data['action'] === ScanResult::ACTION_CHECK_OUT) {
                $booking->performCheckOut($now);

                return ScanResult::checkOut($booking, "Check-out ruang {$room->name} berhasil. Ruangan kembali tersedia.", performed: true);
            }

            $this->checkRoomAvailability($room);
            $booking->performCheckIn($now);

            return ScanResult::checkIn($booking, "Check-in ruang {$room->name} berhasil. Selamat menggunakan ruangan.", performed: true);
        });
    }

    private static function scanTokenKey(string $token): string
    {
        return 'scan-confirm:' . hash('sha256', $token);
    }

    /**
     * Input manual di halaman pemindai: URL hasil QR, token QR ruangan,
     * atau kode cadangan booking milik user. Hasilnya ruangan yang akan dievaluasi.
     *
     * @throws BookingException
     */
    public function resolveScanCode(User $user, string $code): Room
    {
        $code = trim($code);

        // URL dari QR, misalnya http://192.168.1.10:8000/scan/{token}
        if (preg_match('~/scan/([A-Za-z0-9]+)/?(?:[?#].*)?$~', $code, $match)) {
            $code = $match[1];
        }

        $room = Room::query()->where('qr_token', $code)->first();

        if ($room) {
            return $room;
        }

        $booking = Booking::query()
            ->with('room')
            ->where('user_id', $user->id)
            ->where('qr_token', $code)
            ->first();

        if ($booking?->room) {
            return $booking->room;
        }

        throw BookingException::unknownScanCode();
    }

    private function assertIsApprover(User $approver): void
    {
        if (!$approver->canApproveBookings()) {
            throw BookingException::notApprover();
        }
    }

    private function assertPending(Booking $booking, string $action): void
    {
        if ($booking->getStatus() !== Booking::STATUS_PENDING) {
            throw BookingException::invalidState($action, $booking->getStatus());
        }
    }

    private function assertOwner(Booking $booking, User $user): void
    {
        if ((int) $booking->user_id !== (int) $user->id) {
            throw BookingException::notOwner();
        }
    }

    // D3: dicek ulang di service walau FormRequest sudah memakai after:now. Juga dipakai approve()
    // dengan pesan khusus persetujuan.
    private function checkStartInFuture(Booking $booking, ?BookingException $error = null): void
    {
        $start = $booking->getAttribute('start_time');

        if ($start === null || $start->lte(now())) {
            throw $error ?? BookingException::startInPast();
        }
    }

    // R2 pertahanan kedua: satu hari operasional, dalam jam buka–tutup, kelipatan slot (sama dengan FormRequest).
    private function checkOperatingHours(Booking $booking): void
    {
        $start = $booking->getAttribute('start_time');
        $end = $booking->getAttribute('end_time');

        if (! OperatingHours::isWithin($start, $end)
            || ! OperatingHours::isOnSlotBoundary($start) || ! OperatingHours::isOnSlotBoundary($end)) {
            throw BookingException::outsideOperatingHours();
        }
    }

    private function checkRoomAvailability(Room $room): void
    {
        if ($room->getStatus() === Room::LIVE_MAINTENANCE) {
            throw BookingException::roomUnderMaintenance();
        }
    }

    private function checkCapacity(Room $room, int $participants): void
    {
        if ($participants > $room->getCapacity()) {
            throw BookingException::capacityExceeded(
                $participants,
                $room->getCapacity()
            );
        }
    }

    private function checkScheduleConflict(Booking $booking): void
    {
        if ($booking->hasScheduleConflict()) {
            throw BookingException::scheduleConflict();
        }
    }

    private function saveBooking(Booking $booking): Booking
    {
        $booking->save();

        return $booking;
    }
}
