@props(['name'])
@php
    $aliases = [
        'home' => 'house',
        'academic' => 'graduation-cap',
        'chart' => 'chart-no-axes-column',
        'qr' => 'qr-code',
        'alert' => 'triangle-alert',
        'close' => 'x',
        'logout' => 'log-out',
        'help' => 'circle-question-mark',
        'door' => 'door-open',
        'check-circle' => 'circle-check',
        'building' => 'building-2',
    ];
@endphp
<svg {{ $attributes->merge(['class' => 'cs-icon', 'width' => 20, 'height' => 20]) }}
     viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
     stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    <use href="{{ asset('images/lucide.svg') }}#{{ $aliases[$name] ?? $name }}" />
</svg>
