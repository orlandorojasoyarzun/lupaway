<x-layouts.app :title="__('places.mine.title')">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <x-back-link />
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('places.mine.title') }}</h1>

        @if (session('place_submitted'))
            <p role="status" class="mt-6 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ __('places.mine.submitted') }}</p>
        @endif

        @if (session('place_updated'))
            <p role="status" class="mt-6 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ session('place_updated') === 'review' ? __('places.mine.updated_for_review') : __('places.mine.updated') }}</p>
        @endif

        @forelse ($places as $place)
            @if ($loop->first)
                <ul class="mt-6 space-y-3">
            @endif
                    <li class="rounded border border-line bg-card px-4 py-3">
                        <span class="block font-medium">{{ $place->name }}</span>
                        <span class="mt-1 flex flex-wrap items-center justify-between gap-x-3 text-sm text-content-muted">
                            <span>{{ $place->type->label() }}</span>
                            <span class="font-medium text-accent">{{ $place->status->label() }}</span>
                        </span>
                        @if ($place->status === \App\Enums\PlaceStatus::Rejected && $place->rejection_reason)
                            <p class="mt-2 text-sm">{{ __('places.mine.rejected_because', ['reason' => $place->rejection_reason->label()]) }}</p>
                            @if ($place->rejection_comment)
                                <p class="mt-1 whitespace-pre-line text-sm text-content-muted">{{ $place->rejection_comment }}</p>
                            @endif
                        @endif
                        <a href="{{ route('places.edit', $place) }}" aria-label="{{ __('places.mine.edit_label', ['name' => $place->name]) }}"
                            class="mt-2 inline-flex min-h-11 items-center rounded text-sm font-medium text-accent underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-accent">{{ __('places.mine.edit') }}</a>
                    </li>
            @if ($loop->last)
                </ul>
            @endif
        @empty
            <p class="mt-6 text-content-muted">{{ __('places.mine.empty') }}</p>
        @endforelse

        <a href="{{ route('places.create') }}" class="mt-6 flex min-h-11 w-full items-center justify-center rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">{{ __('places.mine.propose') }}</a>
    </section>
</x-layouts.app>
