<?php

namespace App\Enums;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

enum Theme: string
{
    case Light = 'light';
    case Dark = 'dark';

    public const COOKIE = 'theme';

    /**
     * The theme this person chose, or null when they have not chosen one, so nothing is forced and the
     * setting of their phone or browser decides. A choice saved in the account follows them to every
     * device, so it beats the cookie of this one. Both come from places that can be tampered with, so
     * a value that is not a theme is ignored.
     */
    public static function current(): ?self
    {
        $saved = self::tryFrom((string) Auth::user()?->theme);

        return $saved ?? self::tryFrom((string) Request::cookie(self::COOKIE));
    }
}
