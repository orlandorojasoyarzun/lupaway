<x-layouts.app :title="__('places.edit.title')">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <x-back-link :href="route('places.mine')" :label="__('places.edit.back')" />
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('places.edit.title') }}</h1>

        @if ($place->status === \App\Enums\PlaceStatus::Rejected && $place->rejection_reason)
            <div role="note" class="mt-4 rounded border border-danger px-3 py-3 text-sm">
                <p class="font-medium">{{ __('places.mine.rejected_because', ['reason' => $place->rejection_reason->label()]) }}</p>
                @if ($place->rejection_comment)
                    <p class="mt-2 whitespace-pre-line">{{ $place->rejection_comment }}</p>
                @endif
                <p class="mt-2 text-content-muted">{{ __('places.edit.rejected_hint') }}</p>
            </div>
        @endif

        <x-places.form :action="route('places.update', $place)" method="PUT" :place="$place" :submit="__('places.edit.submit')" />
    </section>
</x-layouts.app>
