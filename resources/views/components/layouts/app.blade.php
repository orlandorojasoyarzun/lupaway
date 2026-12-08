@props(['title' => null])
<!DOCTYPE html>
@php($theme = \App\Enums\Theme::current())
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($theme) data-theme="{{ $theme->value }}"@endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ? $title.' | ' : '' }}{{ config('app.name') }}</title>

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
        @livewireStyles
    </head>
    <body class="flex min-h-screen flex-col bg-stone-50 text-stone-900 antialiased">
        <a href="#main-content"
            class="sr-only rounded bg-brand-teal px-4 py-2 text-white focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50"
        >
            {{ __('layout.skip_to_content') }}
        </a>

        <header class="border-b border-brand-teal/15 bg-white">
            {{-- Phone first: the logo and the language share the first row, the account links take the second one
                 at full width. From the "sm" size up everything sits on a single row. --}}
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-3 gap-y-3 px-4 py-3 sm:gap-x-4">
                <a href="{{ url('/') }}" class="shrink-0 rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-teal sm:mr-auto">
                    <img src="{{ asset('images/lupaway-logo-horizontal.svg') }}"
                        alt="{{ config('app.name') }}"
                        width="119"
                        height="40"
                        class="h-10 w-auto"
                    >
                </a>

                <form method="POST" action="{{ route('locale.update') }}">
                    @csrf
                    {{-- Small and neutral on purpose: it is a setting, not an action, so it must not look like the
                         log in and sign up buttons next to it. Only the code is shown; the full name is announced. --}}
                    <div role="group" aria-label="{{ __('layout.language') }}" class="flex rounded-full bg-stone-100 p-0.5 text-xs font-semibold">
                        @foreach (config('app.supported_locales') as $code)
                            @php($name = config('app.locale_names.'.$code, strtoupper($code)))
                            @if ($code === app()->getLocale())
                                <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" aria-current="true" aria-label="{{ $name }}"
                                    class="min-h-9 min-w-10 rounded-full bg-white px-3 text-brand-teal shadow-sm ring-1 ring-brand-teal/20 focus-visible:outline-2 focus-visible:outline-brand-teal">
                                    {{ strtoupper($code) }}
                                </button>
                            @else
                                <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" aria-label="{{ __('layout.switch_language', ['language' => $name]) }}"
                                    class="min-h-9 min-w-10 rounded-full px-3 text-stone-600 hover:text-brand-teal focus-visible:outline-2 focus-visible:outline-brand-teal">
                                    {{ strtoupper($code) }}
                                </button>
                            @endif
                        @endforeach
                    </div>
                </form>

                <nav aria-label="{{ __('layout.main_navigation') }}" class="flex w-full items-center gap-3 text-sm font-medium sm:w-auto">
                    @auth
                        <span class="min-w-0 flex-1 truncate text-stone-700 sm:flex-none">{{ auth()->user()->name }}</span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="min-h-11 whitespace-nowrap rounded px-3 text-brand-teal underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-brand-teal">
                                {{ __('layout.log_out') }}
                            </button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="flex min-h-11 flex-1 items-center justify-center whitespace-nowrap rounded border border-brand-teal px-3 text-brand-teal hover:bg-brand-teal/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-teal sm:flex-none">
                            {{ __('layout.log_in') }}
                        </a>
                        <a href="{{ route('register') }}" class="flex min-h-11 flex-1 items-center justify-center whitespace-nowrap rounded bg-brand-teal px-4 text-white hover:bg-brand-teal/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-teal sm:flex-none">
                            {{ __('layout.register') }}
                        </a>
                    @endauth
                </nav>
            </div>
        </header>

        <main id="main-content" tabindex="-1" class="mx-auto w-full max-w-6xl flex-1 px-4 py-8">
            {{ $slot }}
        </main>

        <footer class="border-t border-brand-teal/15 bg-white">
            <div class="mx-auto max-w-6xl px-4 py-6 text-sm text-stone-600">
                {{ config('app.name') }} &middot; {{ now()->year }}
            </div>
        </footer>

        @livewireScripts
    </body>
</html>
