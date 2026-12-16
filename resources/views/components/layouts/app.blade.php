@props(['title' => null, 'description' => null, 'fit' => false])
<!DOCTYPE html>
@php($theme = \App\Enums\Theme::current())
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"@if ($theme) data-theme="{{ $theme->value }}"@endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>{{ $title ? $title.' | ' : '' }}{{ config('app.name') }}</title>
        <meta name="description" content="{{ $description ?: __('layout.description') }}">

        {{-- With a chosen theme the bar follows it; without one the phone decides, so each setting gets its colour. --}}
        @if ($theme)
            <meta name="theme-color" content="{{ $theme->barColor() }}">
        @else
            <meta name="theme-color" content="{{ \App\Enums\Theme::Light->barColor() }}" media="(prefers-color-scheme: light)">
            <meta name="theme-color" content="{{ \App\Enums\Theme::Dark->barColor() }}" media="(prefers-color-scheme: dark)">
        @endif
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

        @if (file_exists(public_path('build/manifest.json')) || file_exists(public_path('hot')))
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
        @livewireStyles
    </head>
    <body class="flex {{ $fit ? 'h-dvh' : 'min-h-screen' }} flex-col bg-page text-content antialiased">
        <a href="#main-content"
            class="sr-only rounded bg-accent px-4 py-2 text-on-accent focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50"
        >
            {{ __('layout.skip_to_content') }}
        </a>

        <header class="border-b border-line bg-card">
            {{-- Phone first: the logo and the two settings share the first row, the account links take the second
                 one at full width. From the "sm" size up everything sits on a single row. --}}
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-3 gap-y-3 px-4 py-3 sm:gap-x-4">
                <a href="{{ url('/') }}" class="shrink-0 rounded focus-visible:outline-2 focus-visible:outline-offset-4 focus-visible:outline-accent sm:mr-auto">
                    {{-- Two logos with the same drawing: the teal of the first one can not be seen on the dark theme.
                         The stylesheet shows the one that suits the theme (see app.css). --}}
                    <img src="{{ asset('images/lupaway-logo-horizontal.svg') }}"
                        alt="{{ config('app.name') }}"
                        width="107"
                        height="36"
                        class="logo-on-light h-9 w-auto min-[360px]:h-11 sm:h-12"
                    >
                    <img src="{{ asset('images/lupaway-logo-horizontal-dark.svg') }}"
                        alt="{{ config('app.name') }}"
                        width="107"
                        height="36"
                        class="logo-on-dark h-9 w-auto min-[360px]:h-11 sm:h-12"
                    >
                </a>

                <div class="flex items-center gap-2">
                    <form method="POST" action="{{ route('locale.update') }}">
                        @csrf
                        {{-- Small and neutral on purpose: these are settings, not actions, so they must not look like the
                             log in and sign up buttons. Only the code is shown; the full name is announced. --}}
                        <div role="group" aria-label="{{ __('layout.language') }}" class="flex rounded-full bg-line/50 p-0.5 text-xs font-semibold">
                            @foreach (config('app.supported_locales') as $code)
                                @php($name = config('app.locale_names.'.$code, strtoupper($code)))
                                @if ($code === app()->getLocale())
                                    <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" aria-current="true" aria-label="{{ $name }}"
                                        class="h-9 w-9 rounded-full bg-card px-2 text-accent shadow-sm ring-1 ring-accent/25 focus-visible:outline-2 focus-visible:outline-accent">
                                        {{ strtoupper($code) }}
                                    </button>
                                @else
                                    <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" aria-label="{{ __('layout.switch_language', ['language' => $name]) }}"
                                        class="h-9 w-9 rounded-full px-2 text-content-muted hover:text-accent focus-visible:outline-2 focus-visible:outline-accent">
                                        {{ strtoupper($code) }}
                                    </button>
                                @endif
                            @endforeach
                        </div>
                    </form>

                    <form method="POST" action="{{ route('theme.update') }}">
                        @csrf
                        {{-- One button for each theme, so nobody has to know which one is on. The icons are drawn here,
                             so nothing is downloaded. The one in use is marked by the server when it was chosen and by the
                             stylesheet when it was not (see app.css). --}}
                        <div role="group" aria-label="{{ __('layout.theme') }}" class="flex rounded-full bg-line/50 p-0.5">
                            <button type="submit" name="theme" value="light" data-theme-option="light" aria-label="{{ __('layout.light_mode') }}"
                                @if ($theme === \App\Enums\Theme::Light) aria-current="true" @endif
                                class="grid h-9 w-9 place-items-center rounded-full text-content-muted hover:text-accent focus-visible:outline-2 focus-visible:outline-accent">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <circle cx="12" cy="12" r="4"/>
                                    <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/>
                                </svg>
                            </button>
                            <button type="submit" name="theme" value="dark" data-theme-option="dark" aria-label="{{ __('layout.dark_mode') }}"
                                @if ($theme === \App\Enums\Theme::Dark) aria-current="true" @endif
                                class="grid h-9 w-9 place-items-center rounded-full text-content-muted hover:text-accent focus-visible:outline-2 focus-visible:outline-accent">
                                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                                    <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/>
                                </svg>
                            </button>
                        </div>
                    </form>
                </div>

                {{-- From the "sm" size up the account buttons have a fixed width that fits the longest text of the languages
                     we have, so the settings next to them do not move when the language changes. On a phone the two
                     buttons share the row in equal parts, which is stable by itself. --}}
                {{-- On wide screens the link to the home page and the name have a tight gap, because the text of each one already
                     has its own air: the fixed width of the link and the padding of the name. Someone who is not logged in
                     keeps the wider gap between the buttons. --}}
                <nav aria-label="{{ __('layout.main_navigation') }}" @class(['flex w-full items-center gap-3 text-sm font-medium sm:w-auto', 'sm:gap-1' => auth()->check()])>
                    @auth
                        <x-layouts.home-link />

                        {{-- The name of the person opens the pages of their account. A <details> works without JavaScript;
                             resources/js/menu.js adds closing it with Escape and when the person goes elsewhere. --}}
                        <details id="account-menu" class="relative min-w-0 flex-1 sm:flex-none">
                            <summary class="flex min-h-11 cursor-pointer list-none items-center gap-1 rounded sm:px-2 text-content-muted hover:text-accent focus-visible:outline-2 focus-visible:outline-accent [&::-webkit-details-marker]:hidden">
                                <span class="truncate">{{ auth()->user()->name }}</span>
                                <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false" class="shrink-0">
                                    <path d="M6 9l6 6 6-6"/>
                                </svg>
                            </summary>
                            <div role="group" aria-label="{{ __('layout.account_menu') }}" class="absolute left-0 z-20 mt-1 min-w-48 rounded border border-line bg-card p-1 shadow-lg sm:left-auto sm:right-0">
                                {{-- What is for moderators is only offered to them: for anyone else the page would be forbidden. It is one
                                     expression, because the short form of @php and the block form can not live in the same file. --}}
                                @php($pages = ['places.mine' => 'layout.my_places', 'places.create' => 'layout.propose_place', ...(auth()->user()->can('moderate') ? ['moderation.index' => 'layout.moderation'] : []), ...(auth()->user()->can('administer') ? ['admin.index' => 'layout.administration'] : []), 'settings' => 'layout.settings'])
                                @foreach ($pages as $route => $text)
                                    <a href="{{ route($route) }}" @if (request()->routeIs($route)) aria-current="page" @endif
                                        class="flex min-h-11 items-center whitespace-nowrap rounded px-3 text-accent hover:bg-accent/10 focus-visible:outline-2 focus-visible:outline-accent aria-[current=page]:font-semibold">{{ __($text) }}</a>
                                @endforeach

                                {{-- Closing the session is the last thing of the menu, apart from the pages by a line. --}}
                                <form method="POST" action="{{ route('logout') }}" class="mt-1 border-t border-line pt-1">
                                    @csrf
                                    <button type="submit" class="flex min-h-11 w-full items-center whitespace-nowrap rounded px-3 text-left text-accent hover:bg-accent/10 focus-visible:outline-2 focus-visible:outline-accent">
                                        {{ __('layout.log_out') }}
                                    </button>
                                </form>
                            </div>
                        </details>
                    @else
                        {{-- On the home page the way home would lead to where the person already is. --}}
                        @unless (request()->routeIs('home'))
                            <x-layouts.home-link />
                        @endunless
                        <a href="{{ route('login') }}" class="flex min-h-11 flex-1 items-center justify-center whitespace-nowrap rounded border border-accent px-3 text-accent hover:bg-accent/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent sm:w-24 sm:flex-none">
                            {{ __('layout.log_in') }}
                        </a>
                        <a href="{{ route('register') }}" class="flex min-h-11 flex-1 items-center justify-center whitespace-nowrap rounded bg-accent px-4 text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent sm:w-36 sm:flex-none">
                            {{ __('layout.register') }}
                        </a>
                    @endauth
                </nav>
            </div>
        </header>

        <main id="main-content" tabindex="-1" class="mx-auto w-full max-w-6xl flex-1 px-4 {{ $fit ? 'flex flex-col gap-4 py-4 sm:gap-6 sm:py-6' : 'py-8' }}">
            {{ $slot }}
        </main>

        <footer class="border-t border-line bg-card">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-6 gap-y-2 px-4 py-6 text-sm text-content-muted">
                <span>{{ config('app.name') }} &middot; {{ now()->year }}</span>

                <nav aria-label="{{ __('layout.legal_navigation') }}" class="flex gap-4">
                    <a href="{{ route('privacy') }}" class="flex min-h-11 items-center rounded underline underline-offset-4 hover:text-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">{{ __('layout.privacy') }}</a>
                    <a href="{{ route('terms') }}" class="flex min-h-11 items-center rounded underline underline-offset-4 hover:text-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">{{ __('layout.terms') }}</a>
                </nav>
            </div>
        </footer>

        @livewireScripts
    </body>
</html>
