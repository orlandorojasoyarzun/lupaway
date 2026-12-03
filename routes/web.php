<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Placeholder areas, to be replaced by the real moderation and admin panels.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/moderation', fn () => 'Moderation')->middleware('can:moderate');
    Route::get('/admin', fn () => 'Administration')->middleware('can:administer');
});
