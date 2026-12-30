@props([
    'id',
    'title',
    'variant' => 'default',
    'size' => null,
])

@php
    $headerClass = match ($variant) {
        'danger' => 'nb-modal-header-danger',
        'warning' => 'nb-modal-header-warning',
        default => '',
    };
    $sizeClass = match ($size) {
        'lg' => 'modal-lg',
        'xl' => 'modal-xl',
        'sm' => 'modal-sm',
        default => '',
    };
@endphp

<div
    class="modal fade"
    id="{{ $id }}"
    tabindex="-1"
    aria-labelledby="{{ $id }}-label"
    aria-hidden="true"
>
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable {{ $sizeClass }}">
        <div class="modal-content nb-modal-content">
            <div class="modal-header nb-modal-header {{ $headerClass }}">
                <h2 class="modal-title fs-6 fw-bold mb-0" id="{{ $id }}-label">{{ $title }}</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>

            <div class="modal-body nb-modal-body">
                {{ $slot }}
            </div>

            @isset($footer)
                <div class="modal-footer nb-modal-footer">
                    {{ $footer }}
                </div>
            @endisset
        </div>
    </div>
</div>
