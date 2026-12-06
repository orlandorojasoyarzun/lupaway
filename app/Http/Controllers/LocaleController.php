<?php

namespace App\Http\Controllers;

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    private const ONE_YEAR_IN_MINUTES = 60 * 24 * 365;

    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', Rule::in(config('app.supported_locales'))],
        ]);

        $request->user()?->forceFill(['locale' => $validated['locale']])->save();

        $cookie = Cookie::make(
            SetLocale::COOKIE,
            $validated['locale'],
            self::ONE_YEAR_IN_MINUTES,
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax',
        );

        return redirect($this->sameSiteReferer($request))->withCookie($cookie);
    }

    /**
     * The referer is sent by the client, so it is only followed when it points back to this site.
     */
    private function sameSiteReferer(Request $request): string
    {
        $referer = (string) $request->headers->get('referer');

        return parse_url($referer, PHP_URL_HOST) === $request->getHost() ? $referer : '/';
    }
}
