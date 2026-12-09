<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Http\Requests\ApproveBookingRequest;
use App\Http\Requests\BookingAvailabilityRequest;
use App\Http\Requests\BookingIndexRequest;
use App\Http\Requests\QrScanRequest;
use App\Http\Requests\RejectBookingRequest;
use App\Http\Requests\StoreBookingRequest;
use App\Http\Requests\UpdateBookingRequest;
use App\Models\Booking;
use App\Models\Room;
use App\Services\BookingService;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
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
     * Menampilkan daftar semua peminjaman (pengelola, admin, pimpinan) dengan filter
     * q, status, room_id, from, to (BookingIndexRequest).
     * Peminjam diarahkan ke "Peminjaman Saya" agar tidak melihat data orang lain.
     */
    public function index(BookingIndexRequest $request): View|RedirectResponse
    {
        if ($request->user()->cannot('viewAll', Booking::class)) {
            return redirect()->route('bookings.mine', $request->query());
        }

        $filters = $request->filters();

        return view('bookings.index', $this->listData(
            $this->bookingService->paginateBookings(10, $filters),
            'all',
            $filters
        ));
    }

    /**
     * Riwayat peminjaman milik user yang login (filter hanya berlaku pada data miliknya).
     */
    public function mine(BookingIndexRequest $request): View
    {
        $filters = $request->filters();

        return view('bookings.index', $this->listData(
            $this->bookingService->paginateBookingsOf($request->user(), 10, $filters),
            'mine',
            $filters
        ));
    }

    /** Data view daftar peminjaman: paginator, mode, filter aktif, dan opsi filter. */
    private function listData(LengthAwarePaginator $bookings, string $scope, array $filters): array
    {
        return [
            'bookings' => $bookings,
            'scope' => $scope,
            'filters' => $filters,
            'statusLabels' => Booking::STATUS_LABELS,
            'filterRooms' => Room::orderBy('code')->orderBy('name')->get(['id', 'code', 'name']),
        ];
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

        // ?room_id=.. dari detail ruang / kalender: ruang langsung terpilih bila ada & tidak maintenance.
        $selected = $rooms->firstWhere('id', $request->integer('room_id'));

        return view('bookings.create', [
            'rooms' => $rooms,
            'selectedRoomId' => $selected && $selected->getStatus() !== 'maintenance' ? $selected->id : null,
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
     * ?date=YYYY-MM-DD dari kalender mengisi tanggal waktu mulai/selesai (jam awal 08.00–10.00;
     * hari ini: jam bulat berikutnya). Format salah / tanggal lampau diabaikan.
     *
     * @return array{start: Carbon, end: Carbon}|null
     */
    private function prefillFromDate(Request $request): ?array
    {
        $valid = Validator::make($request->only('date'), [
            'date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ])->passes();

        if (! $valid) {
            return null;
        }

        $start = Carbon::createFromFormat('!Y-m-d', (string) $request->input('date'))->setTime(8, 0);

        if ($start->lte(now())) {
            $start = now()->addHour()->startOfHour();
        }

        return ['start' => $start, 'end' => $start->copy()->addHours(2)];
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
        ]);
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
