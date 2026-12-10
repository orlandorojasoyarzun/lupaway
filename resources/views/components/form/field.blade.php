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
        {{-- The edge has its own colour (see --field-border): the line of the cards is too faint to show where to type.
             A field that can be read but not changed is dimmed, so it does not look like one to fill in. --}}
        class="mt-1 block min-h-11 w-full rounded border {{ $hasError ? 'border-danger' : 'border-field-border' }} {{ $readonly ? 'bg-page text-content-muted' : 'bg-card text-content' }} px-3 focus-visible:outline-2 focus-visible:outline-accent">
    @if ($hint)
        <p id="{{ $name }}-hint" class="mt-2 text-sm text-content-muted">{{ $hint }}</p>
    @endif
    @error($name)
        {{-- The icon is there so that a failure does not depend on its colour alone. --}}
        <p id="{{ $name }}-error" role="alert" class="mt-2 flex items-start gap-2 text-sm font-medium text-danger">
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" class="mt-0.5 shrink-0">
                <circle cx="12" cy="12" r="10"/>
                <path d="M12 8v4M12 16h.01"/>
            </svg>
            <span>{{ $message }}</span>
        </p>
    @enderror
</div>
