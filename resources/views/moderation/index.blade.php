<x-layouts.app :title="__('moderation.title')">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <x-back-link />
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('moderation.title') }}</h1>

        <a href="{{ route('moderation.places') }}"
            class="mt-2 inline-flex min-h-11 items-center rounded text-sm font-medium text-accent underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-accent">{{ __('moderation.all_places_link') }}</a>

        @foreach (['moderation_approved' => 'moderation.approved', 'moderation_rejected' => 'moderation.rejected'] as $flash => $text)
            @if (session($flash))
                <p role="status" class="mt-6 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ __($text, ['name' => session($flash)]) }}</p>
            @endif
        @endforeach

        @if ($total > 0)
            <p class="mt-4 text-sm text-content-muted">{{ trans_choice('moderation.pending_count', $total, ['count' => $total]) }}</p>

            <ul class="mt-4 space-y-3">
                @foreach ($places as $place)
                    <li class="rounded border border-line bg-card px-4 py-3">
                        <span class="block font-medium">{{ $place->name }}</span>
                        <span class="mt-1 flex flex-wrap items-center gap-x-3 text-sm text-content-muted">
                            <span>{{ $place->type->label() }}</span>
                            <span>{{ $place->owner?->name ?? __('moderation.no_owner') }}</span>
                            <span>{{ $place->created_at->locale(app()->getLocale())->isoFormat('LL') }}</span>
                        </span>
                        <a href="{{ route('moderation.show', $place) }}" aria-label="{{ __('moderation.review_label', ['name' => $place->name]) }}"
                            class="mt-2 inline-flex min-h-11 items-center rounded text-sm font-medium text-accent underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-accent">{{ __('moderation.review') }}</a>
                    </li>
                @endforeach
            </ul>
        @else
            <p class="mt-6 text-content-muted">{{ __('moderation.empty') }}</p>
        @endif
    </section>
</x-layouts.app>
