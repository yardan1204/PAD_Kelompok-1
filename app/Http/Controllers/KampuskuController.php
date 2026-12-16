<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Models\Booking;
use App\Models\Room;
use App\Services\BookingService;
use App\Support\Scan\ScanResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class KampuskuController extends Controller
{
    private const UNLOCK_SECONDS = 5;

    public function rooms(): JsonResponse
    {
        return response()->json(Room::orderBy('code')->get(['id', 'code', 'name']));
    }

    public function door(Room $room): JsonResponse
    {
        $now = now();
        $pulse = Cache::get('seyven.door.'.$room->id);
        $remaining = $pulse ? max(0, $pulse['until'] - $now->getTimestampMs()) : 0;
        if ($remaining && ! Booking::whereKey($pulse['booking'])->where('room_id', $room->id)
            ->where('status', Booking::STATUS_CHECKED_IN)->exists()) {
            $remaining = 0;
        }

        return response()->json([
            'remainingMs' => $remaining,
        ])->header('Cache-Control', 'no-store');
    }

    public function index(Request $request): View
    {
        Gate::authorize('scan', Booking::class);
        $visits = Booking::with('room')->where('user_id', $request->user()->id)
            ->where('status', Booking::STATUS_CHECKED_IN)->latest('checked_in_at')->get();

        return view('kampusku.index', compact('visits'));
    }

    public function checkIn(Request $request, BookingService $bookings): RedirectResponse
    {
        Gate::authorize('scan', Booking::class);
        $code = trim($request->validate(['code' => ['required', 'string', 'max:512']])['code']);
        $path = parse_url($code, PHP_URL_PATH);
        if (! is_string($path) || ! preg_match('~(?:^|/)scan/([a-zA-Z0-9]+)/?$~D', $path, $match)) {
            return to_route('scan.kampusku.index')->with('error', 'Gunakan QR ruangan yang dicetak oleh Campus Space.');
        }
        try {
            $visit = DB::transaction(function () use ($request, $bookings, $match) {
                $room = Room::where('qr_token', $match[1])->lockForUpdate()->first();
                if (! $room) {
                    throw BookingException::unknownScanCode();
                }
                $result = $bookings->evaluateScan($request->user(), $room);
                if (! $result->isAllowed()) {
                    throw new BookingException($result->message);
                }
                $visit = Booking::whereKey($result->booking->id)->lockForUpdate()->firstOrFail();
                if ($result->action === ScanResult::ACTION_CHECK_IN) {
                    $visit->performCheckIn();
                } elseif ($visit->status !== Booking::STATUS_CHECKED_IN || now()->gt($visit->end_time)) {
                    throw new BookingException('Jadwal akses ruangan Anda telah berakhir.');
                }
                return $visit->setRelation('room', $room);
            }, 3);
        } catch (BookingException $exception) {
            return to_route('scan.kampusku.index')->with('error', $exception->getMessage());
        }
        $until = now()->addSeconds(self::UNLOCK_SECONDS);
        Cache::put('seyven.door.'.$visit->room_id, ['booking' => $visit->id, 'until' => $until->getTimestampMs()], $until);
        return to_route('scan.kampusku.index')->with('success', 'Akses diterima. Pintu '.$visit->room->code.' terbuka.');
    }

    public function checkout(Request $request, Booking $booking): RedirectResponse
    {
        Gate::authorize('scan', Booking::class);
        abort_unless((int) $booking->user_id === (int) $request->user()->id, 403);
        try {
            DB::transaction(function () use ($booking) {
                $visit = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();
                if ($visit->status !== Booking::STATUS_COMPLETED) {
                    $visit->performCheckOut();
                }
            }, 3);
        } catch (BookingException $exception) {
            return to_route('scan.kampusku.index')->with('error', $exception->getMessage());
        }
        return to_route('scan.kampusku.index')->with('success', 'Checkout selesai. Kunjungan Anda telah berakhir.');
    }
}
