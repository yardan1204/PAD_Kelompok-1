{{-- Fasilitas (facilities.index, pengelola/admin): semua fasilitas di semua ruang.
     Variabel dari FacilityController@index:
       $facilities      paginator Facility 15/halaman (relasi room), urut nama; query string ikut paginasi
       $rooms           Room (id, code, name) urut kode — filter Ruang & pilihan "Tambah fasilitas"
       $filters         ['room_id' => ?int, 'status' => ?string, 'q' => string] (nilai tidak valid diabaikan)
       $statuses        Facility::STATUS_LABELS (available => Baik, damaged => Rusak, maintenance => Perawatan)
       $hasFilters      bool;  $totalFacilities  jumlah semua fasilitas (membedakan "belum ada" vs "tidak cocok")
     Filter diterapkan otomatis tanpa tombol (form[data-live-results], sama dengan Jelajahi Ruangan): Ruang & Status saat
     diubah, nama setelah jeda ±500 ms atau Enter; hanya #facilities-results yang diganti. Tombol kirim hanya di <noscript>.
     Tambah fasilitas tetap di halaman per ruang: pilih ruang -> ?add_room=ID diarahkan ke rooms.facilities.index.
     Ubah -> facilities.edit; Hapus -> x-route-form confirm (dialog konfirmasi global). --}}
@extends('layouts.app')

@section('title', 'Fasilitas')

@section('page_header')
    <x-page-header eyebrow="Data master" title="Fasilitas." crumb="Fasilitas"
                   subtitle="Jumlah dan kondisi fasilitas di semua ruang. Kelola per ruang lewat tautan nama ruang." />
@endsection

@section('content')
    {{-- Tambah fasilitas: pilih ruang, lalu form tambah di halaman fasilitas ruang itu. --}}
    <form method="GET" action="{{ route('facilities.index') }}" class="cs-card cs-card-body mb-6 flex flex-wrap items-end gap-3 cs-no-print"
          aria-label="Tambah fasilitas ke ruang" data-spa-submit>
        <div class="min-w-64 flex-1">
            <label for="add-room" class="cs-form-label">Tambah fasilitas ke ruang</label>
            <select id="add-room" name="add_room" required class="cs-form-control">
                <option value="">— Pilih ruang —</option>
                @foreach ($rooms as $room)
                    <option value="{{ $room->id }}">{{ $room->code }} — {{ $room->name }}</option>
                @endforeach
            </select>
        </div>
        <button type="submit" class="cs-btn cs-btn-primary">Tambah fasilitas</button>
    </form>

    <x-filter-bar id="facilities-filter" :action="route('facilities.index')" :reset="route('facilities.index')" :active="$hasFilters"
                  :cols="3" label="Filter fasilitas" auto-apply data-live-results="facilities-results"
                  aria-describedby="facilities-filter-hint">
        <div data-min-chars="1">
            <label for="filter-facility-q" class="cs-form-label">Cari nama</label>
            <input id="filter-facility-q" name="q" type="search" value="{{ $filters['q'] }}" maxlength="100" autocomplete="off"
                   placeholder="Contoh: Proyektor" class="cs-form-control" aria-describedby="facilities-filter-hint">
        </div>
        <div>
            <label for="filter-facility-room" class="cs-form-label">Ruang</label>
            <select id="filter-facility-room" name="room_id" class="cs-form-control" aria-describedby="facilities-filter-hint">
                <option value="">Semua ruang</option>
                @foreach ($rooms as $room)
                    <option value="{{ $room->id }}" @selected($filters['room_id'] === $room->id)>{{ $room->code }} — {{ $room->name }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter-facility-status" class="cs-form-label">Status</label>
            <select id="filter-facility-status" name="status" class="cs-form-control" aria-describedby="facilities-filter-hint">
                <option value="">Semua status</option>
                @foreach ($statuses as $value => $label)
                    <option value="{{ $value }}" @selected($filters['status'] === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <p id="facilities-filter-hint" class="cs-form-hint m-0 md:col-span-full">Hasil diperbarui otomatis saat filter diubah.</p>
        <p class="sr-only md:col-span-full" aria-live="polite" data-live-announce></p>
    </x-filter-bar>

    <section aria-labelledby="facilities-heading" id="facilities-results" data-live-region aria-busy="false">
        <h2 id="facilities-heading" class="mb-4 text-ink-soft" data-spa-announce>{{ $facilities->total() }} fasilitas</h2>

        @if ($facilities->isEmpty())
            <div class="cs-card">
                <x-empty-state :title="$totalFacilities === 0 ? 'Belum ada fasilitas.' : 'Tidak ada fasilitas yang cocok dengan filter.'"
                               :text="$totalFacilities === 0 ? 'Tambahkan fasilitas lewat pilihan ruang di atas.' : 'Ubah atau reset filter untuk melihat fasilitas lain.'" />
            </div>
        @else
            <div class="cs-table-wrap cs-table-wrap-stack" role="region" aria-labelledby="facilities-heading" tabindex="0">
                <table class="cs-table cs-table-stack">
                    <caption class="sr-only">
                        Daftar fasilitas semua ruang, halaman {{ $facilities->currentPage() }} dari {{ $facilities->lastPage() }}
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">Nama</th>
                            <th scope="col">Ruang</th>
                            <th scope="col" class="text-right">Jumlah</th>
                            <th scope="col">Status</th>
                            <th scope="col">Tindakan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($facilities as $facility)
                            <tr>
                                <th scope="row">{{ $facility->name }}</th>
                                <td data-label="Ruang">
                                    @if ($facility->room)
                                        <a href="{{ route('rooms.facilities.index', $facility->room) }}" class="cs-link">
                                            <span class="cs-code">{{ $facility->room->code }}</span> {{ $facility->room->name }}
                                        </a>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td data-label="Jumlah" class="cs-cell-num">{{ $facility->getQuantity() }}</td>
                                <td data-label="Status"><x-status-badge :status="$facility->getStatus()" domain="facility" /></td>
                                <td data-label="Tindakan">
                                    <div class="cs-actions">
                                        <a href="{{ route('facilities.edit', $facility) }}" class="cs-btn cs-btn-secondary cs-btn-sm">
                                            Ubah<span class="sr-only"> {{ $facility->name }} di {{ $facility->room?->name }}</span>
                                        </a>
                                        <x-route-form route="facilities.destroy" :params="$facility"
                                                      confirm="Hapus fasilitas {{ $facility->name }} di {{ $facility->room?->name }}?">
                                            <button type="submit" class="cs-btn cs-btn-danger cs-btn-sm">
                                                Hapus<span class="sr-only"> {{ $facility->name }} di {{ $facility->room?->name }}</span>
                                            </button>
                                        </x-route-form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="mt-6">{{ $facilities->links() }}</div>
        @endif
    </section>
@endsection
