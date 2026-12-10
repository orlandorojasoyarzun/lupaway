<x-layouts.app :title="__('account.reset.title')">
    <section class="mx-auto w-full max-w-md py-4 sm:py-8">
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('account.reset.title') }}</h1>

        {{-- The token and the email come from the link of the email. The email is shown so the person knows which
             account it is, and is read only (not disabled, which would not be sent). Fortify checks both. --}}
        <form method="POST" action="{{ route('password.update') }}" class="mt-6 space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <x-form.field name="email" type="email" autocomplete="username" :label="__('account.reset.email')" :value="$email" readonly />
            <x-form.field name="password" type="password" autocomplete="new-password" :label="__('account.reset.password')" :hint="__('account.register.password_hint', ['min' => 12])" />
            <x-form.field name="password_confirmation" type="password" autocomplete="new-password" :label="__('account.reset.password_confirmation')" />

            <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                {{ __('account.reset.submit') }}
            </button>
        </form>
    </section>
</x-layouts.app>
