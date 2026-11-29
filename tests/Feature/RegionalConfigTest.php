<?php

it('se llama LupaWay', function () {
    expect(config('app.name'))->toBe('LupaWay');
});

it('usa español como idioma y mantiene inglés como respaldo', function () {
    expect(config('app.locale'))->toBe('es')
        ->and(config('app.fallback_locale'))->toBe('en');
});

it('genera datos de prueba con formato chileno', function () {
    expect(config('app.faker_locale'))->toBe('es_CL');
});

it('guarda las fechas en UTC para evitar problemas con el horario de verano', function () {
    expect(config('app.timezone'))->toBe('UTC');
});
