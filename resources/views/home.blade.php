{{-- One screen: the headline, the map with the height that is left and the button, with the same space between them. --}}
<x-layouts.app fit>
    <section>
        <h1 class="text-3xl font-semibold text-accent sm:text-4xl">{{ __('home.headline') }}</h1>
        <p class="mt-4 max-w-2xl text-lg text-content-muted">{{ __('home.intro') }}</p>
    </section>

    {{-- Hidden until resources/js/places-map.js shows it. The places are not in the page: the script asks for the ones
         inside the window each time the map moves, so the page weighs the same with ten places as with ten thousand. --}}
    <div id="places-map" hidden class="flex min-h-0 flex-1 flex-col"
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
        {{-- isolate keeps the layers of the map below the header and the menus of the page. --}}
        <div id="places-map-canvas" role="group" aria-label="{{ __('home.map_label') }}"
            class="isolate min-h-64 w-full flex-1 rounded border border-field-border"></div>
        {{-- Under the map, and with no height while it is empty, so the space around the map is the same on both sides. --}}
        <p id="places-map-status" role="status" class="text-sm text-content-muted not-empty:mt-2"></p>
    </div>

    <noscript>
        <p class="rounded border border-line bg-card px-3 py-3 text-sm text-content-muted">{{ __('home.map_noscript') }}</p>
    </noscript>

    {{-- For everyone: someone who is not logged in is taken to log in and then back to the form. --}}
    <a href="{{ route('places.create') }}"
        class="inline-flex min-h-11 self-start items-center rounded bg-accent px-5 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">{{ __('layout.propose_place') }}</a>
</x-layouts.app>
