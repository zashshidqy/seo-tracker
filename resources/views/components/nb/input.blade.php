@props([
    'name',
    'label',
    'type' => 'text',
    'value' => null,
    'helper' => null,
    'id' => null,
    'required' => false,
])

@php
    $inputId = $id ?? str_replace(['[', ']'], '_', $name);
    $hasError = $errors->has($name);
    $describedBy = collect([
        $helper ? "{$inputId}-help" : null,
        $hasError ? "{$inputId}-error" : null,
    ])->filter()->implode(' ');
@endphp

<div class="mb-3">
    <label for="{{ $inputId }}" class="nb-label">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>

    <input
        id="{{ $inputId }}"
        type="{{ $type }}"
        name="{{ $name }}"
        @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
        @if ($required) required @endif
        @if ($hasError) aria-invalid="true" @endif
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->merge(['class' => 'form-control nb-input'.($hasError ? ' is-invalid' : '')]) }}
    >

    @if ($helper)
        <div id="{{ $inputId }}-help" class="nb-help-text">{{ $helper }}</div>
    @endif

    @error($name)
        <div id="{{ $inputId }}-error" class="nb-error-text" role="alert">{{ $message }}</div>
    @enderror
</div>
