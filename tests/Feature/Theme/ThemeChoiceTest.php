<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The theme the home page declares on its <html> tag, or null when it declares none.
 * Test requests do not carry cookies over by themselves, so the browser's part is done by hand.
 */
function pageTheme(array $cookies = [], ?User $user = null): ?string
{
    $client = $user ? test()->actingAs($user) : test();

    $response = $client->withCookies($cookies)->get('/');

    preg_match('/<html\b[^>]*\bdata-theme="([^"]*)"/', $response->getContent(), $found);

    return $found[1] ?? null;
}

describe('choosing the theme', function () {
    it('remembers the choice in a cookie', function (string $theme) {
        $this->post('/theme', ['theme' => $theme])
            ->assertRedirect()
            ->assertCookie('theme', $theme);
    })->with(['light', 'dark']);

    it('is kept for a long time, so it does not have to be chosen again', function () {
        $cookie = $this->post('/theme', ['theme' => 'dark'])->getCookie('theme', false);

        expect($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(300)->getTimestamp())
            ->and($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->getSameSite())->toBe('lax');
    });

    it('is declared by the page that follows, on its html tag, so there is no flash of the wrong colours', function (string $theme) {
        $cookie = $this->post('/theme', ['theme' => $theme])->getCookie('theme');

        expect(pageTheme(['theme' => $cookie->getValue()]))->toBe($theme);
    })->with(['light', 'dark']);

    it('is not forced on anyone who has not chosen, so the phone or browser setting decides', function () {
        expect(pageTheme())->toBeNull();
    });
});

describe('a theme that is not offered', function () {
    it('is refused and nothing is remembered', function (mixed $theme) {
        $this->post('/theme', ['theme' => $theme])
            ->assertSessionHasErrors('theme')
            ->assertCookieMissing('theme');
    })->with([
        'automatic' => 'auto',
        'system' => 'system',
        'nothing' => '',
        'a path' => '../../etc/passwd',
        'a path hidden after a valid one' => 'dark/../light',
        'upper case' => 'LIGHT',
        'with spaces' => ' dark ',
        'a list' => [['light', 'dark']],
        'a very long text' => str_repeat('dark', 2000),
    ]);

    it('is refused when it is missing altogether', function () {
        $this->post('/theme')->assertSessionHasErrors('theme');
    });

    it('left in the cookie is ignored, and nothing is forced', function (string $cookie) {
        expect(pageTheme(['theme' => $cookie]))->toBeNull();
    })->with([
        'unknown theme' => 'auto',
        'a path' => '../../x',
        'upper case' => 'DARK',
        'empty' => '',
        'a script' => '"><script>alert(1)</script>',
    ]);
});

describe('after choosing', function () {
    it('goes back to the page where the choice was made', function () {
        $this->from(url('/some/page'))->post('/theme', ['theme' => 'dark'])
            ->assertRedirect(url('/some/page'));
    });

    it('never sends anyone to another site', function () {
        $this->withHeader('Referer', 'https://evil.example/phishing')
            ->post('/theme', ['theme' => 'dark'])
            ->assertRedirect('/');
    });

    it('goes to the home page when it does not know where the person came from', function () {
        $this->post('/theme', ['theme' => 'dark'])->assertRedirect('/');
    });

    it('works for someone who is not logged in', function () {
        $this->assertGuest();

        $this->post('/theme', ['theme' => 'dark'])->assertRedirect();
    });

    it('can not be done with a plain link, because it changes something', function () {
        $this->get('/theme?theme=dark')->assertStatus(405);
    });

    it('leaves the language alone', function () {
        $this->post('/theme', ['theme' => 'dark'])->assertCookieMissing('locale');
    });
});

describe('saving the choice in the account', function () {
    it('is stored when someone who is logged in chooses a theme', function (string $theme) {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/theme', ['theme' => $theme])->assertCookie('theme', $theme);

        expect($user->fresh()->theme)->toBe($theme);
    })->with(['light', 'dark']);

    it('replaces the previous choice', function () {
        $user = User::factory()->create(['theme' => 'light']);

        $this->actingAs($user)->post('/theme', ['theme' => 'dark']);

        expect($user->fresh()->theme)->toBe('dark');
    });

    it('is left untouched when the new choice is refused', function () {
        $user = User::factory()->create(['theme' => 'light']);

        $this->actingAs($user)->post('/theme', ['theme' => 'auto'])->assertSessionHasErrors('theme');

        expect($user->fresh()->theme)->toBe('light');
    });

    it('only changes the account of the person who made it', function () {
        $someoneElse = User::factory()->create(['theme' => 'light']);
        $user = User::factory()->create(['theme' => 'light']);

        $this->actingAs($user)->post('/theme', ['theme' => 'dark']);

        expect($someoneElse->fresh()->theme)->toBe('light');
    });

    it('starts empty for a new account, so nothing is imposed', function () {
        expect(User::factory()->create()->fresh()->theme)->toBeNull();
    });
});

describe('what the account decides', function () {
    it('wins over the cookie of this device, which may be older than a change made elsewhere', function (string $chosen, string $cookie) {
        $user = User::factory()->create(['theme' => $chosen]);

        expect(pageTheme(['theme' => $cookie], $user))->toBe($chosen);
    })->with([
        'dark account, light cookie' => ['dark', 'light'],
        'light account, dark cookie' => ['light', 'dark'],
    ]);

    it('leaves the cookie in charge when the account has no choice', function () {
        $user = User::factory()->create(['theme' => null]);

        expect(pageTheme(['theme' => 'dark'], $user))->toBe('dark');
    });

    it('forces nothing when neither the account nor the cookie has a choice', function () {
        $user = User::factory()->create(['theme' => null]);

        expect(pageTheme([], $user))->toBeNull();
    });

    it('is ignored when the stored value is not a theme we offer', function () {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update(['theme' => 'neon']);

        expect(pageTheme(['theme' => 'light'], $user->fresh()))->toBe('light');
    });

    it('does not apply to someone who is not logged in', function () {
        User::factory()->create(['theme' => 'dark']);

        expect(pageTheme())->toBeNull();
    });
});

describe('protection of the stored theme', function () {
    it('can not be set through mass assignment', function () {
        $user = User::create(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'a-long-password-9', 'theme' => 'dark']);

        expect($user->fresh()->theme)->toBeNull();
    });

    it('can not be changed from the profile form', function () {
        $user = User::factory()->create(['email' => 'ana@example.com']);

        $this->actingAs($user)->put('/user/profile-information', [
            'name' => 'Ana Pérez',
            'email' => 'ana@example.com',
            'theme' => 'dark',
        ]);

        expect($user->fresh()->theme)->toBeNull();
    });
});
