<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Http\Requests\ScheduleIndexRequest;
use App\Http\Requests\StoreScheduleRequest;
use App\Http\Requests\UpdateScheduleRequest;
use App\Models\Room;
use App\Models\Schedule;
use App\Services\CalendarService;
use App\Services\ScheduleService;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Controller untuk mengelola jadwal resmi perkuliahan dan praktikum.
 * Jadwal ini menjadi dasar perhitungan scheduled utilization pada ruangan.
 * Cek bentrok (D2) ada di ScheduleService.
 */
class ScheduleController extends Controller
{
    public function __construct(
        private readonly ScheduleService $scheduleService
    ) {
    }

    /**
     * Menampilkan daftar jadwal perkuliahan/praktikum terurut berdasarkan waktu mulai,
     * beserta daftar ruang untuk form tambah jadwal (A5 / BE-03).
     * Kalender bulanan: ?month=YYYY-MM, ?date=YYYY-MM-DD (detail minggu tanggal itu), ?room_id=.
     */
    public function index(ScheduleIndexRequest $request, CalendarService $calendar): View
    {
        $schedules = Schedule::with('room')
            ->orderBy('start_time')
            ->paginate(10);

        $roomId = $request->roomId();
        $month = $request->month();
        // Detail kegiatan: tanggal terpilih, atau hari ini bila bulan berjalan, atau tanggal 1.
        $selectedDate = $request->selectedDate()
            ?? ($month->isSameMonth(now()) ? now()->startOfDay() : $month);

        return view('schedules.index', [
            'schedules' => $schedules,
            'rooms' => Room::orderBy('name')->get(),
            'calendarRooms' => Room::orderBy('code')->orderBy('name')->get(['id', 'code', 'name']),
            'month' => $calendar->month($month, $roomId),
            'selectedDate' => $selectedDate,
            'dateInput' => $request->selectedDate()?->toDateString(),
            'roomId' => $roomId,
            'countLabels' => CalendarService::COUNT_LABELS,
            // Detail: minggu dari tanggal terpilih (jadwal kuliah + peminjaman disetujui per hari).
            'week' => $calendar->week($selectedDate, $roomId),
            'eventTypes' => CalendarService::TYPE_LABELS,
        ]);
    }

    /**
     * Menyimpan jadwal baru dengan status default 'scheduled'.
     */
    public function store(
        StoreScheduleRequest $request
    ): RedirectResponse {
        try {
            $this->scheduleService->create($request->validated());
        } catch (BookingException $exception) {
            return back()->withInput()->withErrors($exception->toErrors());
        } catch (QueryException $exception) {
            report($exception);

            return back()->withInput()
                ->with('error', 'Jadwal gagal disimpan. Coba lagi beberapa saat lagi.');
        }

        return redirect()
            ->route('schedules.index')
            ->with(
                'success',
                'Jadwal berhasil ditambahkan.'
            );
    }

    public function edit(Schedule $schedule): View
    {
        Gate::authorize('update', $schedule);

        return view('schedules.edit', [
            'schedule' => $schedule,
            'rooms' => Room::orderBy('name')->get(),
        ]);
    }

    public function update(UpdateScheduleRequest $request, Schedule $schedule): RedirectResponse
    {
        try {
            $this->scheduleService->update($schedule, $request->validated());
        } catch (BookingException $exception) {
            return back()->withInput()->withErrors($exception->toErrors());
        } catch (QueryException $exception) {
            report($exception);

            return back()->withInput()
                ->with('error', 'Perubahan jadwal gagal disimpan. Coba lagi beberapa saat lagi.');
        }

        return redirect()
            ->route('schedules.index')
            ->with('success', 'Jadwal berhasil diperbarui.');
    }

    public function cancel(Schedule $schedule): RedirectResponse
    {
        Gate::authorize('update', $schedule);

        $this->scheduleService->cancel($schedule);

        return redirect()
            ->route('schedules.index')
            ->with('success', "Jadwal {$schedule->title} dibatalkan.");
    }

    public function destroy(Schedule $schedule): RedirectResponse
    {
        Gate::authorize('delete', $schedule);

        $schedule->delete();

        return redirect()
            ->route('schedules.index')
            ->with('success', 'Jadwal berhasil dihapus.');
    }
}
