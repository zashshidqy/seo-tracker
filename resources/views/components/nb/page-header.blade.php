@props([
    'title',
    'description' => null,
    'badge' => null,
    'badgeVariant' => 'warning',
    'accent' => false,
])

<div {{ $attributes->class(['nb-page-header', 'nb-page-header-accent' => $accent, 'mb-4']) }}>
    <div class="d-flex flex-wrap align-items-start justify-content-between gap-3">
        <div class="min-w-0 flex-grow-1">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h2 class="nb-page-header-title mb-0">{{ $title }}</h2>
                @if ($badge)
                    <x-nb.badge :variant="$badgeVariant">{{ $badge }}</x-nb.badge>
                @endif
                @isset($badges)
                    {{ $badges }}
                @endisset
            </div>
            @if ($description)
                <p class="nb-page-header-desc mb-0">{{ $description }}</p>
            @endif
            @isset($meta)
                <div class="nb-page-header-meta mt-2">
                    {{ $meta }}
                </div>
            @endisset
        </div>

        @isset($actions)
            <div class="nb-page-header-actions d-flex flex-wrap align-items-center gap-2">
                {{ $actions }}
            </div>
        @endisset
    </div>

    @if (trim($slot) !== '')
        <div class="border-top border-dark pt-3 mt-3">
            {{ $slot }}
        </div>
    @endif
</div>
