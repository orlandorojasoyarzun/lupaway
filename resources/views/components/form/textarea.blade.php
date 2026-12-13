@props(['name', 'label', 'maxlength' => null, 'rows' => 5, 'value' => null, 'hint' => null, 'required' => true])

@php
    $hasError = $errors->has($name);
    // The error is read first by a screen reader, then the hint.
    $described = trim(($hasError ? "$name-error " : '').($hint ? "$name-hint" : ''));
@endphp

<div>
    <label for="{{ $name }}" class="block text-sm font-medium">{{ $label }}</label>
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}"
        @if ($required) required @endif
        @if ($maxlength) maxlength="{{ $maxlength }}" @endif
        @if ($hasError) aria-invalid="true" @endif
        @if ($described !== '') aria-describedby="{{ $described }}" @endif
        class="mt-1 block w-full rounded border {{ $hasError ? 'border-danger' : 'border-field-border' }} bg-card px-3 py-2 text-content focus-visible:outline-2 focus-visible:outline-accent">{{ old($name, $value) }}</textarea>
    @if ($hint)
        <p id="{{ $name }}-hint" class="mt-2 text-sm text-content-muted">{{ $hint }}</p>
    @endif
    <x-form.error :name="$name" />
</div>
