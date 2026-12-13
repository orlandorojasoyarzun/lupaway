<?php

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;

/**
 * A field of the form component, as the page would render it after a failed attempt in which the framework
 * sent every field back with what the person typed.
 */
function fieldAfterFailure(string $name, string $type): string
{
    Route::middleware('web')->get('/field-under-test', fn () => Blade::render(
        '<x-form.field :name="$name" :type="$type" label="Label" />',
        ['name' => $name, 'type' => $type],
    ));

    return test()->withSession(['_old_input' => [$name => 'typed-by-the-person']])->get('/field-under-test')->getContent();
}

describe('the field of a form', function () {
    it('gives back what the person typed in a field of text', function (string $type) {
        expect(fieldAfterFailure('email', $type))->toContain('value="typed-by-the-person"');
    })->with(['text', 'email']);

    it('never gives a password back, even if the framework sent it with the typed values', function () {
        expect(fieldAfterFailure('password', 'password'))->not->toContain('typed-by-the-person');
    });
});

/**
 * A field of the form component as the page draws it, with the errors that a failed attempt left in the session.
 *
 * @param  array<string, array<int, string>>  $errors
 */
function fieldWithErrors(array $errors, string $attributes = 'name="email" type="email"'): string
{
    Route::middleware('web')->group(function () use ($errors, $attributes) {
        Route::get('/field-with-errors', fn () => Blade::render('<x-form.field '.$attributes.' label="Label" />'));
        Route::post('/field-that-fails', fn () => back()->withErrors($errors));
    });

    return test()->from('/field-with-errors')->followingRedirects()->post('/field-that-fails')->getContent();
}

describe('the look of a field that failed', function () {
    it('writes the error in the colour of errors and not in the one of links and titles', function () {
        $html = fieldWithErrors(['email' => ['Not an email.']]);

        expect($html)->toMatch('#<p id="email-error"[^>]*class="[^"]*\btext-danger\b[^"]*"#')
            ->and($html)->not->toMatch('#<p id="email-error"[^>]*class="[^"]*\btext-accent\b#');
    });

    it('marks the error with an icon, so it does not depend on the colour alone', function () {
        $html = fieldWithErrors(['email' => ['Not an email.']]);

        expect($html)->toMatch('#<p id="email-error".*?<svg\b[^>]*aria-hidden="true"[^>]*>.*?</svg>.*?Not an email\.#s');
    });

    it('has no error colour and no icon while nothing failed', function () {
        $html = fieldWithErrors([]);

        expect($html)->not->toContain('text-danger')
            ->and($html)->not->toContain('<svg');
    });

    it('outlines the field that failed with the colour of errors', function () {
        $html = fieldWithErrors(['email' => ['Not an email.']]);

        expect($html)->toMatch('#<input\b(?=[^>]*\baria-invalid="true")(?=[^>]*\bborder-danger\b)[^>]*>#');
    });
});

describe('the edge of a field', function () {
    it('has its own colour, stronger than the line of the cards', function () {
        $html = fieldWithErrors([]);

        expect($html)->toMatch('#<input\b[^>]*class="[^"]*\bborder-field-border\b#')
            ->and($html)->not->toMatch('#<input\b[^>]*class="[^"]*\bborder-line\b#');
    });

    it('looks switched off when the field can be read but not changed, so it does not look like one to fill in', function () {
        $html = fieldWithErrors([], 'name="email" type="email" value="ana@example.com" readonly');

        expect($html)->toMatch('#<input\b(?=[^>]*\breadonly\b)(?=[^>]*\btext-content-muted\b)[^>]*>#');
    });

    it('does not look switched off when it can be changed', function () {
        expect(fieldWithErrors([]))->not->toMatch('#<input\b[^>]*\btext-content-muted\b#');
    });
});

describe('the select of a form', function () {
    function renderedSelect(): string
    {
        Route::middleware('web')->get('/select-under-test', fn () => Blade::render(
            '<x-form.select name="kind" label="Kind" placeholder="Choose" :options="$options" />',
            ['options' => ['a' => 'A']],
        ));

        return test()->get('/select-under-test')->getContent();
    }

    it('draws its own arrow, so it looks the same in every browser and has room from the edge', function () {
        $html = renderedSelect();

        expect($html)->toContain('appearance-none')
            ->and($html)->toContain('pe-10')
            ->and($html)->toContain('<svg')
            ->and($html)->toContain('text-content-muted');
    });

    it('asks to choose with an empty first option when it has a placeholder', function () {
        expect(renderedSelect())->toMatch('#<option value="">Choose</option>#');
    });

    it('has no empty option when it has no placeholder, as when the person already has a value', function () {
        Route::middleware('web')->get('/select-without-placeholder', fn () => Blade::render(
            '<x-form.select name="kind" label="Kind" :options="$options" value="a" />',
            ['options' => ['a' => 'A', 'b' => 'B']],
        ));

        $html = test()->get('/select-without-placeholder')->getContent();

        expect($html)->not->toContain('value=""')
            ->and($html)->toMatch('#<option value="a"\s+selected\s*>\s*A#')
            ->and(substr_count($html, '<option'))->toBe(2);
    });

    it('lets the click go through the arrow to the select', function () {
        expect(renderedSelect())->toMatch('/<svg[^>]*pointer-events-none/')
            ->and(renderedSelect())->toMatch('/<svg[^>]*aria-hidden="true"/');
    });
});
