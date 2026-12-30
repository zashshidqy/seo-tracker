@props([
    'label' => 'Aksi lainnya',
    'align' => 'end',
])

<div {{ $attributes->merge(['class' => 'dropdown saas-action-menu']) }}>
    <button
        type="button"
        class="btn-nb btn-nb-ghost btn-nb-sm saas-action-menu-trigger"
        data-bs-toggle="dropdown"
        aria-expanded="false"
        aria-label="{{ $label }}"
        title="{{ $label }}"
    >
        <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
    </button>
    <div class="dropdown-menu {{ $align === 'end' ? 'dropdown-menu-end' : '' }} saas-action-menu-list shadow-sm">
        {{ $slot }}
    </div>
</div>
