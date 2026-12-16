@props(['label', 'value', 'caption' => null, 'icon' => 'info', 'tone' => null])

<div {{ $attributes->class(['cs-stat-card']) }}>
    <dt class="cs-stat-card-label">{{ $label }}</dt>
    <dd class="cs-icon-chip" aria-hidden="true" @if ($tone) data-status="{{ $tone }}" @endif><x-icon :name="$icon" /></dd>
    <dd class="cs-stat-card-value"><span>{{ $value }}</span>
        @if ($caption)<span class="cs-stat-card-caption">{{ $caption }}</span>@endif
    </dd>
</div>
