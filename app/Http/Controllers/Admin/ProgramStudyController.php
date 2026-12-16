<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AcademicUnit;
use App\Models\ProgramStudy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ProgramStudyController extends Controller
{
    public function store(Request $request, AcademicUnit $faculty): RedirectResponse
    {
        $data = $request->validate([
            'program_code' => [
                'required', 'string', 'max:30',
                Rule::unique('program_studies', 'code')->where('academic_unit_id', $faculty->id),
            ],
            'program_name' => ['required', 'string', 'max:150'],
        ], [
            'program_code.required' => 'Kode program studi wajib diisi.',
            'program_code.unique' => 'Kode program studi sudah digunakan di fakultas ini.',
            'program_name.required' => 'Nama program studi wajib diisi.',
        ]);

        $faculty->programStudies()->create(['code' => $data['program_code'], 'name' => $data['program_name']]);

        return redirect()->route('admin.faculties.edit', $faculty)->with('success', 'Program studi berhasil ditambahkan.');
    }

    public function destroy(AcademicUnit $faculty, ProgramStudy $programStudy): RedirectResponse
    {
        $programStudy->delete();

        return redirect()->route('admin.faculties.edit', $faculty)->with('success', 'Program studi berhasil dihapus.');
    }
}
