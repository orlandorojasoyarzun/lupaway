<?php

namespace App\Providers;

use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory as HttpFactory;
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
    }
}
