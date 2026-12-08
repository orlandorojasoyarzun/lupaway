@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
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
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3">
                <a href="{{ url('/') }}" class="shrink-0 rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-brand-teal">
                    <img src="{{ asset('images/lupaway-logo-horizontal.svg') }}"
                        alt="{{ config('app.name') }}"
                        width="148"
                        height="50"
                        class="h-[50px] w-auto"
                    >
                </a>

                <nav aria-label="{{ __('layout.main_navigation') }}" class="flex items-center gap-4 text-sm font-medium">
                    @auth
                        <span class="text-stone-700">{{ auth()->user()->name }}</span>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="rounded px-3 py-2 text-brand-teal underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-brand-teal">
                                {{ __('layout.log_out') }}
                            </button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" class="rounded px-3 py-2 text-brand-teal underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-brand-teal">
                            {{ __('layout.log_in') }}
                        </a>
                        <a href="{{ route('register') }}" class="rounded bg-brand-teal px-4 py-2 text-white hover:bg-brand-teal/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-teal">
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
