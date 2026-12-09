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
 * Alur QR per ruangan (check-in & check-out otomatis):
 *   GET  /scan                 halaman pemindai kamera + input manual; QR terbaca -> POST langsung (auto=1)
 *   GET  /scan/{room:qr_token} hasil pindai (kamera bawaan ponsel / kode cadangan). TIDAK mengubah data;
 *                              halaman mengirim POST auto=1 sendiri saat dimuat bila evaluasinya boleh otomatis
 *   POST /scan/{room:qr_token} jalankan check-in / check-out; auto=1 tidak check-out bila baru saja check-in
 * Hasil (berhasil / ditolak + alasan) tampil di halaman hasil beserta tautan ke detail peminjaman.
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

        return view('scan.show', [
            'room' => $room,
            'result' => $this->bookingService->evaluateScan($request->user(), $room),
            'done' => null,
        ]);
    }

    public function confirm(ScanRoomRequest $request, Room $room): RedirectResponse
    {
        try {
            $result = $this->bookingService->scanRoom($request->user(), $room, null, $request->boolean('auto'));
        } catch (BookingException $exception) {
            return redirect()
                ->route('scan.room', $room)
                ->with('error', $exception->getMessage());
        }

        // Scan otomatis yang tidak dijalankan (baru saja check-in): kembali ke hasil evaluasi + tombol manual.
        if (! $result->performed) {
            return redirect()->route('scan.room', $room);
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
