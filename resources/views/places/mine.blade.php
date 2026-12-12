<x-layouts.app :title="__('places.mine.title')">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('places.mine.title') }}</h1>

        @if (session('place_submitted'))
            <p role="status" class="mt-6 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ __('places.mine.submitted') }}</p>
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
