<x-layouts.app>
    <section class="py-4 sm:py-8">
        <h1 class="text-3xl font-semibold text-accent sm:text-4xl">{{ __('home.headline') }}</h1>
        <p class="mt-4 max-w-2xl text-lg text-content-muted">{{ __('home.intro') }}</p>

        {{-- For everyone: someone who is not logged in is taken to log in and then back to the form. --}}
        <a href="{{ route('places.create') }}"
            class="mt-6 inline-flex min-h-11 items-center rounded bg-accent px-5 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">{{ __('layout.propose_place') }}</a>
    </section>

    {{-- Hidden until resources/js/places-map.js shows it. The places are not in the page: the script asks for the ones
         inside the window each time the map moves, so the page weighs the same with ten places as with ten thousand. --}}
    <div id="places-map" hidden
        data-endpoint="{{ route('map.places') }}"
        data-tiles="{{ config('places.map.tiles') }}"
        data-attribution="{{ config('places.map.attribution') }}"
        data-center-latitude="{{ config('places.map.center')[0] }}"
        data-center-longitude="{{ config('places.map.center')[1] }}"
        data-zoom="{{ config('places.map.zoom') }}"
        data-max-zoom="{{ config('places.map.max_zoom') }}"
        data-error="{{ __('home.map_error') }}"
        data-truncated="{{ __('home.map_truncated') }}"
        data-empty="{{ __('home.map_empty') }}"
        data-view="{{ __('home.map_view') }}">
        <p id="places-map-status" role="status" class="mb-2 min-h-5 text-sm text-content-muted"></p>
        {{-- isolate keeps the layers of the map below the header and the menus of the page. --}}
        <div id="places-map-canvas" role="group" aria-label="{{ __('home.map_label') }}"
            class="isolate h-[65vh] min-h-80 w-full rounded border border-field-border"></div>
    </div>

    <noscript>
        <p class="rounded border border-line bg-card px-3 py-3 text-sm text-content-muted">{{ __('home.map_noscript') }}</p>
    </noscript>
</x-layouts.app>
