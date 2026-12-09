<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Http\Requests\ApproveBookingRequest;
use App\Http\Requests\BookingAvailabilityRequest;
use App\Http\Requests\QrScanRequest;
use App\Http\Requests\Concerns\ValidatesSlotTime;
use App\Http\Requests\RejectBookingRequest;
use App\Http\Requests\RoomSlotsRequest;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Requests\UpdateBookingRequest;
use App\Models\Booking;
use App\Models\Room;
use App\Services\BookingService;
use App\Services\CalendarService;
use App\Support\OperatingHours;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

/**
 * Controller untuk menangani alur pemesanan (booking) ruangan:
 * pengajuan, persetujuan (approve), penolakan (reject), dan simulasi scan QR (check-in/check-out).
 * Menerapkan pola Skinny Controller di mana seluruh logika bisnis didelegasikan ke BookingService.
 */
class BookingController extends Controller
{
    public function __construct(
        private readonly BookingService $bookingService
    ) {
    }

    /**
     * Kelola Peminjaman (pengelola, admin, pimpinan): board "Sedang berlangsung" semua ruang, lalu riwayat
     * pengajuan terbaru lebih dulu (tanpa booking yang sudah di board).
     * Peminjam diarahkan ke "Peminjaman Saya" agar tidak melihat data orang lain.
     */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->cannot('viewAll', Booking::class)) {
            return redirect()->route('bookings.mine');
        }

        $ongoing = $this->bookingService->ongoingBookings();

        return view('bookings.index', [
            'ongoing' => $ongoing,
            'bookings' => $this->bookingService->paginateBookings(10, $ongoing->modelKeys()),
            'scope' => 'all',
        ]);
    }

    /**
     * Peminjaman Saya: board "Sedang berlangsung" milik user, lalu riwayat pengajuan terbaru lebih dulu.
     */
    public function mine(Request $request): View
    {
        $ongoing = $this->bookingService->ongoingBookings($request->user());

        return view('bookings.index', [
            'ongoing' => $ongoing,
            'bookings' => $this->bookingService->paginateBookingsOf($request->user(), 10, $ongoing->modelKeys()),
            'scope' => 'mine',
        ]);
    }

    /**
     * Detail satu peminjaman. Kode cadangan QR hanya ditampilkan untuk pemiliknya.
     */
    public function show(Request $request, Booking $booking): View
    {
        Gate::authorize('view', $booking);

        $booking->load(['room.academicUnit', 'user']);
        $isOwner = (int) $booking->user_id === (int) $request->user()->id;

        return view('bookings.show', [
            'booking' => $booking,
            'isOwner' => $isOwner,
            'backupCode' => $isOwner && in_array($booking->getStatus(), [
                Booking::STATUS_APPROVED,
                Booking::STATUS_CHECKED_IN,
            ], true) ? $booking->qr_token : null,
        ]);
    }

    /**
     * Menampilkan form pengajuan peminjaman ruangan.
     */
    public function create(Request $request): View
    {
        $rooms = $this->bookingService->roomsForBooking();

        // ?room_id=.. dari detail ruang / kalender: ruang langsung terpilih bila ada & tidak perawatan.
        // Ruang perawatan tidak ada di $rooms: diabaikan dengan pesan (R5).
        $selected = $rooms->firstWhere('id', $request->integer('room_id'));
        $maintenanceRoom = ! $selected && $request->filled('room_id')
            ? Room::query()->whereKey($request->integer('room_id'))->where('status', Room::LIVE_MAINTENANCE)->first()
            : null;

        return view('bookings.create', [
            'rooms' => $rooms,
            'selectedRoomId' => $selected?->id,
            'maintenanceRoom' => $maintenanceRoom,
            'prefill' => $this->prefillFromDate($request),
        ]);
    }

    /**
     * JSON ruang untuk combobox form peminjaman: hasil pencarian + tersedia/bentrok pada slot terpilih.
     * Cek bentrok memakai aturan yang sama dengan pengajuan (BookingService::roomAvailability).
     */
    public function availability(BookingAvailabilityRequest $request): JsonResponse
    {
        $filters = $request->filters();
        $rooms = $this->bookingService->roomAvailability($filters);

        return response()->json([
            'data' => $rooms,
            'meta' => [
                'total' => $rooms->count(),
                'available' => $rooms->where('availability', BookingService::AVAILABILITY_AVAILABLE)->count(),
                'slot_checked' => $filters['start'] !== null && $filters['end'] !== null,
            ],
        ]);
    }

    /**
     * JSON slot satu ruang & tanggal untuk form booking/jadwal (R2): data dari CalendarService::daySlots(), sama
     * dengan grid kalender. blocked = jadwal kuliah / booking disetujui (tidak bisa dipilih), pending = "diajukan"
     * (boleh, dengan peringatan), past = jam mulai sudah lewat (hari ini). Ruang perawatan: 422 (R5).
     */
    public function slots(RoomSlotsRequest $request, Room $room, CalendarService $calendar): JsonResponse
    {
        if ($room->getStatus() === Room::LIVE_MAINTENANCE) {
            return response()->json(['message' => \App\Exceptions\BookingException::roomUnderMaintenance()->getMessage()], 422);
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $request->validated('date'));

        if (! OperatingHours::isOperatingDay($date)) {
            return response()->json([
                'date' => $date->toDateString(), 'closed' => true,
                'message' => ValidatesSlotTime::closedDayMessage(), 'slots' => [],
            ]);
        }

        $now = now();
        $slots = collect($calendar->daySlots($room, $date, $now, $request->validated('except') ? (int) $request->validated('except') : null))
            ->map(fn (array $cell) => [
                'start' => $cell['time'],
                'end' => $cell['end'],
                'state' => $cell['state'],
                'label' => CalendarService::SLOT_LABELS[$cell['state']],
                'blocked' => in_array($cell['state'], [CalendarService::SLOT_SCHEDULE, CalendarService::SLOT_BOOKING], true),
                'past' => $date->setTimeFromTimeString($cell['time'])->lte($now),
            ])
            ->values();

        return response()->json([
            'date' => $date->toDateString(), 'closed' => false, 'message' => null, 'slots' => $slots,
        ]);
    }

    /**
     * Prefill form dari kalender/grid: ?date=YYYY-MM-DD (hari ini atau setelahnya) dan ?start=HH:MM (slot mulai
     * dari grid R4; jam selesai = 1 jam setelahnya, maks. jam tutup). Nilai tidak valid diabaikan.
     *
     * @return array{date: string, start: ?string, end: ?string}|null
     */
    private function prefillFromDate(Request $request): ?array
    {
        $valid = Validator::make($request->only('date'), [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ])->passes();

        if (! $valid) {
            return null;
        }

        $start = $request->query('start');
        $start = is_string($start) && in_array($start, OperatingHours::startSlots(), true) ? $start : null;
        $end = null;

        if ($start !== null) {
            $endMinutes = min(OperatingHours::toMinutes($start) + 60, OperatingHours::closingMinutes());
            $end = OperatingHours::format($endMinutes);
        }

        return ['date' => (string) $request->input('date'), 'start' => $start, 'end' => $end];
    }

    /**
     * Memproses pengajuan peminjaman baru oleh user.
     */
    public function store(
        StoreBookingRequest $request
    ): RedirectResponse {
        try {
            $booking = $this->bookingService->submitBooking(
                $request->user(),
                $request->validated()
            );
        } catch (BookingException $exception) {
            // D8: galat domain tampil di bawah field terkait (kapasitas, bentrok, dst.).
            return back()
                ->withInput()
                ->withErrors($exception->toErrors());
        } catch (QueryException $exception) {
            report($exception);

            return back()->withInput()
                ->with('error', 'Peminjaman gagal disimpan. Coba lagi beberapa saat lagi.');
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with(
                'success',
                'Peminjaman berhasil diajukan dan menunggu persetujuan.'
            );
    }

    /**
     * Form ubah booking (pemilik, selama pending). View menyembunyikan form bila bukan pending.
     */
    public function edit(Booking $booking): View
    {
        Gate::authorize('update', $booking);

        return view('bookings.edit', [
            'booking' => $booking,
            'rooms' => $this->bookingService->roomsForBooking(),
            'slotAdjustment' => $this->slotAdjustment($booking),
        ]);
    }

    /**
     * Booking lama (sebelum aturan slot) yang jamnya tidak pas slot / di luar jam operasional / di hari libur:
     * form Ubah langsung memilih slot terdekat yang valid (OperatingHours::snapToSlots) dengan peringatan.
     * Aturan server tidak dilonggarkan. Null bila booking sudah pas slot.
     *
     * @return array{date: ?string, start: string, end: string, message: string}|null
     */
    private function slotAdjustment(Booking $booking): ?array
    {
        if (OperatingHours::fitsSlots($booking->start_time, $booking->end_time)) {
            return null;
        }

        $snap = OperatingHours::snapToSlots($booking->start_time, $booking->end_time);
        $dotted = fn (string $time) => str_replace(':', '.', $time);
        $old = $booking->start_time->format('H.i') . '–' . $booking->end_time->format('H.i');
        $new = $dotted($snap['start']) . '–' . $dotted($snap['end']);

        $message = $snap['date'] === null
            ? 'Tanggal lama (' . \App\Support\DateFormat::longDate($booking->start_time) . ') jatuh di hari libur. '
                . 'Pilih tanggal ' . OperatingHours::daysLabel() . "; jam sudah disesuaikan menjadi {$new}."
            : "Jam lama {$old} tidak sesuai slot " . OperatingHours::slotMinutes() . ' menit atau jam operasional '
                . OperatingHours::label() . ". Sudah disesuaikan menjadi {$new}; periksa sebelum menyimpan.";

        return [...$snap, 'message' => $message];
    }

    public function update(UpdateBookingRequest $request, Booking $booking): RedirectResponse
    {
        try {
            $this->bookingService->updateBooking($booking, $request->user(), $request->validated());
        } catch (BookingException $exception) {
            return back()
                ->withInput()
                ->withErrors($exception->toErrors());
        } catch (QueryException $exception) {
            report($exception);

            return back()->withInput()
                ->with('error', 'Perubahan peminjaman gagal disimpan. Coba lagi beberapa saat lagi.');
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('success', 'Perubahan peminjaman disimpan dan tetap menunggu persetujuan.');
    }

    /**
     * Batalkan booking oleh pemilik (pending/approved yang belum dimulai) -> status cancelled.
     */
    public function cancel(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('cancel', $booking);

        try {
            $this->bookingService->cancelBooking($booking, $request->user());
        } catch (BookingException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('bookings.show', $booking)
            ->with('success', 'Peminjaman dibatalkan.');
    }

    /**
     * Hapus booking oleh pengelola/admin (hanya pending, rejected, cancelled).
     */
    public function destroy(Booking $booking): RedirectResponse
    {
        Gate::authorize('delete', $booking);

        try {
            $this->bookingService->deleteBooking($booking);
        } catch (BookingException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('bookings.index')
            ->with('success', 'Peminjaman dihapus.');
    }

    /**
     * Menyetujui peminjaman oleh pihak berwenang (Kepala Lab / Admin).
     */
    public function approve(
        ApproveBookingRequest $request,
        Booking $booking
    ): RedirectResponse {
        try {
            $this->bookingService->approve($booking, $request->user());
        } catch (BookingException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('bookings.index')
            ->with('success', 'Peminjaman disetujui.');
    }

    /**
     * Menolak peminjaman beserta alasan penolakan.
     */
    public function reject(
        RejectBookingRequest $request,
        Booking $booking
    ): RedirectResponse {
        try {
            $this->bookingService->reject(
                $booking,
                $request->user(),
                $request->validated('rejection_reason')
            );
        } catch (BookingException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('bookings.index')
            ->with('success', 'Peminjaman ditolak.');
    }

    /**
     * Simulasi check-in pengguna di ruangan menggunakan token QR code.
     */
    public function checkIn(
        QrScanRequest $request,
        Booking $booking
    ): RedirectResponse {
        try {
            $this->bookingService->checkIn(
                $booking,
                $request->validated('qr_token')
            );
        } catch (BookingException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('bookings.index')
            ->with('success', 'Check-in berhasil. Ruangan kini terpakai.');
    }

    /**
     * Simulasi check-out pengguna setelah selesai memakai ruangan.
     */
    public function checkOut(
        QrScanRequest $request,
        Booking $booking
    ): RedirectResponse {
        try {
            $this->bookingService->checkOut(
                $booking,
                $request->validated('qr_token')
            );
        } catch (BookingException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('bookings.index')
            ->with('success', 'Check-out berhasil. Ruangan kembali tersedia.');
    }
}
