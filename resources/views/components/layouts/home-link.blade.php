{{-- A word for the way home, because not everybody knows that the logo is a link. From the "sm" size up it has a fixed
     width that fits the longest text of the languages we have, like the buttons next to it, so nothing moves when the
     language changes. --}}
<a href="{{ route('home') }}" @if (request()->routeIs('home')) aria-current="page" @endif
    class="flex min-h-11 items-center whitespace-nowrap rounded px-3 text-accent underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-accent aria-[current=page]:font-semibold sm:w-16">{{ __('layout.home') }}</a>
