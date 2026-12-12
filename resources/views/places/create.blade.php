<x-layouts.app :title="__('places.create.title')">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('places.create.title') }}</h1>

        @if (session('place_submitted'))
            <p role="status" class="mt-6 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ __('places.create.submitted') }}</p>
        @endif

        <form method="POST" action="{{ route('places.store') }}" class="mt-6 space-y-5">
            @csrf

            <x-form.error name="limit" />

            <x-form.field name="name" maxlength="255" :label="__('places.create.name')" />

            <x-form.textarea name="description" maxlength="2000" :label="__('places.create.description')" />

            <x-form.select name="type" :label="__('places.create.type')" :placeholder="__('places.create.type_placeholder')" :options="\App\Enums\PlaceType::options()" />

            <fieldset>
                <legend class="text-sm font-medium">{{ __('places.create.services') }}</legend>
                <div class="mt-2 grid gap-1 sm:grid-cols-2">
                    @foreach (\App\Models\Service::orderBy('slug')->get() as $service)
                        <div class="flex min-h-11 items-center gap-3">
                            <input type="checkbox" id="service-{{ $service->slug }}" name="services[]" value="{{ $service->slug }}"
                                @checked(in_array($service->slug, (array) old('services', []), true))
                                class="h-5 w-5 accent-accent focus-visible:outline-2 focus-visible:outline-accent">
                            <label for="service-{{ $service->slug }}" class="text-sm">{{ $service->label() }}</label>
                        </div>
                    @endforeach
                </div>
                <x-form.error name="services" />
            </fieldset>

            {{-- Hidden until resources/js/map.js shows it. The map comes first and the numbers sit under it, as the place they
                 describe: touching the map fills them. The form works without the map: the numbers are the form. --}}
            <div id="map-panel" hidden
                data-tiles="{{ config('places.map.tiles') }}"
                data-attribution="{{ config('places.map.attribution') }}"
                data-center-latitude="{{ config('places.map.center')[0] }}"
                data-center-longitude="{{ config('places.map.center')[1] }}"
                data-zoom="{{ config('places.map.zoom') }}"
                data-max-zoom="{{ config('places.map.max_zoom') }}"
                data-marker-label="{{ __('places.create.map_marker') }}">
                <p id="map-hint" class="mb-2 text-sm text-content-muted">{{ __('places.create.map_hint') }}</p>
                {{-- isolate keeps the layers of the map below the header and the menus of the page. --}}
                <div id="map" role="group" aria-label="{{ __('places.create.map_label') }}" aria-describedby="map-hint"
                    class="isolate h-72 w-full rounded border border-field-border sm:h-96"></div>
            </div>

            {{-- One row: the two fields share the width and the icon that fills them takes what it needs. --}}
            <div id="coordinates" class="flex items-start gap-3">
                <div class="min-w-0 flex-1">
                    <x-form.field name="latitude" type="number" step="any" inputmode="decimal" :label="__('places.create.latitude')" />
                </div>
                <div class="min-w-0 flex-1">
                    <x-form.field name="longitude" type="number" step="any" inputmode="decimal" :label="__('places.create.longitude')" />
                </div>

                {{-- Hidden until resources/js/locate.js shows it, so without JavaScript nobody sees a button that does nothing.
                     The texts are the ones of the language of the person; the script has none of its own. The button is an
                     icon, so its name is for screen readers (aria-label) and for the mouse (title). mt-6 puts it level with the
                     fields, under the line of their labels. --}}
                <div id="locate" hidden class="mt-6"
                    data-searching="{{ __('places.create.locating') }}"
                    data-found="{{ __('places.create.located') }}"
                    data-denied="{{ __('places.create.location_denied') }}"
                    data-unavailable="{{ __('places.create.location_unavailable') }}"
                    data-timeout="{{ __('places.create.location_timeout') }}">
                    <button type="button" id="locate-button" aria-label="{{ __('places.create.locate') }}" title="{{ __('places.create.locate') }}"
                        class="grid h-11 w-11 place-items-center rounded border border-accent text-accent hover:bg-accent/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent disabled:opacity-60">
                        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                            <path d="M3 11l19-9-9 19-2-8-8-2z"/>
                        </svg>
                    </button>
                </div>
            </div>

            {{-- empty:hidden: the paragraph takes no room until the script writes a message in it. --}}
            <p id="locate-status" role="status" aria-live="polite" class="-mt-2 text-sm text-content-muted empty:hidden"></p>

            <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                {{ __('places.create.submit') }}
            </button>
        </form>
    </section>
</x-layouts.app>
