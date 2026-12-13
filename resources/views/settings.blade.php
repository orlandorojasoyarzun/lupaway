<x-layouts.app :title="__('settings.title')">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <x-back-link />
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('settings.title') }}</h1>

        <section class="mt-6">
            <h2 class="text-xl font-semibold">{{ __('settings.profile.title') }}</h2>

            @if (in_array(session('settings_saved'), ['profile', 'email'], true))
                <p role="status" class="mt-4 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">
                    {{ session('settings_saved') === 'email' ? __('settings.profile.saved_email', ['email' => $user->email]) : __('settings.profile.saved') }}
                </p>
            @endif

            {{-- Fortify keeps a fixed word in the session, not a text, so each language gets its own here. --}}
            @if (session('status') === \Laravel\Fortify\Fortify::VERIFICATION_LINK_SENT)
                <p role="status" class="mt-4 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ __('account.verify.sent') }}</p>
            @endif

            @unless ($user->hasVerifiedEmail())
                <div class="mt-4 rounded border border-line bg-card px-3 py-3 text-sm">
                    <p>{{ __('settings.profile.unverified', ['email' => $user->email]) }}</p>
                    <form method="POST" action="{{ route('verification.send') }}" class="mt-3">
                        @csrf
                        <button type="submit" class="min-h-11 rounded border border-accent px-4 font-medium text-accent hover:bg-accent/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                            {{ __('settings.profile.resend') }}
                        </button>
                    </form>
                </div>
            @endunless

            <form method="POST" action="{{ route('settings.profile.update') }}" class="mt-4 space-y-5">
                @csrf
                @method('PUT')

                <x-form.field name="name" maxlength="255" autocomplete="name" :label="__('settings.profile.name')" :value="$user->name" />

                <x-form.field name="email" type="email" maxlength="255" autocomplete="email" :label="__('settings.profile.email')" :value="$user->email" />

                <x-form.field name="current_password" type="password" autocomplete="current-password" :required="false"
                    :label="__('settings.profile.current_password')" :hint="__('settings.profile.current_password_hint')" />

                <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                    {{ __('settings.profile.submit') }}
                </button>
            </form>
        </section>

        <section class="mt-10">
            <h2 class="text-xl font-semibold">{{ __('settings.password.title') }}</h2>

            @if (session('settings_saved') === 'password')
                <p role="status" class="mt-4 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ __('settings.password.saved') }}</p>
            @endif

            <form method="POST" action="{{ route('settings.password.update') }}" class="mt-4 space-y-5">
                @csrf
                @method('PUT')

                <x-form.field name="old_password" type="password" autocomplete="current-password" :label="__('settings.password.old_password')" />

                <x-form.field name="new_password" type="password" autocomplete="new-password" :label="__('settings.password.new_password')" :hint="__('account.register.password_hint', ['min' => 12])" />

                <x-form.field name="new_password_confirmation" type="password" autocomplete="new-password" :label="__('settings.password.new_password_confirmation')" />

                <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                    {{ __('settings.password.submit') }}
                </button>
            </form>
        </section>
    </section>
</x-layouts.app>
