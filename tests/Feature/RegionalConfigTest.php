<?php

it('is named LupaWay', function () {
    expect(config('app.name'))->toBe('LupaWay');
});

it('uses Spanish as the language with English as fallback', function () {
    expect(config('app.locale'))->toBe('es')
        ->and(config('app.fallback_locale'))->toBe('en');
});

it('generates test data with Chilean formats', function () {
    expect(config('app.faker_locale'))->toBe('es_CL');
});

it('stores dates in UTC to avoid daylight saving problems', function () {
    expect(config('app.timezone'))->toBe('UTC');
});
