@props([
    'variant' => 'neutral',
    'icon' => null,
])

@php
    $variantClass = match ($variant) {
        'pass' => 'nb-badge-pass',
        'warning' => 'nb-badge-warning',
        'fail' => 'nb-badge-fail',
        'info' => 'nb-badge-info',
        'primary' => 'nb-badge-primary',
        default => 'nb-badge-neutral',
    };

    $resolvedIcon = $icon ?? match ($variant) {
        'pass' => 'bi-check-circle-fill',
        'warning' => 'bi-exclamation-triangle-fill',
        'fail' => 'bi-x-circle-fill',
        'info' => 'bi-info-circle-fill',
        default => 'bi-dot',
    };
@endphp

<span {{ $attributes->merge(['class' => "nb-badge {$variantClass}"]) }}>
    @if ($resolvedIcon)
        <i class="bi {{ $resolvedIcon }}" aria-hidden="true"></i>
    @endif
    <span>{{ $slot }}</span>
</span>
