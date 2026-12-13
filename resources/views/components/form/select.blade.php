@props(['name', 'label', 'placeholder' => null, 'options', 'value' => null])

@php
    $hasError = $errors->has($name);
    $selected = (string) old($name, $value);
@endphp

<div>
    <label for="{{ $name }}" class="block text-sm font-medium">{{ $label }}</label>
    {{-- With a placeholder the first option is not a value: it asks the person to choose, so nothing is picked by accident.
         Without one, the field already has a value to start from. --}}
    <div class="relative mt-1">
    <select id="{{ $name }}" name="{{ $name }}" required
        @if ($hasError) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
        class="block min-h-11 w-full appearance-none rounded border {{ $hasError ? 'border-danger' : 'border-field-border' }} bg-card ps-3 pe-10 text-content focus-visible:outline-2 focus-visible:outline-accent">
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($selected === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    {{-- The arrow of the browser is small and sticks to the edge; this one is ours and lets the click through. --}}
    <svg aria-hidden="true" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"
        class="pointer-events-none absolute end-3 top-1/2 size-5 -translate-y-1/2 text-content-muted">
        <path d="m5 7.5 5 5 5-5" />
    </svg>
    </div>
    <x-form.error :name="$name" />
</div>
