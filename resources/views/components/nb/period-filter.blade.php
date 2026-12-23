@props([
    'action',
    'periodRange',
    'preserveParams' => [],
    'id' => 'global_period_filter',
    'timezoneLabel' => null,
    'latestDataDate' => null,
    'delayNotice' => null,
])

@php
    $presets = \App\Enums\PeriodPreset::ordered();
    $activePreset = $periodRange->preset;
    $isCustomOpen = $activePreset === \App\Enums\PeriodPreset::Custom;
    $cleanPreserve = array_filter(
        $preserveParams,
        static fn (mixed $val): bool => $val !== null && $val !== ''
    );
@endphp

<div
    id="{{ $id }}"
    class="nb-period-filter"
    data-period-filter
    data-max-date="{{ $periodRange->maxDate }}"
    @if ($periodRange->minDate) data-min-date="{{ $periodRange->minDate }}" @endif
>
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
        <div class="nb-period-pills" role="group" aria-label="Pilih periode waktu">
            @foreach ($presets as $option)
                @if ($option === \App\Enums\PeriodPreset::Custom)
                    <button
                        type="button"
                        class="nb-period-pill {{ $isCustomOpen ? 'is-active' : '' }}"
                        data-period-custom-toggle
                        aria-expanded="{{ $isCustomOpen ? 'true' : 'false' }}"
                        aria-controls="{{ $id }}-custom-panel"
                    >
                        <i class="bi bi-calendar-range" aria-hidden="true"></i>
                        <span>{{ $option->label() }}</span>
                    </button>
                @else
                    @php
                        $href = $action.'?'.http_build_query(array_merge($cleanPreserve, [
                            'period' => $option->value,
                        ]));
                    @endphp
                    <a
                        href="{{ $href }}"
                        class="nb-period-pill {{ $activePreset === $option ? 'is-active' : '' }}"
                        data-period-link
                        @if ($activePreset === $option) aria-current="true" @endif
                    >
                        {{ $option->label() }}
                    </a>
                @endif
            @endforeach
        </div>

        <div class="d-flex flex-wrap align-items-center gap-2 small">
            <span class="nb-badge nb-badge-neutral">
                <i class="bi bi-calendar3" aria-hidden="true"></i>
                <span>
                    {{ $periodRange->preset->label() }}:
                    {{ $periodRange->isValid ? $periodRange->displayRange() : 'Rentang belum valid' }}
                </span>
            </span>
            @if ($latestDataDate)
                <span class="nb-badge nb-badge-info">
                    <i class="bi bi-clock-history" aria-hidden="true"></i>
                    Data terakhir: {{ $latestDataDate }}
                </span>
            @endif
        </div>
    </div>

    {{-- Custom Date Range Panel --}}
    <div
        id="{{ $id }}-custom-panel"
        class="nb-period-custom-panel {{ $isCustomOpen ? '' : 'd-none' }}"
        data-period-custom-panel
    >
        <form method="GET" action="{{ $action }}" class="row g-2 align-items-end" data-period-custom-form data-submit-lock>
            @foreach ($cleanPreserve as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <input type="hidden" name="period" value="custom">

            <div class="col-12 col-sm-5 col-md-4">
                <label for="{{ $id }}-start" class="nb-label mb-1">
                    Tanggal Mulai @if ($timezoneLabel)<span class="text-muted fw-normal">({{ $timezoneLabel }})</span>@endif
                </label>
                <input
                    type="date"
                    id="{{ $id }}-start"
                    name="start_date"
                    value="{{ $periodRange->startDate }}"
                    max="{{ $periodRange->maxDate }}"
                    @if ($periodRange->minDate) min="{{ $periodRange->minDate }}" @endif
                    class="form-control nb-input"
                    required
                    data-period-start
                >
            </div>

            <div class="col-12 col-sm-5 col-md-4">
                <label for="{{ $id }}-end" class="nb-label mb-1">
                    Tanggal Akhir @if ($timezoneLabel)<span class="text-muted fw-normal">({{ $timezoneLabel }})</span>@endif
                </label>
                <input
                    type="date"
                    id="{{ $id }}-end"
                    name="end_date"
                    value="{{ $periodRange->endDate }}"
                    max="{{ $periodRange->maxDate }}"
                    @if ($periodRange->minDate) min="{{ $periodRange->minDate }}" @endif
                    class="form-control nb-input"
                    required
                    data-period-end
                >
            </div>

            <div class="col-12 col-sm-2 col-md-4 d-flex gap-2">
                <button
                    type="submit"
                    class="btn-nb btn-nb-primary w-100"
                    data-loading-text="Memuat..."
                >
                    <i class="bi bi-check2-circle" aria-hidden="true"></i>
                    Terapkan
                </button>
            </div>

            <div class="col-12 d-none" data-period-client-error>
                <div class="nb-error-text mt-0" role="alert" data-period-client-error-text></div>
            </div>
        </form>
    </div>

    @if (! $periodRange->isValid && $periodRange->error)
        <x-nb.alert variant="warning" title="Rentang Tanggal Tidak Valid" class="mt-2 mb-0">
            {{ $periodRange->error }}
        </x-nb.alert>
    @endif

    @if ($delayNotice)
        <div class="small text-muted mt-2 d-flex align-items-start gap-1">
            <i class="bi bi-info-circle-fill flex-shrink-0 mt-1" aria-hidden="true"></i>
            <span>{{ $delayNotice }}</span>
        </div>
    @endif
</div>
