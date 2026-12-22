@props([
    'label',
    'value' => '—',
    'icon' => null,
    'meta' => null,
    'source' => null,
    'accent' => 'none',
    'muted' => false,
])

@php
    $accentClass = match ($accent) {
        'primary' => 'nb-metric-card-primary',
        'secondary' => 'nb-metric-card-secondary',
        'support' => 'nb-metric-card-support',
        default => '',
    };
@endphp

<div {{ $attributes->merge(['class' => trim("nb-metric-card {$accentClass}")]) }}>
    <div class="nb-metric-label">
        <span class="min-w-0">{{ $label }}</span>
        @if ($icon)
            <span class="nb-metric-icon" aria-hidden="true">
                <i class="bi {{ $icon }}"></i>
            </span>
        @endif
    </div>

    <div class="d-flex align-items-baseline justify-content-between gap-2 min-w-0">
        <div class="nb-metric-value {{ $muted ? 'text-muted' : '' }}">{{ $value }}</div>
        @isset($comparison)
            <div class="flex-shrink-0">{{ $comparison }}</div>
        @endisset
    </div>

    @if ($meta || $source)
        <div class="nb-metric-meta d-flex flex-wrap align-items-center justify-content-between gap-1">
            @if ($meta)
                <span class="min-w-0">{{ $meta }}</span>
            @endif
            @if ($source)
                <span class="fw-semibold text-dark">{{ $source }}</span>
            @endif
        </div>
    @endif
</div>
