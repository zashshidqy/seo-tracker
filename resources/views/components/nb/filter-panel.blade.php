@props([
    'title' => 'Filter & Pencarian',
    'id' => null,
    'activeCount' => 0,
    'resetUrl' => null,
])

@php
    $panelId = $id ?: 'nbFilterPanel'.substr(md5($title.(string) request()->path()), 0, 8);
    $activeCount = max(0, (int) $activeCount);
@endphp

<div {{ $attributes->merge(['class' => 'nb-filter-panel nb-card mb-4']) }} data-filter-panel>
    <div class="nb-filter-panel-bar">
        <button
            type="button"
            class="nb-filter-toggle"
            data-filter-toggle="{{ $panelId }}"
            aria-expanded="false"
            aria-controls="{{ $panelId }}"
        >
            <span class="nb-filter-toggle-left">
                <i class="bi bi-funnel" aria-hidden="true"></i>
                <span class="fw-semibold">{{ $title }}</span>
                @if ($activeCount > 0)
                    <span class="nb-badge nb-badge-primary">{{ $activeCount }} aktif</span>
                @endif
            </span>
            <i class="bi bi-chevron-down nb-filter-chevron" aria-hidden="true"></i>
        </button>

        @if ($resetUrl && $activeCount > 0)
            <a href="{{ $resetUrl }}" class="btn-nb btn-nb-sm nb-filter-quick-reset d-md-none">
                Reset
            </a>
        @endif
    </div>

    <div id="{{ $panelId }}" class="nb-filter-panel-body" data-filter-body>
        {{ $slot }}
    </div>
</div>
