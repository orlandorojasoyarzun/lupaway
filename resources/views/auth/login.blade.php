<x-layouts.app :title="__('account.login.title')">
    <section class="mx-auto w-full max-w-md py-4 sm:py-8">
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('account.login.title') }}</h1>

        {{-- A plain form that posts to Fortify, so the limit of attempts, the neutral failure message and the
             redirect are the ones tested in Phase 1, and it works without JavaScript. --}}
        <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-5">
            @csrf

            <div>
                <label for="email" class="block text-sm font-medium">{{ __('account.login.email') }}</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" required autocomplete="username"
                    @if ($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif
                    class="mt-1 block min-h-11 w-full rounded border border-line bg-card px-3 text-content focus-visible:outline-2 focus-visible:outline-accent">
                @error('email')
                    <p id="email-error" role="alert" class="mt-2 text-sm font-medium text-accent">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="password" class="block text-sm font-medium">{{ __('account.login.password') }}</label>
                <input type="password" id="password" name="password" required autocomplete="current-password"
                    class="mt-1 block min-h-11 w-full rounded border border-line bg-card px-3 text-content focus-visible:outline-2 focus-visible:outline-accent">
            </div>

            <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                {{ __('account.login.submit') }}
            </button>
        </form>

        <div class="mt-6 space-y-2 text-sm text-content-muted">
            <p><a href="{{ route('password.request') }}" class="text-accent underline underline-offset-4">{{ __('account.login.forgot_password') }}</a></p>
            <p>{{ __('account.login.no_account') }} <a href="{{ route('register') }}" class="text-accent underline underline-offset-4">{{ __('account.login.create_account') }}</a></p>
        </div>
    </section>
</x-layouts.app>
