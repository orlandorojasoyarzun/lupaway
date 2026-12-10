<?php

use Illuminate\Support\Facades\Http;

/**
 * The names that the messages of validation give to the fields of the forms of an account. Without them the
 * messages say "El campo email" or "El campo password_confirmation", which is the name of the field in the code.
 */
const ACCOUNT_FIELDS = ['name', 'email', 'password', 'password_confirmation'];

describe('the names of the fields', function () {
    it('exist in every language, written for people and not as the name used in the code', function (string $locale, string $field) {
        $name = trans("validation.attributes.$field", [], $locale);

        expect($name)->not->toBe("validation.attributes.$field")
            ->and($name)->not->toContain('_');

        // In English some names are the same word as the field ("name", "password"), which is fine.
        if ($locale === 'es') {
            expect($name)->not->toBe($field);
        }
    })->with(function () {
        foreach (['es', 'en'] as $locale) {
            foreach (ACCOUNT_FIELDS as $field) {
                yield "$locale: $field" => [$locale, $field];
            }
        }
    });

    it('are written in each language, not copied from one to the other', function (string $field) {
        expect(trans("validation.attributes.$field", [], 'es'))->not->toBe(trans("validation.attributes.$field", [], 'en'));
    })->with(ACCOUNT_FIELDS);
});

describe('the messages of a failed sign up', function () {
    it('call each field by its name in the language of the person', function (string $browser, string $locale) {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('0018A45C4D1DEF81644B54AB7F969B88D65:1')]);

        $response = test()->withHeaders(['Accept-Language' => $browser])->from('/register')->post('/register', [
            'name' => '',
            'email' => 'not-an-email',
            'password' => 'short',
            'password_confirmation' => 'other',
        ]);

        $messages = $response->baseResponse->getSession()->get('errors')['default']['messages'];

        expect($messages['name'][0])->toContain(trans('validation.attributes.name', [], $locale))
            ->and($messages['email'][0])->toContain(trans('validation.attributes.email', [], $locale))
            ->and($messages['password'][0])->toContain(trans('validation.attributes.password', [], $locale));
    })->with([
        'Spanish browser' => ['es', 'es'],
        'English browser' => ['en', 'en'],
    ]);

    it('never show the name of a field as it is written in the code', function () {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response('0018A45C4D1DEF81644B54AB7F969B88D65:1')]);

        $response = test()->withHeaders(['Accept-Language' => 'es'])->from('/register')->post('/register', [
            'name' => '',
            'email' => 'not-an-email',
            'password' => 'a-long-password-9',
            'password_confirmation' => 'other',
        ]);

        $all = collect($response->baseResponse->getSession()->get('errors')['default']['messages'])->flatten()->implode(' ');

        expect($all)->not->toMatch('/\b(?:email|password|password_confirmation)\b/');
    });
});
