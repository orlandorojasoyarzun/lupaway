@props(['name'])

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
