<?php

function pageLanguage(string $browser, array $cookies = []): string
{
    $response = test()->withCookies($cookies)->withHeaders(['Accept-Language' => $browser])->get('/');

    preg_match('/<html lang="([^"]+)"/', $response->getContent(), $found);

    return $found[1] ?? '';
}

describe('choosing the language', function () {
    it('remembers the choice in a cookie', function (string $locale) {
        $response = $this->post('/locale', ['locale' => $locale]);

        $response->assertRedirect()->assertCookie('locale', $locale);
    })->with(['es', 'en']);

    it('is kept for a long time, so it does not have to be chosen again', function () {
        $cookie = $this->post('/locale', ['locale' => 'en'])->getCookie('locale', false);

        // Roughly a year; the exact moment depends on the clock.
        expect($cookie->getExpiresTime())->toBeGreaterThan(now()->addDays(300)->getTimestamp())
            ->and($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->getSameSite())->toBe('lax');
    });

    it('wins over what the browser asks for', function (string $browser, string $chosen) {
        expect(pageLanguage($browser, ['locale' => $chosen]))->toBe($chosen);
    })->with([
        'English chosen, Spanish browser' => ['es-CL,es;q=0.9', 'en'],
        'Spanish chosen, English browser' => ['en-US,en;q=0.9', 'es'],
    ]);

    it('applies on the pages after the choice, not only on the one that saved it', function () {
        $cookie = $this->post('/locale', ['locale' => 'en'])->getCookie('locale');

        // Test requests do not carry cookies over by themselves, so the browser's part is done by hand.
        expect(pageLanguage('es', ['locale' => $cookie->getValue()]))->toBe('en');
    });
});

describe('a language that is not offered', function () {
    it('is refused and nothing is remembered', function (mixed $locale) {
        $response = $this->post('/locale', ['locale' => $locale]);

        $response->assertSessionHasErrors('locale')->assertCookieMissing('locale');
    })->with([
        'another language' => 'fr',
        'nothing' => '',
        'a path' => '../../etc/passwd',
        'a path hidden after a valid one' => 'en/../es',
        'upper case' => 'EN',
        'with spaces' => ' en ',
        'a list' => [['en', 'es']],
        'a very long text' => str_repeat('en', 3000),
    ]);

    it('is refused when it is missing altogether', function () {
        $this->post('/locale')->assertSessionHasErrors('locale');
    });

    it('left in the cookie is ignored, and the browser decides again', function (string $cookie) {
        expect(pageLanguage('en', ['locale' => $cookie]))->toBe('en')
            ->and(pageLanguage('es', ['locale' => $cookie]))->toBe('es');
    })->with([
        'unknown language' => 'fr',
        'a path' => '../../x',
        'upper case' => 'EN',
        'empty' => '',
    ]);
});

describe('after choosing', function () {
    it('goes back to the page where the choice was made', function () {
        $this->from(url('/some/page'))->post('/locale', ['locale' => 'en'])
            ->assertRedirect(url('/some/page'));
    });

    it('never sends anyone to another site', function () {
        $this->withHeader('Referer', 'https://evil.example/phishing')
            ->post('/locale', ['locale' => 'en'])
            ->assertRedirect('/');
    });

    it('goes to the home page when it does not know where the person came from', function () {
        $this->post('/locale', ['locale' => 'en'])->assertRedirect('/');
    });

    it('works for someone who is not logged in', function () {
        $this->assertGuest();

        $this->post('/locale', ['locale' => 'en'])->assertRedirect();
    });

    it('can not be done with a plain link, because it changes something', function () {
        $this->get('/locale?locale=en')->assertStatus(405);
    });
});
