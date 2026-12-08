<?php

use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ThemeController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::post('/locale', LocaleController::class)->name('locale.update');
Route::post('/theme', ThemeController::class)->name('theme.update');

// Placeholder areas, to be replaced by the real moderation and admin panels.
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/moderation', fn () => 'Moderation')->middleware('can:moderate');
    Route::get('/admin', fn () => 'Administration')->middleware('can:administer');
});
