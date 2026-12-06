<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        App::setLocale($this->languageFor($request));

        return $next($request);
    }

    private function languageFor(Request $request): string
    {
        $supported = config('app.supported_locales');

        // A saved choice follows the person to every device, so it beats this device's cookie.
        $saved = $request->user()?->locale;

        if (in_array($saved, $supported, true)) {
            return $saved;
        }

        // The cookie comes from the client, so it only counts when it holds a language we offer.
        $chosen = $request->cookie(self::COOKIE);

        if (in_array($chosen, $supported, true)) {
            return $chosen;
        }

        // Weighs the browser's preferences (q=0.9) and falls back to the first supported language.
        return $request->getPreferredLanguage($supported) ?? $supported[0];
    }
}
