@props([
    'variant' => 'default',
    'size' => 'md',
    'type' => 'button',
    'href' => null,
    'icon' => null,
    'loadingText' => null,
])

@php
    $variantClass = match ($variant) {
        'primary' => 'btn-nb-primary',
        'secondary' => 'btn-nb-secondary',
        'outline' => 'btn-nb-outline',
        'ghost' => 'btn-nb-ghost',
        'support' => 'btn-nb-support',
        'danger' => 'btn-nb-danger',
        default => '',
    };

    $sizeClass = $size === 'sm' ? 'btn-nb-sm' : '';
    $classes = trim("btn-nb {$variantClass} {$sizeClass}");
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icon)
            <i class="bi {{ $icon }}" aria-hidden="true"></i>
        @endif
        <span>{{ $slot }}</span>
    </a>
@else
    <button
        type="{{ $type }}"
        @if ($loadingText) data-loading-text="{{ $loadingText }}" @endif
        {{ $attributes->merge(['class' => $classes]) }}
    >
        @if ($icon)
            <i class="bi {{ $icon }}" aria-hidden="true"></i>
        @endif
        <span>{{ $slot }}</span>
    </button>
@endif
