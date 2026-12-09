<x-layouts.app :title="__('account.forgot.title')">
    <section class="mx-auto w-full max-w-md py-4 sm:py-8">
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('account.forgot.title') }}</h1>
        <p class="mt-3 text-content-muted">{{ __('account.forgot.intro') }}</p>

        {{-- The notice is the same whether or not the email has an account (see NeutralPasswordResetLinkResponse). --}}
        @if (session('status'))
            <p role="status" class="mt-6 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ session('status') }}</p>
        @endif

        <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-5">
            @csrf

            <x-form.field name="email" type="email" autocomplete="username" :label="__('account.forgot.email')" />

            <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                {{ __('account.forgot.submit') }}
            </button>
        </form>

        <p class="mt-6 text-sm">
            <a href="{{ route('login') }}" class="text-accent underline underline-offset-4">{{ __('account.forgot.back_to_login') }}</a>
        </p>
    </section>
</x-layouts.app>
