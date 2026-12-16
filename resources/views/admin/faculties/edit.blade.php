@extends('layouts.app')

@section('title', $faculty->name)
@section('inline_error_fields', 'code,name,program_code,program_name')

@section('page_header')
    <x-page-header eyebrow="Data master" :title="$faculty->name" :crumb="__('Manajemen Fakultas')">
        <x-slot:actions>
            <a href="{{ route('admin.faculties.index') }}" class="cs-btn cs-btn-secondary">Kembali ke daftar fakultas</a>
        </x-slot:actions>
    </x-page-header>
@endsection

@section('content')
    <div class="grid items-start gap-6 lg:grid-cols-3">
        <section class="min-w-0 space-y-4 lg:col-span-2" aria-labelledby="program-studies-heading">
            <h2 id="program-studies-heading" class="cs-section-title">Program studi</h2>
            <div class="cs-table-wrap cs-table-wrap-stack" role="region" aria-labelledby="program-studies-heading" tabindex="0">
                <table class="cs-table cs-table-stack">
                    <thead>
                        <tr>
                            <th scope="col">Program studi</th>
                            <th scope="col">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($programStudies as $programStudy)
                            <tr>
                                <th scope="row">
                                    <span class="block">{{ $programStudy->name }}</span>
                                    <span class="cs-code">{{ $programStudy->code }}</span>
                                </th>
                                <td data-label="Tindakan">
                                    <x-route-form route="admin.faculties.program-studies.destroy" :params="[$faculty, $programStudy]"
                                                  :confirm="'Hapus program studi ' . $programStudy->name . '?'">
                                        <button type="submit" class="cs-btn cs-btn-danger cs-btn-sm">Hapus<span class="sr-only"> {{ $programStudy->name }}</span></button>
                                    </x-route-form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="2"><x-empty-state title="Belum ada program studi" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $programStudies->links() }}

            <x-route-form route="admin.faculties.program-studies.store" :params="$faculty" class="cs-card cs-card-body space-y-4" data-cs-validate>
                <h3 class="cs-card-title">Tambah program studi</h3>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="program_code" class="cs-form-label">Kode program studi</label>
                        <input id="program_code" name="program_code" class="cs-form-control" required maxlength="30"
                               value="{{ old('program_code') }}"
                               @error('program_code') aria-invalid="true" aria-describedby="program_code-error" @enderror>
                        <x-field-error for="program_code" />
                    </div>
                    <div>
                        <label for="program_name" class="cs-form-label">Nama program studi</label>
                        <input id="program_name" name="program_name" class="cs-form-control" required maxlength="150"
                               value="{{ old('program_name') }}"
                               @error('program_name') aria-invalid="true" aria-describedby="program_name-error" @enderror>
                        <x-field-error for="program_name" />
                    </div>
                </div>
                <button type="submit" class="cs-btn cs-btn-primary">Tambah program studi</button>
            </x-route-form>
        </section>

        <x-route-form route="admin.faculties.update" :params="$faculty" class="cs-card cs-card-body space-y-4" data-cs-validate>
            <h2 class="cs-card-title">Ubah fakultas</h2>
            @include('admin.faculties.partials.form')
            <button type="submit" class="cs-btn cs-btn-primary">Simpan fakultas</button>
        </x-route-form>
    </div>
@endsection
