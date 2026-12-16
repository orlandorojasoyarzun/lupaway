<x-layouts.app :title="__('account.register.title')">
    <section class="mx-auto w-full max-w-md py-4 sm:py-8">
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('account.register.title') }}</h1>

        {{-- A plain form that posts to Fortify, like the log in one: the rules of the email and of the password
             are the ones of Phase 1. --}}
        <form method="POST" action="{{ route('register') }}" class="mt-6 space-y-5">
            @csrf

            <x-form.field name="name" autocomplete="name" :label="__('account.register.name')" />
            <x-form.field name="email" type="email" autocomplete="username" :label="__('account.register.email')" />
            <x-form.field name="password" type="password" autocomplete="new-password" :label="__('account.register.password')" :hint="__('account.register.password_hint', ['min' => 12])" />
            <x-form.field name="password_confirmation" type="password" autocomplete="new-password" :label="__('account.register.password_confirmation')" />

            {{-- Creating the account means accepting both pages. They open in the same tab so nobody loses what they typed. --}}
            <p class="text-sm text-content-muted">{!! __('account.register.accept', [
                'terms' => '<a href="'.e(route('terms')).'" class="text-accent underline underline-offset-4">'.e(__('terms.title')).'</a>',
                'privacy' => '<a href="'.e(route('privacy')).'" class="text-accent underline underline-offset-4">'.e(__('privacy.title')).'</a>',
            ]) !!}</p>

            <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                {{ __('account.register.submit') }}
            </button>
        </form>

        <p class="mt-6 text-sm text-content-muted">
            {{ __('account.register.have_account') }}
            <a href="{{ route('login') }}" class="text-accent underline underline-offset-4">{{ __('account.register.log_in') }}</a>
        </p>
    </section>
</x-layouts.app>
