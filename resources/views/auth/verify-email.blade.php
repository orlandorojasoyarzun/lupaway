<x-layouts.app :title="__('account.verify.title')">
    <section class="mx-auto w-full max-w-md py-4 sm:py-8">
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('account.verify.title') }}</h1>
        <p class="mt-3 text-content-muted">{{ __('account.verify.intro', ['email' => auth()->user()->email]) }}</p>

        {{-- Fortify keeps a fixed word in the session, not a text, so each language gets its own here. --}}
        @if (session('status') === \Laravel\Fortify\Fortify::VERIFICATION_LINK_SENT)
            <p role="status" class="mt-6 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ __('account.verify.sent') }}</p>
        @endif

        <p class="mt-6 text-sm text-content-muted">{{ __('account.verify.resend_help') }}</p>

        <form method="POST" action="{{ route('verification.send') }}" class="mt-3">
            @csrf
            <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                {{ __('account.verify.resend') }}
            </button>
        </form>
    </section>
</x-layouts.app>
