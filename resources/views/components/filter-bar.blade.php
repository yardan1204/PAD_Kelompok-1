{{-- Kartu filter (GET): field di slot, tombol kirim, dan tautan Reset bila ada filter aktif.
     Nilai field diisi halaman pemakai dari variabel controller (mis. $filters) agar tetap terisi setelah submit.
     Props: action (URL), cols (jumlah kolom field di desktop, default 4), submit (teks tombol), reset (URL reset, opsional),
            active (bool, tampilkan Reset), label (aria-label form), resetLabel (teks tautan reset, default "Reset"),
            autoApply (bool: filter diterapkan otomatis oleh JS, tombol kirim hanya di <noscript>).
     Contoh:
       <x-filter-bar :action="route('rooms.index')" :reset="route('rooms.index')" :active="$hasFilters" label="Filter ruang">
           ...field...
       </x-filter-bar> --}}
@props(['action', 'cols' => 4, 'submit' => 'Cari', 'reset' => null, 'active' => false, 'label' => 'Filter', 'resetLabel' => 'Reset', 'autoApply' => false])

<form method="GET" action="{{ $action }}" role="search" aria-label="{{ $label }}"
      style="--cs-filter-cols: {{ (int) $cols }}" {{ $attributes->class(['cs-filter-bar', 'cs-no-print']) }}>
    {{ $slot }}

    <div class="cs-filter-bar-actions">
        @if ($autoApply)
            <noscript><button type="submit" class="cs-btn cs-btn-primary">{{ $submit }}</button></noscript>
        @else
            <button type="submit" class="cs-btn cs-btn-primary">{{ $submit }}</button>
        @endif
        @if ($reset && $active)
            <a href="{{ $reset }}" class="cs-btn cs-btn-ghost">{{ $resetLabel }}</a>
        @endif
    </div>
</form>
