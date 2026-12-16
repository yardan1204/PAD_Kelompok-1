<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicUnit;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FacultyController extends Controller
{
    public function index(): View
    {
        return view('admin.faculties.index', [
            'faculties' => AcademicUnit::withCount(['rooms', 'programStudies'])->orderBy('name')->paginate(15),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $faculty = AcademicUnit::create($this->validated($request));

        return redirect()->route('admin.faculties.edit', $faculty)->with('success', 'Fakultas berhasil ditambahkan.');
    }

    public function edit(AcademicUnit $faculty): View
    {
        return view('admin.faculties.edit', [
            'faculty' => $faculty,
            'programStudies' => $faculty->programStudies()->orderBy('name')->paginate(15),
        ]);
    }

    public function update(Request $request, AcademicUnit $faculty): RedirectResponse
    {
        $faculty->update($this->validated($request, $faculty));

        return redirect()->route('admin.faculties.edit', $faculty)->with('success', 'Fakultas berhasil diperbarui.');
    }

    public function destroy(AcademicUnit $faculty): RedirectResponse
    {
        $message = 'Fakultas masih memiliki ruangan atau program studi.';
        if ($this->hasDependencies($faculty)) {
            return back()->with('error', $message);
        }

        try {
            $faculty->delete();
        } catch (QueryException $exception) {
            if ($this->hasDependencies($faculty)) {
                return back()->with('error', $message);
            }

            throw $exception;
        }

        return redirect()->route('admin.faculties.index')->with('success', 'Fakultas berhasil dihapus.');
    }

    private function hasDependencies(AcademicUnit $faculty): bool
    {
        return $faculty->rooms()->exists() || $faculty->programStudies()->exists();
    }

    private function validated(Request $request, ?AcademicUnit $faculty = null): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:30', Rule::unique('academic_units', 'code')->ignore($faculty?->id)],
            'name' => ['required', 'string', 'max:150'],
        ], [
            'code.required' => 'Kode fakultas wajib diisi.',
            'code.unique' => 'Kode fakultas sudah digunakan.',
            'name.required' => 'Nama fakultas wajib diisi.',
        ]);
    }
}
