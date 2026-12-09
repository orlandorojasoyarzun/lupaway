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
