@props([
    'name',
    'label',
    'value' => null,
    'rows' => 4,
    'helper' => null,
    'id' => null,
    'required' => false,
])

@php
    $textareaId = $id ?? str_replace(['[', ']'], '_', $name);
    $hasError = $errors->has($name);
    $describedBy = collect([
        $helper ? "{$textareaId}-help" : null,
        $hasError ? "{$textareaId}-error" : null,
    ])->filter()->implode(' ');
@endphp

<div class="mb-3">
    <label for="{{ $textareaId }}" class="nb-label">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>

    <textarea
        id="{{ $textareaId }}"
        name="{{ $name }}"
        rows="{{ $rows }}"
        @if ($required) required @endif
        @if ($hasError) aria-invalid="true" @endif
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->merge(['class' => 'form-control nb-input'.($hasError ? ' is-invalid' : '')]) }}
    >{{ old($name, $value) }}</textarea>

    @if ($helper)
        <div id="{{ $textareaId }}-help" class="nb-help-text">{{ $helper }}</div>
    @endif

    @error($name)
        <div id="{{ $textareaId }}-error" class="nb-error-text" role="alert">{{ $message }}</div>
    @enderror
</div>
