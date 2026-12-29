@props([
    'variant' => 'empty',
    'title' => null,
    'description' => null,
    'icon' => null,
])

@php
    $panelClass = match ($variant) {
        'error' => 'nb-state-panel-error',
        'partial' => 'nb-state-panel-partial',
        'unauthorized' => 'nb-state-panel-unauthorized',
        default => '',
    };

    $resolvedIcon = $icon ?? match ($variant) {
        'loading' => 'bi-hourglass-split',
        'error' => 'bi-exclamation-octagon-fill',
        'partial' => 'bi-exclamation-triangle-fill',
        'unauthorized' => 'bi-shield-lock-fill',
        default => 'bi-inbox',
    };

    $resolvedTitle = $title ?? match ($variant) {
        'loading' => 'Memuat data...',
        'error' => 'Terjadi kesalahan saat memuat data',
        'partial' => 'Data parsial tersedia',
        'unauthorized' => 'Akses dibatasi',
        default => 'Belum ada data',
    };

    $role = in_array($variant, ['error', 'unauthorized'], true) ? 'alert' : 'status';
@endphp

<div {{ $attributes->merge(['class' => trim("nb-state-panel {$panelClass}"), 'role' => $role]) }}>
    <div class="nb-state-icon" aria-hidden="true">
        <i class="bi {{ $resolvedIcon }}"></i>
    </div>

    <div class="fw-bold mb-1">{{ $resolvedTitle }}</div>

    @if ($description)
        <p class="small mb-0 mx-auto" style="max-width: 560px;">{{ $description }}</p>
    @endif

    @if ($variant === 'loading')
        <div class="mt-3 mx-auto" style="max-width: 360px;" aria-hidden="true">
            <div class="nb-queue-progress mb-2">
                <div class="nb-queue-progress-indeterminate"></div>
            </div>
            <div class="nb-skeleton-line" style="width: 68%;"></div>
            <div class="nb-skeleton-line" style="width: 48%;"></div>
        </div>
    @endif

    @if ($slot->isNotEmpty())
        <div class="mt-3">
            {{ $slot }}
        </div>
    @endif

    @isset($actions)
        <div class="mt-3 d-flex justify-content-center gap-2 flex-wrap">
            {{ $actions }}
        </div>
    @endisset
</div>
