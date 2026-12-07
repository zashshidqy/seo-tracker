@props([
    'title' => null,
    'subtitle' => null,
    'accent' => false,
    'padding' => true,
])

<div {{ $attributes->merge(['class' => 'nb-card']) }}>
    @if ($title || isset($headerActions))
        <div class="nb-card-header {{ $accent ? 'nb-card-header-accent' : '' }}">
            <div>
                @if ($title)
                    <h2 class="nb-card-title">{{ $title }}</h2>
                @endif
                @if ($subtitle)
                    <div class="small text-muted mt-1">{{ $subtitle }}</div>
                @endif
            </div>
            @isset($headerActions)
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    {{ $headerActions }}
                </div>
            @endisset
        </div>
    @endif

    <div class="{{ $padding ? 'nb-card-body' : '' }}">
        {{ $slot }}
    </div>

    @isset($footer)
        <div class="nb-table-footer">
            {{ $footer }}
        </div>
    @endisset
</div>
