@extends('layouts.app')

@section('title', __('Manajemen Gedung'))
@section('inline_error_fields', 'name')

@section('page_header')
    <x-page-header eyebrow="Data master" :title="__('Manajemen Gedung')" :crumb="__('Manajemen Gedung')" />
@endsection

@section('content')
    <div class="grid items-start gap-6 lg:grid-cols-3">
        <div class="min-w-0 lg:col-span-2">
            <div class="cs-table-wrap cs-table-wrap-stack" role="region" aria-label="Daftar gedung" tabindex="0">
                <table class="cs-table cs-table-stack">
                    <thead>
                        <tr>
                            <th scope="col">Nama gedung</th>
                            <th scope="col" class="text-right">Ruangan</th>
                            <th scope="col">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($buildings as $building)
                            <tr>
                                <th scope="row">{{ $building->name }}</th>
                                <td data-label="Ruangan" class="cs-cell-num">{{ $building->rooms_count }}</td>
                                <td data-label="Tindakan">
                                    <div class="cs-actions">
                                        <a href="{{ route('buildings.edit', $building) }}" class="cs-btn cs-btn-secondary cs-btn-sm">
                                            Ubah<span class="sr-only"> {{ $building->name }}</span>
                                        </a>
                                        @if ($building->rooms_count === 0)
                                            <x-route-form route="buildings.destroy" :params="$building" :confirm="'Hapus gedung ' . $building->name . '?'">
                                                <button type="submit" class="cs-btn cs-btn-danger cs-btn-sm">Hapus<span class="sr-only"> {{ $building->name }}</span></button>
                                            </x-route-form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3"><x-empty-state title="Belum ada gedung" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-6">{{ $buildings->links() }}</div>
        </div>

        <x-route-form route="buildings.store" class="cs-card cs-card-body space-y-4" data-cs-validate>
            <h2 class="cs-card-title">Tambah gedung</h2>
            @include('buildings.partials.form', ['building' => null])
            <button type="submit" class="cs-btn cs-btn-primary">Tambah</button>
        </x-route-form>
    </div>
@endsection
