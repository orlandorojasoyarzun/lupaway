<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Cookie as SymfonyCookie;

/**
 * What the language and theme choices have in common: a cookie that lasts about a year, and a way back
 * to the page where the choice was made that can not be turned into a redirect to another site.
 */
trait RemembersChoices
{
    private const ONE_YEAR_IN_MINUTES = 60 * 24 * 365;

    private function longLivedCookie(Request $request, string $name, string $value): SymfonyCookie
    {
        return Cookie::make(
            $name,
            $value,
            self::ONE_YEAR_IN_MINUTES,
            secure: $request->isSecure(),
            httpOnly: true,
            sameSite: 'lax',
        );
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
