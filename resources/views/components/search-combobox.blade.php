{{-- Combobox pencarian (pola ARIA combobox + listbox), diaktifkan campus-space.js ([data-search-combobox]).
     Dua mode:
     - Teks (tanpa prop select): <input name=..> tetap terkirim lewat form GET seperti biasa; JS menambah dropdown saran.
         <x-search-combobox id="filter-q" name="q" label="Cari ruangan" source="rooms" :endpoint="route('rooms.suggest')"
                            recent-key="cs-recent-room-searches" :value="$filters['q']" />
     - Select (prop select = id <select> di slot): <select> asli membawa nilai, validasi, dan menjadi fallback tanpa JS;
       bagian combobox tersembunyi sampai JS aktif. Label pemanggil memakai for="{id select}" (JS mengalihkannya ke input).
         source="select"        : menyaring <option> di klien (teks input setelah memilih = data-label opsi).
         source="booking-rooms" : ruang dari bookings.availability (atribut data-start/data-end = id input waktu).
     Props: id (input), source, label, name, value, placeholder, endpoint, select, recentKey, minChars (default 2),
            maxlength (default 100), liveVisible (status tampil sebagai hint; default hanya untuk pembaca layar).
     Slot: default = <select> (mode select); aside = field tambahan di sebelah input (mis. kapasitas minimal).
     Atribut lain (class, data-*) diteruskan ke elemen pembungkus. --}}
@props([
    'id',
    'source',
    'label' => null,
    'name' => null,
    'value' => null,
    'placeholder' => null,
    'endpoint' => null,
    'select' => null,
    'recentKey' => null,
    'minChars' => 2,
    'maxlength' => 100,
    'liveVisible' => false,
])

<div {{ $attributes->class(['cs-combobox']) }} data-search-combobox data-source="{{ $source }}"
     data-min-chars="{{ (int) $minChars }}"
     @if ($endpoint) data-endpoint="{{ $endpoint }}" @endif
     @if ($select) data-select="{{ $select }}" @endif
     @if ($recentKey) data-recent-key="{{ $recentKey }}" @endif>
    @if ($label)
        <label for="{{ $select ?? $id }}" class="cs-form-label">{{ $label }}</label>
    @endif

    <div @class(['cs-combobox-fields' => isset($aside)]) data-combobox-ui @if ($select) hidden @endif>
        <div class="cs-combobox-input">
            <input id="{{ $id }}" type="{{ $select ? 'text' : 'search' }}" class="cs-form-control" data-combobox-input
                   @if ($name && ! $select) name="{{ $name }}" value="{{ $value }}" @endif
                   maxlength="{{ (int) $maxlength }}"
                   @if ($placeholder) placeholder="{{ $placeholder }}" @endif>
            <div id="{{ $id }}-listbox" class="cs-combobox-list" data-combobox-list hidden></div>
        </div>
        {{ $aside ?? '' }}
    </div>

    <p @class(['cs-form-hint' => $liveVisible, 'sr-only' => ! $liveVisible]) data-combobox-live aria-live="polite"></p>

    {{ $slot }}
</div>
