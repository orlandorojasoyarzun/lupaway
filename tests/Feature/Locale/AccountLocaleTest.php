<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

function pageLanguageFor(?User $user, string $browser, array $cookies = []): string
{
    $client = $user ? test()->actingAs($user) : test();

    $response = $client->withCookies($cookies)->withHeaders(['Accept-Language' => $browser])->get('/');

    preg_match('/<html lang="([^"]+)"/', $response->getContent(), $found);

    return $found[1] ?? '';
}

describe('saving the choice in the account', function () {
    it('is stored when someone who is logged in chooses a language', function (string $locale) {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/locale', ['locale' => $locale])->assertCookie('locale', $locale);

        expect($user->fresh()->locale)->toBe($locale);
    })->with(['es', 'en']);

    it('replaces the previous choice', function () {
        $user = User::factory()->create(['locale' => 'es']);

        $this->actingAs($user)->post('/locale', ['locale' => 'en']);

        expect($user->fresh()->locale)->toBe('en');
    });

    it('is left untouched when the new choice is refused', function () {
        $user = User::factory()->create(['locale' => 'es']);

        $this->actingAs($user)->post('/locale', ['locale' => 'fr'])->assertSessionHasErrors('locale');

        expect($user->fresh()->locale)->toBe('es');
    });

    it('only changes the account of the person who made it', function () {
        $someoneElse = User::factory()->create(['locale' => 'es']);
        $user = User::factory()->create(['locale' => 'es']);

        $this->actingAs($user)->post('/locale', ['locale' => 'en']);

        expect($someoneElse->fresh()->locale)->toBe('es');
    });

    it('starts empty for a new account, so nothing is imposed', function () {
        expect(User::factory()->create()->fresh()->locale)->toBeNull();
    });
});

describe('what the account decides', function () {
    it('wins over what the browser asks for', function (string $browser, string $chosen) {
        $user = User::factory()->create(['locale' => $chosen]);

        expect(pageLanguageFor($user, $browser))->toBe($chosen);
    })->with([
        'English account, Spanish browser' => ['es-CL,es;q=0.9', 'en'],
        'Spanish account, English browser' => ['en-US,en;q=0.9', 'es'],
    ]);

    it('wins over the cookie of this device, which may be older than a change made elsewhere', function (string $chosen, string $cookie) {
        $user = User::factory()->create(['locale' => $chosen]);

        expect(pageLanguageFor($user, '', ['locale' => $cookie]))->toBe($chosen);
    })->with([
        'English account, Spanish cookie' => ['en', 'es'],
        'Spanish account, English cookie' => ['es', 'en'],
    ]);

    it('leaves the cookie and the browser in charge when the account has no choice', function () {
        $user = User::factory()->create(['locale' => null]);

        // The test client keeps cookies once given, so the cookie case goes last.
        expect(pageLanguageFor($user, 'en'))->toBe('en')
            ->and(pageLanguageFor($user, 'es'))->toBe('es')
            ->and(pageLanguageFor($user, 'es', ['locale' => 'en']))->toBe('en');
    });

    it('is ignored when the stored value is not a language we offer', function () {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['locale' => 'fr']);

        expect(pageLanguageFor($user->fresh(), 'en'))->toBe('en')
            ->and(pageLanguageFor($user->fresh(), 'es'))->toBe('es');
    });

    it('does not apply to someone who is not logged in', function () {
        User::factory()->create(['locale' => 'en']);

        expect(pageLanguageFor(null, 'es'))->toBe('es');
    });
});

describe('protection of the stored language', function () {
    it('can not be set through mass assignment', function () {
        $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'a-long-password-9', 'locale' => 'en']);

        expect($user->fresh()->locale)->toBeNull();
    });

    it('can not be changed from the profile form', function () {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($user)->put('/user/profile-information', [
            'name' => 'Ana Pérez',
            'email' => 'ana@example.com',
            'locale' => 'en',
        ]);

        expect($user->fresh()->locale)->toBeNull();
    });
});
