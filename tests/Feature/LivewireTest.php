<?php

use App\Http\Middleware\SetLocale;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;
use Tests\Fixtures\Livewire\LanguageProbe;

/**
 * The routes Livewire adds to the application, found by what they do. Livewire puts a short code in
 * its paths (livewire-8cc45633/update), so they are matched by pattern and not by an exact name.
 */
function livewireRoute(string $pattern, string $method): ?Illuminate\Routing\Route
{
    return collect(Route::getRoutes()->getRoutes())
        ->first(fn ($route) => preg_match($pattern, $route->uri()) && in_array($method, $route->methods()));
}

describe('installation', function () {
    it('is installed', function () {
        expect(class_exists(Livewire::class))->toBeTrue();
    });

    it('serves its own script from this application', function () {
        $route = livewireRoute('#^livewire[^/]*/livewire\.js$#', 'GET');

        expect($route)->not->toBeNull();

        $this->get('/'.$route->uri())->assertOk();
    });

    it('loads that script on the home page', function () {
        $route = livewireRoute('#^livewire[^/]*/livewire\.js$#', 'GET');

        $this->get('/')->assertSee('<script src="'.url($route->uri()).'', false);
    });

    it('loads the styles that keep its loading indicators hidden until they are needed', function () {
        $this->get('/')->assertSee('[wire\\:loading]', false);
    });

    it('asks no other website for anything on the home page', function () {
        // Fonts, scripts and styles from other sites tell those sites who visits and when.
        $html = $this->get('/')->getContent();

        preg_match_all('/<(?:script|link|img|iframe|source)\b[^>]*\b(?:src|href)="(https?:\/\/[^"]+)"/i', $html, $found);

        // The application's own address is not "another website", and neither is the development server
        // of Vite on this same machine, which announces itself in public/hot while it runs.
        $own = [url('/')];

        if (file_exists(public_path('hot'))) {
            $own[] = trim(file_get_contents(public_path('hot')));
        }

        $others = array_values(array_filter(
            $found[1],
            fn ($url) => collect($own)->doesntContain(fn ($prefix) => str_starts_with($url, $prefix)),
        ));

        expect($others)->toBe([]);
    });
});

describe('components', function () {
    it('render and answer to an action', function () {
        App::setLocale('es');

        Livewire::test(LanguageProbe::class)
            ->assertSet('shown', '')
            ->call('show')
            ->assertSet('shown', 'es');
    });

    it('use the language being used', function (string $locale, string $water) {
        App::setLocale($locale);

        Livewire::test(LanguageProbe::class)
            ->call('show')
            ->assertSet('shown', $locale)
            ->assertSee($water);
    })->with([
        'Spanish' => ['es', 'Agua potable'],
        'English' => ['en', 'Drinking water'],
    ]);

    it('answer in the language of the person, because their requests go through the language middleware', function () {
        // Without this, the page would load in English and every click would answer in Spanish.
        $route = livewireRoute('#^livewire[^/]*/update$#', 'POST');

        expect($route)->not->toBeNull();

        $middleware = app('router')->resolveMiddleware($route->gatherMiddleware());

        expect($middleware)->toContain(SetLocale::class);
    });
});
