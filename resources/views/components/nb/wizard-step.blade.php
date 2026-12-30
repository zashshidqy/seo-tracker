@props([
    'step',
    'title',
    'description' => null,
    'optional' => false,
    'active' => false,
])

<section
    class="saas-wizard-step {{ $active ? '' : 'd-none' }}"
    data-wizard-step="{{ $step }}"
    data-wizard-step-title="{{ $title }}"
    data-wizard-optional="{{ $optional ? '1' : '0' }}"
    aria-hidden="{{ $active ? 'false' : 'true' }}"
>
    <div class="saas-wizard-step-intro">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
            <h3 class="h5 fw-bold mb-0">{{ $title }}</h3>
            @if ($optional)
                <span class="nb-badge nb-badge-neutral">Opsional</span>
            @endif
        </div>
        @if ($description)
            <p class="small text-muted mb-0">{{ $description }}</p>
        @endif
    </div>

    <div class="saas-wizard-step-fields">
        {{ $slot }}
    </div>
</section>
