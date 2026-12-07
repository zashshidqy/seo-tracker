@props([
    'name',
    'label',
    'options' => [],
    'selected' => null,
    'placeholder' => null,
    'helper' => null,
    'id' => null,
    'required' => false,
])

@php
    $selectId = $id ?? str_replace(['[', ']'], '_', $name);
    $currentValue = old($name, $selected);
    $hasError = $errors->has($name);
    $describedBy = collect([
        $helper ? "{$selectId}-help" : null,
        $hasError ? "{$selectId}-error" : null,
    ])->filter()->implode(' ');
@endphp

<div class="mb-3">
    <label for="{{ $selectId }}" class="nb-label">
        {{ $label }}
        @if ($required)
            <span class="text-danger" aria-hidden="true">*</span>
        @endif
    </label>

    <select
        id="{{ $selectId }}"
        name="{{ $name }}"
        @if ($required) required @endif
        @if ($hasError) aria-invalid="true" @endif
        @if ($describedBy !== '') aria-describedby="{{ $describedBy }}" @endif
        {{ $attributes->merge(['class' => 'form-select nb-input'.($hasError ? ' is-invalid' : '')]) }}
    >
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected((string) $currentValue === (string) $optionValue)>
                {{ $optionLabel }}
            </option>
        @endforeach
    </select>

    @if ($helper)
        <div id="{{ $selectId }}-help" class="nb-help-text">{{ $helper }}</div>
    @endif

    @error($name)
        <div id="{{ $selectId }}-error" class="nb-error-text" role="alert">{{ $message }}</div>
    @enderror
</div>
