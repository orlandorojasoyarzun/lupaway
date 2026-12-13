<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Laravel waits up to 30 seconds for the breach service. A slow response
        // should not leave someone staring at a frozen registration form.
        $this->app->extend(
            UncompromisedVerifier::class,
            fn ($verifier, $app) => new NotPwnedVerifier($app[HttpFactory::class], timeout: 3),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Length and not being leaked matter more than composition rules.
        Password::defaults(fn () => Password::min(12)->uncompromised());

        // Sending a proposal, good or bad, counts: a person can not flood the form to fill the queue of moderators.
        RateLimiter::for('places', fn (Request $request) => Limit::perMinute(5)->by($request->user()->id));

        // Saving the settings asks for the current password to change the email, so every try counts, good or bad.
        RateLimiter::for('settings', fn (Request $request) => Limit::perMinute(5)->by($request->user()->id));

        // The map of the home page asks again every time it is moved, and anyone can ask: the limit is by address.
        RateLimiter::for('map', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        Gate::define('moderate', fn (User $user) => $user->role->canModerate());
        Gate::define('administer', fn (User $user) => $user->role->canAdminister());
    }
}
