{{-- Jelajahi Ruangan (rooms.index, semua user) — referensi 02-mhs-jelajahi-ruangan / 13-pengelola-jelajahi-ruangan.
     Variabel dari RoomController@index:
       $rooms          paginator Room 12/halaman (relasi academicUnit & facilities, bookings_count), withQueryString()
       $liveStatuses   [room_id => available|booked|occupied|maintenance] (RoomStatusService)
       $filters        ['q', 'type', 'min_capacity', 'facility', 'unit'] nilai filter aktif (E4)
       $sort           urutan aktif (name | capacity | popular); $sortLabels Room::SORT_LABELS
       $types          Room::TYPE_LABELS (kunci => label)
       $units          AcademicUnit (id, code, name) untuk badge unit terfilter & chip
       $facets         RoomFacetService::facets(): types/units/facilities [{value,label,count}] (jumlah tanpa dimensinya
                       sendiri; opsi 0 di bawah & nonaktif kecuali sedang terpilih), capacity[min,max], total
       $facilityNames  nama fasilitas (kontrak lama view)
     "Cari ruangan" = <x-search-combobox source="rooms">: fokus/klik -> pencarian terakhir + "Semua ruangan (N)"
     (GET rooms.suggest, 20 per halaman, dimuat saat di-scroll, sesuai filter lain); mengetik -> saran toleran
     (huruf besar/kecil, spasi/tanda hubung/titik, singkatan). Tanpa JS tetap input pencarian GET biasa.
     Jenis, Unit, Fasilitas, Urutkan diterapkan otomatis (data-auto-submit + navigasi SPA); tombol "Cari" untuk
     kata kunci & Peserta. Facets diambil ulang dari GET rooms.facets saat Peserta/kata kunci diubah.
     Urutan (sort) ikut form filter lewat atribut form="rooms-filter".
     Chip filter aktif bisa dihapus satu per satu; semua filter lewat query string dan bertahan saat paginasi.
     Kelola ruang (ubah/hapus/fasilitas) ada di Ruangan & Foto (rooms.manage). --}}
@extends('layouts.app')

@section('title', 'Jelajahi Ruangan')

@php
    $filters = $filters ?? [];
    $sort = $sort ?? 'name';
    $activeFilters = collect($filters)->filter(fn ($value) => filled($value));
    $hasFilters = $activeFilters->isNotEmpty();
    // Query string saat ini (urutan non-bawaan ikut dibawa saat menghapus satu filter / reset).
    $currentQuery = $activeFilters->all() + ($sort !== 'name' ? ['sort' => $sort] : []);
    $resetUrl = route('rooms.index', $sort !== 'name' ? ['sort' => $sort] : []);
    $activeUnit = ($units ?? collect())->firstWhere('id', $filters['unit'] ?? null);
    $chipLabels = [
        'q' => fn ($v) => "Kata kunci: {$v}",
        'type' => fn ($v) => 'Jenis: ' . ($types[$v] ?? $v),
        'unit' => fn ($v) => 'Unit: ' . ($activeUnit?->name ?? $v),
        'min_capacity' => fn ($v) => "Peserta ≥ {$v}",
        'facility' => fn ($v) => "Fasilitas: {$v}",
    ];
@endphp

@section('page_header')
    <x-page-header eyebrow="Ruang untuk kegiatan Anda" title="Jelajahi laboratorium." crumb="Jelajahi Ruangan"
                   subtitle="Temukan fasilitas dan kapasitas yang sesuai, lalu periksa jadwalnya.">
        <x-slot:actions>
            <a href="{{ route('schedules.index') }}" class="cs-btn cs-btn-secondary">Lihat Jadwal</a>
        </x-slot:actions>
    </x-page-header>
@endsection

