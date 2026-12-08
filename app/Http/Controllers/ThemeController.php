<?php

namespace App\Http\Controllers;

use App\Enums\Theme;
use App\Http\Controllers\Concerns\RemembersChoices;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ThemeController extends Controller
{
    use RemembersChoices;

    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'theme' => ['required', Rule::enum(Theme::class)],
        ]);

        $request->user()?->forceFill(['theme' => $validated['theme']])->save();

        return redirect($this->sameSiteReferer($request))
            ->withCookie($this->longLivedCookie($request, Theme::COOKIE, $validated['theme']));
    }
}
