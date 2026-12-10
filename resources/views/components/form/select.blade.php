@props(['name', 'label', 'placeholder', 'options', 'value' => null])

@php
    $hasError = $errors->has($name);
    $selected = (string) old($name, $value);
@endphp

<div>
    <label for="{{ $name }}" class="block text-sm font-medium">{{ $label }}</label>
    {{-- The first option is not a value: it asks the person to choose, so nothing is picked by accident. --}}
    <select id="{{ $name }}" name="{{ $name }}" required
        @if ($hasError) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
        class="mt-1 block min-h-11 w-full rounded border {{ $hasError ? 'border-danger' : 'border-field-border' }} bg-card px-3 text-content focus-visible:outline-2 focus-visible:outline-accent">
        <option value="">{{ $placeholder }}</option>
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($selected === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    <x-form.error :name="$name" />
</div>
