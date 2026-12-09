<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreFacilityRequest;
use App\Http\Requests\UpdateFacilityRequest;
use App\Models\Facility;
use App\Models\Room;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Kelola fasilitas (C4): halaman global semua fasilitas (index, filter ruang/status/nama), halaman per ruang
 * (roomIndex: daftar + tambah), ubah, hapus. Khusus pengelola & admin (FacilityPolicy, middleware role).
 */
class FacilityController extends Controller
{
    /**
     * Halaman global "Fasilitas": semua fasilitas, 15/halaman, filter ?room_id=, ?status=, ?q= (nama);
     * ?add_room=ID diarahkan ke halaman fasilitas ruang itu (form tambah).
     * Nilai filter yang tidak valid diabaikan. Room di-eager-load (tanpa N+1).
     */
    public function index(Request $request): View|RedirectResponse
    {
        Gate::authorize('create', Facility::class);

        $rooms = Room::orderBy('code')->get(['id', 'code', 'name']);

        // "Tambah fasilitas" (pilih ruang): form tambah ada di halaman per ruang.
        if ($request->filled('add_room') && ($target = $rooms->firstWhere('id', $request->integer('add_room')))) {
            return redirect()->route('rooms.facilities.index', $target);
        }

        $filters = [
            'room_id' => $rooms->firstWhere('id', $request->integer('room_id'))?->id,
            'status' => array_key_exists((string) $request->query('status'), Facility::STATUS_LABELS) ? (string) $request->query('status') : null,
            'q' => is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 100) : '',
        ];

        $facilities = Facility::query()
            ->with('room:id,code,name')
            ->when($filters['room_id'], fn ($q, $id) => $q->where('room_id', $id))
            ->when($filters['status'], fn ($q, $status) => $q->where('status', $status))
            ->when($filters['q'] !== '', fn ($q) => Room::whereLike($q, 'name', Room::likePattern(Room::normalizeTerm($filters['q'])), 'and'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('facilities.all', [
            'facilities' => $facilities,
            'rooms' => $rooms,
            'filters' => $filters,
            'statuses' => Facility::STATUS_LABELS,
            'hasFilters' => $filters['room_id'] || $filters['status'] || $filters['q'] !== '',
            'totalFacilities' => Facility::count(),
        ]);
    }

    public function roomIndex(Room $room): View
    {
        Gate::authorize('create', Facility::class);

        return view('facilities.index', [
            'room' => $room,
            'facilities' => $room->facilities()->orderBy('name')->get(),
            'statuses' => Facility::STATUS_LABELS,
        ]);
    }

    public function store(StoreFacilityRequest $request, Room $room): RedirectResponse
    {
        $room->facilities()->create($request->validated());

        return redirect()
            ->route('rooms.facilities.index', $room)
            ->with('success', 'Fasilitas berhasil ditambahkan.');
    }

    public function edit(Facility $facility): View
    {
        Gate::authorize('update', $facility);

        return view('facilities.edit', [
            'facility' => $facility->load('room'),
            'statuses' => Facility::STATUS_LABELS,
        ]);
    }

    public function update(UpdateFacilityRequest $request, Facility $facility): RedirectResponse
    {
        $facility->update($request->validated());

        return redirect()
            ->route('rooms.facilities.index', $facility->room_id)
            ->with('success', 'Fasilitas berhasil diperbarui.');
    }

    public function destroy(Facility $facility): RedirectResponse
    {
        Gate::authorize('delete', $facility);

        $roomId = $facility->room_id;
        $facility->delete();

        return redirect()
            ->route('rooms.facilities.index', $roomId)
            ->with('success', 'Fasilitas berhasil dihapus.');
    }
}
