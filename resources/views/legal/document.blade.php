{{-- The privacy policy and the terms share this page: the text is in lang/*/privacy.php and lang/*/terms.php, the same
     sections in both languages. A text can name {controller}, {email}, {session_cookie}, {terms} and {privacy}. --}}
@php
    $link = fn (string $route, string $text) => '<a href="'.e(route($route)).'" class="text-accent underline underline-offset-4 hover:no-underline">'.e($text).'</a>';

    $tokens = [
        '{controller}' => e(config('legal.controller')),
        '{email}' => '<a href="mailto:'.e(config('legal.email')).'" class="text-accent underline underline-offset-4 hover:no-underline">'.e(config('legal.email')).'</a>',
        '{session_cookie}' => '<code>'.e(config('session.cookie')).'</code>',
        '{terms}' => $link('terms', __('terms.title')),
        '{privacy}' => $link('privacy', __('privacy.title')),
    ];

    // The text is escaped first and the tokens are filled in after, with values that were escaped on their own.
    $fill = fn (string $text) => strtr(e($text), $tokens);

    $date = \Illuminate\Support\Carbon::parse(config('legal.updated'))->locale(app()->getLocale())->isoFormat(__('legal.date_format'));
@endphp
<x-layouts.app :title="__($page.'.title')">
    <article class="mx-auto w-full max-w-3xl">
        <h1 class="text-3xl font-semibold text-accent sm:text-4xl">{{ __($page.'.title') }}</h1>
        <p class="mt-2 text-sm text-content-muted">{{ __('legal.last_updated', ['date' => $date]) }}</p>

        @foreach (__($page.'.sections') as $id => $section)
            <section class="mt-8" aria-labelledby="{{ $id }}">
                <h2 id="{{ $id }}" class="text-xl font-semibold text-accent">{{ $section['heading'] }}</h2>

                @foreach ($section['paragraphs'] as $paragraph)
                    <p class="mt-3 leading-relaxed">{!! $fill($paragraph) !!}</p>
                @endforeach

                @isset($section['list'])
                    <ul class="mt-3 list-disc space-y-2 ps-6 leading-relaxed">
                        @foreach ($section['list'] as $item)
                            <li>{!! $fill($item) !!}</li>
                        @endforeach
                    </ul>
                @endisset

                @foreach ($section['after'] ?? [] as $paragraph)
                    <p class="mt-3 leading-relaxed">{!! $fill($paragraph) !!}</p>
                @endforeach
            </section>
        @endforeach
    </article>
</x-layouts.app>
