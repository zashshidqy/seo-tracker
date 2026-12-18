@props([
    'size' => 'md',
    'alt' => 'Logo '.config('app.name', 'SEO TRACKER'),
])

@php
    $pixelSizes = [
        'sm' => 36,
        'md' => 40,
        'lg' => 44,
    ];

    $resolvedSize = $pixelSizes[$size] ?? 40;

    $sizeClass = match ($size) {
        'sm' => 'nb-brand-mark-sm',
        'lg' => 'nb-brand-mark-lg',
        default => '',
    };
@endphp

<span {{ $attributes->merge(['class' => trim('nb-brand-mark '.$sizeClass)]) }}>
    <img
        src="{{ asset('images/branding/logo-mark.jpg') }}"
        alt="{{ $alt }}"
        width="{{ $resolvedSize }}"
        height="{{ $resolvedSize }}"
        decoding="async"
        class="nb-brand-logo"
    >
</span>
