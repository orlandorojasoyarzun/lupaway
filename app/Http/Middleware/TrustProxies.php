<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustProxies as Middleware;
use Illuminate\Http\Request;

/**
 * Behind the proxy of the host the address and the scheme that the application sees are the proxy's. It believes the proxy,
 * and only the ones it was told to trust, about who the person is and whether they came by https.
 *
 * The name of the site is not taken from the proxy: the links of the emails are built from it, and if a header could change
 * it, a link to recover a password could lead somewhere else.
 */
class TrustProxies extends Middleware
{
    protected $headers = Request::HEADER_X_FORWARDED_FOR
        | Request::HEADER_X_FORWARDED_PORT
        | Request::HEADER_X_FORWARDED_PROTO;

    /**
     * "*" for every proxy, or a list of addresses separated by commas. Nothing until it is told, so a header that anybody can
     * write does not choose the address of the person. It is read in each request, so a test can change it.
     *
     * @return array<int, string>|string|null
     */
    protected function proxies()
    {
        $trusted = config('app.trusted_proxies');

        if (! is_string($trusted) || trim($trusted) === '') {
            return null;
        }

        $trusted = trim($trusted);

        return in_array($trusted, ['*', '**'], true)
            ? $trusted
            : array_values(array_filter(array_map('trim', explode(',', $trusted))));
    }
}
