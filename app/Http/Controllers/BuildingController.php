<?php

namespace App\Http\Controllers;

use App\Models\Building;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class BuildingController extends Controller
{
    public function index(): View
    {
        return view('buildings.index', [
            'buildings' => Building::withCount('rooms')->orderBy('name')->paginate(15),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Building::create($this->validated($request));

        return redirect()->route('buildings.index')->with('success', 'Gedung berhasil ditambahkan.');
    }

    public function edit(Building $building): View
    {
        return view('buildings.edit', ['building' => $building]);
    }

    public function update(Request $request, Building $building): RedirectResponse
    {
        $building->update($this->validated($request, $building));

        return redirect()->route('buildings.index')->with('success', 'Gedung berhasil diperbarui.');
    }

    public function destroy(Building $building): RedirectResponse
    {
        $inUse = 'Gedung masih memiliki ruangan. Pindahkan ruangan ke gedung lain terlebih dahulu.';
        if ($building->rooms()->exists()) {
            return back()->with('error', $inUse);
        }

        try {
            $building->delete();
        } catch (QueryException $exception) {
            if ($building->rooms()->exists()) {
                return back()->with('error', $inUse);
            }

            throw $exception;
        }

        return redirect()->route('buildings.index')->with('success', 'Gedung berhasil dihapus.');
    }

    private function validated(Request $request, ?Building $building = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('buildings', 'name')->ignore($building?->id)],
        ], [
            'name.required' => 'Nama gedung wajib diisi.',
            'name.max' => 'Nama gedung maksimal 100 karakter.',
            'name.unique' => 'Nama gedung sudah digunakan.',
        ]);
    }
}
