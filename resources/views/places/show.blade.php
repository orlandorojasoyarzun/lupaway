@php($summary = \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', $place->description)), 157))

<x-layouts.app :title="$place->name" :description="$summary">
    <article class="mx-auto w-full max-w-2xl py-4 sm:py-8">
        <x-back-link :href="route('home')" :label="__('places.show.back')" />

        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ $place->name }}</h1>
        <p class="mt-1 text-content-muted">{{ $place->type->label() }}</p>

        {{-- Only the owner and the moderators get here while the place is not approved, and they are told. --}}
        @if ($place->status !== \App\Enums\PlaceStatus::Approved)
            <p role="note" class="mt-4 rounded border border-line bg-card px-3 py-3 text-sm text-content-muted">{{ __('places.show.not_public') }}</p>
        @endif

        @if ($place->photoUrl())
            <img src="{{ $place->photoUrl() }}" alt="{{ __('places.photo_alt', ['name' => $place->name]) }}" decoding="async"
                class="mt-6 max-h-[28rem] w-full rounded border border-line object-cover">
        @endif

        <section class="mt-6">
            <h2 class="text-lg font-semibold">{{ __('places.show.services') }}</h2>
            @if ($place->services->isNotEmpty())
                <ul class="mt-2 grid gap-x-6 gap-y-1 text-sm sm:grid-cols-2">
                    @foreach ($place->services->map->label()->sort()->values() as $service)
                        <li>{{ $service }}</li>
                    @endforeach
                </ul>
            @else
                <p class="mt-2 text-sm text-content-muted">{{ __('places.show.no_services') }}</p>
            @endif
        </section>

        <section class="mt-6">
            <h2 class="text-lg font-semibold">{{ __('places.show.description') }}</h2>
            <p class="mt-2 whitespace-pre-line text-content-muted">{{ $place->description }}</p>
        </section>

        <section class="mt-6">
            <h2 class="text-lg font-semibold">{{ __('places.show.location') }}</h2>
            <p class="mt-2 text-sm text-content-muted">
                {{ $place->latitude }}, {{ $place->longitude }}
                {{-- Opens apart and gives nothing of this page away: the address of the page is not sent. --}}
                <a href="https://www.openstreetmap.org/?mlat={{ $place->latitude }}&amp;mlon={{ $place->longitude }}#map=16/{{ $place->latitude }}/{{ $place->longitude }}"
                    target="_blank" rel="noopener noreferrer"
                    class="ml-2 rounded text-accent underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-accent">{{ __('places.show.see_on_map') }}</a>
            </p>
        </section>

        {{-- Plain links to the apps of the phone, with no key and no script: each one opens the app that knows how to answer. --}}
        @php($at = $place->latitude.','.$place->longitude)
        @php($directions = ['Google Maps' => 'https://www.google.com/maps/dir/?api=1&destination='.$at, 'Apple Maps' => 'https://maps.apple.com/?daddr='.$at.'&q='.rawurlencode($place->name), 'Waze' => 'https://waze.com/ul?ll='.$at.'&navigate=yes'])
        @php($button = 'inline-flex items-center rounded border border-line bg-card px-4 py-2 text-sm font-medium text-accent hover:border-accent focus-visible:outline-2 focus-visible:outline-accent')
        <section id="directions" class="mt-6">
            <h2 class="text-lg font-semibold">{{ __('places.show.directions.title') }}</h2>
            <div class="mt-3 flex flex-wrap gap-3">
                @foreach ($directions as $app => $href)
                    <a href="{{ $href }}" target="_blank" rel="noopener noreferrer" class="{{ $button }}">{{ $app }}</a>
                @endforeach
                {{-- Hidden until the script shows it: without JavaScript, or a clipboard, a button that does nothing is not shown. --}}
                <button type="button" id="copy-coordinates" hidden class="{{ $button }}"
                    data-coordinates="{{ $place->latitude }}, {{ $place->longitude }}"
                    data-copied="{{ __('places.show.directions.copied') }}"
                    data-failed="{{ __('places.show.directions.failed') }}">{{ __('places.show.directions.copy') }}</button>
            </div>
            <p id="copy-status" role="status" class="mt-2 text-sm text-content-muted"></p>
        </section>
    </article>
</x-layouts.app>
