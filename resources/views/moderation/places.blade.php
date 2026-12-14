<x-layouts.app :title="__('moderation.all_places')">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <x-back-link :href="route('moderation.index')" :label="__('moderation.back_to_queue')" />
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('moderation.all_places') }}</h1>

        @if (session('moderation_reopened'))
            <p role="status" class="mt-6 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ __('moderation.reopened', ['name' => session('moderation_reopened')]) }}</p>
        @endif

        {{-- Links and not a form: a filtered list can be shared, and it works without JavaScript. --}}
        <nav aria-label="{{ __('moderation.filter_label') }}" class="mt-6 flex flex-wrap gap-2">
            @foreach (['' => null, 'pending' => \App\Enums\PlaceStatus::Pending, 'approved' => \App\Enums\PlaceStatus::Approved, 'rejected' => \App\Enums\PlaceStatus::Rejected] as $value => $option)
                <a href="{{ route('moderation.places', $value === '' ? [] : ['status' => $value]) }}" @if ($status === $option) aria-current="true" @endif
                    @class([
                        'inline-flex min-h-11 items-center rounded border px-3 text-sm focus-visible:outline-2 focus-visible:outline-accent',
                        'border-accent bg-accent font-medium text-on-accent' => $status === $option,
                        'border-line hover:bg-card' => $status !== $option,
                    ])>
                    {{ __('moderation.filters.'.($value ?: 'all')) }}
                </a>
            @endforeach
        </nav>

        @if ($places->isNotEmpty())
            <ul class="mt-4 space-y-3">
                @foreach ($places as $place)
                    <li data-place class="rounded border border-line bg-card px-4 py-3">
                        <span class="block font-medium">{{ $place->name }}</span>
                        <span class="mt-1 flex flex-wrap items-center gap-x-3 text-sm text-content-muted">
                            <x-places.status :status="$place->status" />
                            <span>{{ $place->type->label() }}</span>
                            <span>{{ $place->owner?->name ?? __('moderation.no_owner') }}</span>
                            <span>{{ $place->created_at->locale(app()->getLocale())->isoFormat('LL') }}</span>
                        </span>
                        <a href="{{ route('moderation.show', $place) }}" aria-label="{{ __('moderation.review_label', ['name' => $place->name]) }}"
                            class="mt-2 inline-flex min-h-11 items-center rounded text-sm font-medium text-accent underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-accent">{{ __('moderation.review') }}</a>
                    </li>
                @endforeach
            </ul>

            @if ($places->hasPages())
                <nav aria-label="{{ __('moderation.pages') }}" class="mt-6 flex justify-between gap-4 text-sm">
                    @foreach ([[$places->previousPageUrl(), 'newer'], [$places->nextPageUrl(), 'older']] as [$url, $label])
                        @if ($url)
                            <a href="{{ $url }}" class="inline-flex min-h-11 items-center rounded font-medium text-accent underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-accent">{{ __('moderation.'.$label) }}</a>
                        @else
                            <span></span>
                        @endif
                    @endforeach
                </nav>
            @endif
        @else
            <p class="mt-6 text-content-muted">{{ __('moderation.no_places') }}</p>
        @endif
    </section>
</x-layouts.app>
