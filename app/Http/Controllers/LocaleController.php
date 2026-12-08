<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\RemembersChoices;
use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LocaleController extends Controller
{
    use RemembersChoices;

    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'locale' => ['required', Rule::in(config('app.supported_locales'))],
        ]);

        $request->user()?->forceFill(['locale' => $validated['locale']])->save();

        return redirect($this->sameSiteReferer($request))
            ->withCookie($this->longLivedCookie($request, SetLocale::COOKIE, $validated['locale']));
    }
}
