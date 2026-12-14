<x-layouts.app :title="$place->name">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <x-back-link :href="route('moderation.index')" :label="__('moderation.back_to_queue')" />
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ $place->name }}</h1>

        <x-form.error name="decision" />

        <dl class="mt-6 space-y-4 text-sm">
            <div>
                <dt class="font-medium">{{ __('moderation.show.photo') }}</dt>
                <dd class="mt-1 text-content-muted">
                    {{-- Whatever the status: the photo has to be seen before a place is decided, and again when a decision is looked at. --}}
                    @if ($place->photoUrl())
                        <img src="{{ $place->photoUrl() }}" alt="{{ __('places.photo_alt', ['name' => $place->name]) }}" loading="lazy" decoding="async"
                            class="max-h-96 w-full rounded border border-line object-cover">
                    @else
                        {{ __('moderation.show.no_photo') }}
                    @endif
                </dd>
            </div>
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

        @if ($place->status === \App\Enums\PlaceStatus::Pending)
            @if (auth()->user()->can('decide', $place))
                <div class="mt-8 space-y-6 border-t border-line pt-6">
                    <form method="POST" action="{{ route('moderation.approve', $place) }}">
                        @csrf
                        <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                            {{ __('moderation.approve') }}
                        </button>
                    </form>

                    <form method="POST" action="{{ route('moderation.reject', $place) }}" class="space-y-5">
                        @csrf

                        <x-form.select name="reason" :label="__('moderation.reason')" :placeholder="__('moderation.reason_placeholder')" :options="\App\Enums\RejectionReason::options()" />

                        <x-form.textarea name="comment" rows="3" maxlength="500" :required="false" :label="__('moderation.comment')" :hint="__('moderation.comment_hint')" />

                        <button type="submit" class="min-h-11 w-full rounded border border-danger px-4 font-medium text-danger hover:bg-danger/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-danger">
                            {{ __('moderation.reject') }}
                        </button>
                    </form>
                </div>
            @elseif ($place->user_id === auth()->id())
                <p role="note" class="mt-8 rounded border border-line bg-card px-3 py-3 text-sm text-content-muted">{{ __('moderation.own_place') }}</p>
            @endif
        @elseif ($place->reviewed_at)
            <div class="mt-8 space-y-3 border-t border-line pt-6 text-sm">
                <p>{{ __('moderation.decided_by', ['name' => $place->reviewer?->name ?? __('moderation.no_owner'), 'date' => $place->reviewed_at->locale(app()->getLocale())->isoFormat('LL')]) }}</p>

                @if ($place->rejection_reason)
                    <p><span class="font-medium">{{ __('moderation.reason') }}:</span> {{ $place->rejection_reason->label() }}</p>

                    @if ($place->rejection_comment)
                        <p class="whitespace-pre-line text-content-muted">{{ $place->rejection_comment }}</p>
                    @endif
                @endif
            </div>
        @endif

        @if ($place->status !== \App\Enums\PlaceStatus::Pending && auth()->user()->can('decide', $place))
            <form method="POST" action="{{ route('moderation.reopen', $place) }}" class="mt-8 border-t border-line pt-6">
                @csrf
                <button type="submit" class="min-h-11 w-full rounded border border-line px-4 font-medium hover:bg-card focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                    {{ __('moderation.reopen') }}
                </button>
            </form>
        @endif
    </section>
</x-layouts.app>
