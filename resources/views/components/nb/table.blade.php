@props([
    'caption' => null,
])

<div {{ $attributes->merge(['class' => 'nb-card']) }}>
    @isset($toolbar)
        <div class="nb-table-toolbar">
            {{ $toolbar }}
        </div>
    @endisset

    @isset($mobileCards)
        <div class="d-md-none nb-mobile-cards">
            {{ $mobileCards }}
        </div>
    @endisset

    <div class="table-responsive {{ isset($mobileCards) ? 'd-none d-md-block' : '' }}">
        <table class="table nb-table">
            @if ($caption)
                <caption class="visually-hidden">{{ $caption }}</caption>
            @endif

            @isset($head)
                <thead>
                    {{ $head }}
                </thead>
            @endisset

            <tbody>
                {{ $slot }}
            </tbody>
        </table>
    </div>

    @isset($pagination)
        <div class="nb-table-footer nb-pagination">
            {{ $pagination }}
        </div>
    @endisset
</div>
