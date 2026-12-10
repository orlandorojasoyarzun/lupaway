@props(['name', 'label', 'type' => 'text', 'autocomplete' => null, 'hint' => null, 'value' => null, 'readonly' => false])

@php
    $hasError = $errors->has($name);
    // The error is read first by a screen reader, then the hint.
    $described = trim(($hasError ? "$name-error " : '').($hint ? "$name-hint" : ''));
@endphp

<div>
    <label for="{{ $name }}" class="block text-sm font-medium">{{ $label }}</label>
    {{-- A password is never given back to the page, whatever happened. --}}
    <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}"
        @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
        @if ($readonly) readonly @endif
        required
        @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @if ($hasError) aria-invalid="true" @endif
        @if ($described !== '') aria-describedby="{{ $described }}" @endif
        class="mt-1 block min-h-11 w-full rounded border border-line bg-card px-3 text-content focus-visible:outline-2 focus-visible:outline-accent">
    @if ($hint)
        <p id="{{ $name }}-hint" class="mt-2 text-sm text-content-muted">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $name }}-error" role="alert" class="mt-2 text-sm font-medium text-accent">{{ $message }}</p>
    @enderror
</div>
