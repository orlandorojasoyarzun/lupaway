@props(['name', 'label', 'maxlength' => null, 'rows' => 5, 'value' => null])

@php($hasError = $errors->has($name))

<div>
    <label for="{{ $name }}" class="block text-sm font-medium">{{ $label }}</label>
    <textarea id="{{ $name }}" name="{{ $name }}" rows="{{ $rows }}" required
        @if ($maxlength) maxlength="{{ $maxlength }}" @endif
        @if ($hasError) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
        class="mt-1 block w-full rounded border {{ $hasError ? 'border-danger' : 'border-field-border' }} bg-card px-3 py-2 text-content focus-visible:outline-2 focus-visible:outline-accent">{{ old($name, $value) }}</textarea>
    <x-form.error :name="$name" />
</div>
