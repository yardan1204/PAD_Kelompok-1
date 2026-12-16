@props(['title', 'eyebrow' => null, 'subtitle' => null, 'crumb' => null])

<header {{ $attributes->class(['mb-6']) }}>
    <div class="cs-heading-row">
        <div class="min-w-0">
            @if ($eyebrow)
                <p class="cs-eyebrow">{{ $eyebrow }}</p>
            @endif
            <h1 id="page-title" class="cs-page-title">{{ $title }}</h1>
        </div>

        <nav aria-label="Breadcrumb">
            <ol class="cs-breadcrumb">
                <li><a href="{{ route('dashboard') }}">Home</a></li>
                <li aria-current="page"><x-icon name="chevron-right" /> {{ $crumb ?? rtrim($title, '.') }}</li>
            </ol>
        </nav>
    </div>

    @if ($subtitle || isset($actions))
        <div class="cs-heading-row">
            @if ($subtitle)
                <p class="cs-page-description">{{ $subtitle }}</p>
            @endif
            @isset($actions)
                <div class="cs-page-actions cs-no-print">{{ $actions }}</div>
            @endisset
        </div>
    @endif
</header>