@section('content')
    {{-- Filter (E4): GET query string, bertahan saat paginasi --}}
    {{-- "Reset filter" ada di baris chip filter aktif (di bawah), agar kolom filter tetap satu baris. --}}
    <x-filter-bar id="rooms-filter" :action="route('rooms.index')" :cols="6" label="Filter ruang"
                  data-spa-submit data-facets-endpoint="{{ route('rooms.facets') }}">
        <x-search-combobox class="md:col-span-2" id="filter-q" name="q" label="Cari ruangan" source="rooms"
                           :endpoint="route('rooms.suggest')" recent-key="cs-recent-room-searches"
                           :value="$filters['q'] ?? ''" placeholder="Nama, kode, jenis, unit, atau fasilitas…" />
        <div>
            <label for="filter-type" class="cs-form-label">Jenis</label>
            <select id="filter-type" name="type" class="cs-form-control" data-auto-submit data-facet="types">
                <option value="">Semua jenis</option>
                @foreach ($facets['types'] as $option)
                    @php $selected = ($filters['type'] ?? null) === $option['value']; @endphp
                    <option value="{{ $option['value'] }}" @selected($selected) @disabled($option['count'] === 0 && ! $selected)>{{ $option['label'] }} ({{ $option['count'] }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter-unit" class="cs-form-label">Unit / Gedung</label>
            <select id="filter-unit" name="unit" class="cs-form-control" data-auto-submit data-facet="units">
                <option value="">Semua unit</option>
                @foreach ($facets['units'] as $option)
                    @php $selected = ($filters['unit'] ?? null) === $option['value']; @endphp
                    <option value="{{ $option['value'] }}" @selected($selected) @disabled($option['count'] === 0 && ! $selected)>{{ $option['label'] }} ({{ $option['count'] }})</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="filter-capacity" class="cs-form-label">Peserta</label>
            <input id="filter-capacity" name="min_capacity" type="number" min="1" step="1" inputmode="numeric"
                   value="{{ $filters['min_capacity'] ?? '' }}" class="cs-form-control" data-facet-capacity
                   @if ($facets['capacity']['max']) max="{{ $facets['capacity']['max'] }}" placeholder="Maks. {{ $facets['capacity']['max'] }}"
                   @else placeholder="Jumlah" @endif>
        </div>
        <x-search-combobox id="filter-facility-search" label="Fasilitas" source="select" select="filter-facility"
                           :min-chars="0" placeholder="Semua fasilitas">
            <select id="filter-facility" name="facility" class="cs-form-control" data-auto-submit data-facet="facilities">
                <option value="" data-label="">Semua fasilitas</option>
                @foreach ($facets['facilities'] as $option)
                    @php $selected = ($filters['facility'] ?? null) === $option['value']; @endphp
                    <option value="{{ $option['value'] }}" data-label="{{ $option['label'] }}" @selected($selected) @disabled($option['count'] === 0 && ! $selected)>{{ $option['label'] }} ({{ $option['count'] }})</option>
                @endforeach
            </select>
        </x-search-combobox>
    </x-filter-bar>

    <section aria-labelledby="rooms-heading">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap items-center gap-2">
                <h2 id="rooms-heading" class="text-ink-soft" aria-live="polite" data-spa-announce data-facet-total>
                    {{ $rooms->total() }} ruangan ditemukan{{ filled($filters['q'] ?? null) ? " untuk '{$filters['q']}'" : '' }}
                </h2>
                @if ($activeUnit)
                    <span class="cs-badge" data-status="completed">{{ $activeUnit->name }}</span>
                @endif
            </div>
            <div class="flex items-center gap-2 cs-no-print">
                <label for="rooms-sort" class="text-sm text-ink-soft">Urutkan</label>
                <select id="rooms-sort" name="sort" form="rooms-filter" class="cs-form-control w-auto" data-auto-submit>
                    @foreach ($sortLabels ?? [] as $value => $label)
                        <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <noscript><button type="submit" form="rooms-filter" class="cs-btn cs-btn-secondary cs-btn-sm">Terapkan</button></noscript>
            </div>
        </div>

        @if ($hasFilters)
            <ul class="cs-chips mb-4" aria-label="Filter aktif">
                @foreach ($activeFilters as $key => $value)
                    <li>
                        <a href="{{ route('rooms.index', \Illuminate\Support\Arr::except($currentQuery, $key)) }}" class="cs-chip"
                           aria-label="Hapus filter {{ $chipLabels[$key]($value) }}">
                            {{ $chipLabels[$key]($value) }} <span aria-hidden="true">×</span>
                        </a>
                    </li>
                @endforeach
                <li><a href="{{ $resetUrl }}" class="cs-link text-sm">Reset filter</a></li>
            </ul>
        @endif

        @if ($rooms->isEmpty())
            <div class="cs-card">
                @if ($hasFilters)
                    <x-empty-state title="Tidak ada ruangan yang cocok" text="Ubah kata kunci atau kurangi filter untuk melihat lebih banyak ruangan.">
                        <a href="{{ $resetUrl }}" class="cs-btn cs-btn-secondary">Reset filter</a>
                    </x-empty-state>
                @else
                    <x-empty-state title="Belum ada ruangan" text="Data ruang menjadi dasar jadwal, peminjaman, dan perhitungan utilisasi.">
                        @can('create', \App\Models\Room::class)
                            <a href="{{ route('rooms.create') }}" class="cs-btn cs-btn-primary">Tambah Ruang</a>
                        @endcan
                    </x-empty-state>
                @endif
            </div>
        @else
            <div class="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
                @foreach ($rooms as $room)
                    <x-room-card :room="$room" :live-status="$liveStatuses[$room->id] ?? 'available'" />
                @endforeach
            </div>
        @endif

        <div class="mt-6">{{ $rooms->links() }}</div>
    </section>
@endsection
