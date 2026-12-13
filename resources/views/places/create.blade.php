<x-layouts.app :title="__('places.create.title')">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <x-back-link />
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('places.create.title') }}</h1>

        <x-places.form :action="route('places.store')" :submit="__('places.create.submit')" />
    </section>
</x-layouts.app>
