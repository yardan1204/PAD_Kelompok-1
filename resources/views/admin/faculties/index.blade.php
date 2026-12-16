@extends('layouts.app')

@section('title', __('Manajemen Fakultas'))
@section('inline_error_fields', 'code,name')

@section('page_header')
    <x-page-header eyebrow="Data master" :title="__('Manajemen Fakultas')" :crumb="__('Manajemen Fakultas')" />
@endsection

@section('content')
    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="min-w-0 lg:col-span-2">
            <div class="cs-table-wrap cs-table-wrap-stack" role="region" aria-label="Daftar fakultas" tabindex="0">
                <table class="cs-table cs-table-stack">
                    <thead>
                        <tr>
                            <th scope="col">Fakultas</th>
                            <th scope="col" class="text-right">Program studi</th>
                            <th scope="col" class="text-right">Ruangan</th>
                            <th scope="col">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($faculties as $faculty)
                            <tr>
                                <th scope="row">
                                    <span class="block">{{ $faculty->name }}</span>
                                    <span class="cs-code">{{ $faculty->code }}</span>
                                </th>
                                <td data-label="Program studi" class="cs-cell-num">{{ $faculty->program_studies_count }}</td>
                                <td data-label="Ruangan" class="cs-cell-num">{{ $faculty->rooms_count }}</td>
                                <td data-label="Tindakan">
                                    <div class="cs-actions">
                                        <a href="{{ route('admin.faculties.edit', $faculty) }}" class="cs-btn cs-btn-secondary cs-btn-sm">
                                            Kelola<span class="sr-only"> {{ $faculty->name }}</span>
                                        </a>
                                        @if ($faculty->program_studies_count === 0 && $faculty->rooms_count === 0)
                                            <x-route-form route="admin.faculties.destroy" :params="$faculty" :confirm="'Hapus fakultas ' . $faculty->name . '?'">
                                                <button type="submit" class="cs-btn cs-btn-danger cs-btn-sm">Hapus<span class="sr-only"> {{ $faculty->name }}</span></button>
                                            </x-route-form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4"><x-empty-state title="Belum ada fakultas" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-6">{{ $faculties->links() }}</div>
        </div>

        <x-route-form route="admin.faculties.store" class="cs-card cs-card-body space-y-4" data-cs-validate>
            <h2 class="cs-card-title">Tambah fakultas</h2>
            @include('admin.faculties.partials.form', ['faculty' => null])
            <button type="submit" class="cs-btn cs-btn-primary">Tambah fakultas</button>
        </x-route-form>
    </div>
@endsection
