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

            <div class="grid gap-5 sm:grid-cols-2">
                <x-form.field name="latitude" type="number" step="any" inputmode="decimal" :label="__('places.create.latitude')" />
                <x-form.field name="longitude" type="number" step="any" inputmode="decimal" :label="__('places.create.longitude')" />
            </div>

            <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                {{ __('places.create.submit') }}
            </button>
        </form>
    </section>
</x-layouts.app>
