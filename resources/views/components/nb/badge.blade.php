@props([
    'variant' => 'neutral',
    'icon' => null,
])

@php
    $variantClass = match ($variant) {
        'pass', 'success' => 'nb-badge-pass',
        'warning' => 'nb-badge-warning',
        'fail', 'danger' => 'nb-badge-fail',
        'info' => 'nb-badge-info',
        'primary' => 'nb-badge-primary',
        default => 'nb-badge-neutral',
    };

    $resolvedIcon = $icon ?? match ($variant) {
        'pass', 'success' => 'bi-check-circle-fill',
        'warning' => 'bi-exclamation-triangle-fill',
        'fail', 'danger' => 'bi-x-circle-fill',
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
