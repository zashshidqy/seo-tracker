@props([
    'variant' => 'info',
    'title' => null,
    'icon' => null,
])

@php
    $variantClass = match ($variant) {
        'pass' => 'nb-alert-pass',
        'warning' => 'nb-alert-warning',
        'fail' => 'nb-alert-fail',
        default => 'nb-alert-info',
    };

    $resolvedIcon = $icon ?? match ($variant) {
        'pass' => 'bi-check-circle-fill',
        'warning' => 'bi-exclamation-triangle-fill',
        'fail' => 'bi-exclamation-octagon-fill',
        default => 'bi-info-circle-fill',
    };

    $role = in_array($variant, ['fail', 'warning'], true) ? 'alert' : 'status';
@endphp

<div {{ $attributes->merge(['class' => "nb-alert {$variantClass}", 'role' => $role]) }}>
    <i class="bi {{ $resolvedIcon }} fs-5 flex-shrink-0" aria-hidden="true"></i>
    <div class="min-w-0 flex-grow-1">
        @if ($title)
            <div class="fw-bold mb-1">{{ $title }}</div>
        @endif
        <div>{{ $slot }}</div>
    </div>
</div>
