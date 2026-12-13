<x-layouts.app :title="$place->name">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <x-back-link :href="route('moderation.index')" :label="__('moderation.back_to_queue')" />
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ $place->name }}</h1>

        <dl class="mt-6 space-y-4 text-sm">
            <div>
                <dt class="font-medium">{{ __('moderation.show.status') }}</dt>
                <dd class="mt-1 text-content-muted">{{ $place->status->label() }}</dd>
            </div>
            <div>
                <dt class="font-medium">{{ __('moderation.show.type') }}</dt>
                <dd class="mt-1 text-content-muted">{{ $place->type->label() }}</dd>
            </div>
            <div>
                <dt class="font-medium">{{ __('moderation.show.owner') }}</dt>
                <dd class="mt-1 text-content-muted">{{ $place->owner?->name ?? __('moderation.no_owner') }}</dd>
            </div>
            <div>
                <dt class="font-medium">{{ __('moderation.show.date') }}</dt>
                <dd class="mt-1 text-content-muted">{{ $place->created_at->locale(app()->getLocale())->isoFormat('LL') }}</dd>
            </div>
            <div>
                <dt class="font-medium">{{ __('moderation.show.services') }}</dt>
                <dd class="mt-1 text-content-muted">{{ $place->services->map->label()->sort()->implode(', ') ?: __('moderation.no_services') }}</dd>
            </div>
            <div>
                <dt class="font-medium">{{ __('moderation.show.coordinates') }}</dt>
                <dd class="mt-1 text-content-muted">
                    {{ $place->latitude }}, {{ $place->longitude }}
                    {{-- Opens apart and gives nothing of this page away: the address of the page is not sent. --}}
                    <a href="https://www.openstreetmap.org/?mlat={{ $place->latitude }}&amp;mlon={{ $place->longitude }}#map=16/{{ $place->latitude }}/{{ $place->longitude }}"
                        target="_blank" rel="noopener noreferrer"
                        class="ml-2 rounded text-accent underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-accent">{{ __('moderation.see_on_map') }}</a>
                </dd>
            </div>
            <div>
                <dt class="font-medium">{{ __('moderation.show.description') }}</dt>
                <dd class="mt-1">
                    <p class="whitespace-pre-line text-content-muted">
                        {{ $place->description }}
                    </p>
                </dd>
            </div>
        </dl>
    </section>
</x-layouts.app>
