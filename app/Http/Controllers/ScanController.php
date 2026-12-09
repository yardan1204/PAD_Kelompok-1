<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Http\Requests\ScanManualRequest;
use App\Http\Requests\ScanRoomRequest;
use App\Models\Booking;
use App\Models\Room;
use App\Services\BookingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Alur QR per ruangan dengan konfirmasi tombol (R3):
 *   GET  /scan                 halaman pemindai kamera + input manual; QR terbaca -> buka halaman konfirmasi (GET)
 *   GET  /scan/{room:qr_token} halaman KONFIRMASI (dari pemindai, kamera bawaan ponsel, atau kode cadangan).
 *                              TIDAK mengubah data; membuat token konfirmasi sekali pakai (±2 menit)
 *   POST /scan/{room:qr_token} tombol "Ya, check-in/check-out sekarang": validasi token lalu jalankan aksinya
 * Hasil (berhasil / ditolak + alasan) tampil di halaman hasil beserta tautan ke detail peminjaman.
 * Check-out otomatis & ghost booking tetap oleh BookingStatusSweeper.
 * Seluruh logika ada di BookingService; controller hanya meneruskan dan merespons.
 */
class ScanController extends Controller
{
    public function __construct(
        private readonly BookingService $bookingService
    ) {
    }

    public function index(): View
    {
        Gate::authorize('scan', Booking::class);

        return view('scan.index');
    }

    public function manual(ScanManualRequest $request): RedirectResponse
    {
        try {
            $room = $this->bookingService->resolveScanCode(
                $request->user(),
                $request->validated('code')
            );
        } catch (BookingException $exception) {
            return back()
                ->withInput()
                ->withErrors(['code' => $exception->getMessage()]);
        }

        return redirect()->route('scan.room', $room);
    }

    public function show(Request $request, Room $room): View
    {
        Gate::authorize('scan', Booking::class);

        // Setelah POST berhasil: tampilkan hasilnya (bukan evaluasi ulang) dengan tautan ke detail peminjaman.
        $done = session('scan_done');
        if (is_array($done)) {
            return view('scan.show', [
                'room' => $room,
                'result' => null,
                'done' => $done + ['booking' => Booking::find($done['booking_id'] ?? null)],
            ]);
        }

        $result = $this->bookingService->evaluateScan($request->user(), $room);

        return view('scan.show', [
            'room' => $room,
            'result' => $result,
            'done' => null,
            // Token sekali pakai untuk tombol konfirmasi (hanya bila ada aksi yang boleh dilakukan).
            'confirmToken' => $result->isAllowed()
                ? $this->bookingService->issueScanConfirmation($request->user(), $room, $result)
                : null,
        ]);
    }

    public function confirm(ScanRoomRequest $request, Room $room): RedirectResponse
    {
        try {
            $result = $this->bookingService->confirmScan(
                $request->user(),
                $room,
                $request->validated('confirm_token')
            );
        } catch (BookingException $exception) {
            return redirect()
                ->route('scan.room', $room)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('scan.room', $room)
            ->with('scan_done', [
                'action' => $result->action,
                'message' => $result->message,
                'booking_id' => $result->booking->id,
            ]);
    }
}
