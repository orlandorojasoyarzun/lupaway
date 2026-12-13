{{-- A small way back to the home page over the title of a page, in words: the arrow is only for the eyes. --}}
<a href="{{ route('home') }}" class="inline-flex min-h-11 items-center gap-1 rounded text-sm text-accent underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-accent">
    <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" class="shrink-0">
        <path d="M15 6l-6 6 6 6"/>
    </svg>
    {{ __('layout.back_to_home') }}
</a>
