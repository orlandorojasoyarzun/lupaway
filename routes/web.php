<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ModerationController;
use App\Http\Controllers\PlaceController;
use App\Http\Controllers\PlacePageController;
use App\Http\Controllers\PlacePhotoController;
use App\Http\Controllers\PlacesMapController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ThemeController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

// What the map of the home page asks for. Public on purpose: nobody needs an account to look.
Route::get('/map/places', PlacesMapController::class)->middleware('throttle:map')->name('map.places');

// Open to everyone, and it is the policy that decides for each photo: the one of an approved place is public, the others are not.
Route::get('/places/{place}/photo', PlacePhotoController::class)->name('places.photo');

// The two legal pages, open to everyone and in the language of the person. Their text is in lang/*/privacy.php and terms.php.
Route::view('/privacy', 'legal.document', ['page' => 'privacy'])->name('privacy');
Route::view('/terms', 'legal.document', ['page' => 'terms'])->name('terms');

Route::post('/locale', LocaleController::class)->name('locale.update');
Route::post('/theme', ThemeController::class)->name('theme.update');

// The settings need a session but not a verified email: that is where a mistake in the email is mended.
Route::middleware('auth')->group(function () {
    Route::get('/settings', [SettingsController::class, 'show'])->name('settings');
    Route::put('/settings/password', [SettingsController::class, 'updatePassword'])->middleware('throttle:settings')->name('settings.password.update');
    Route::delete('/settings/account', [SettingsController::class, 'destroy'])->middleware('throttle:settings')->name('settings.account.destroy');
    Route::put('/settings/profile', [SettingsController::class, 'updateProfile'])->middleware('throttle:settings')->name('settings.profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('/places/create', 'places.create')->name('places.create');
    Route::get('/places/{place}/edit', [PlaceController::class, 'edit'])->name('places.edit');
    Route::put('/places/{place}', [PlaceController::class, 'update'])->middleware('throttle:places')->name('places.update');
    Route::get('/my-places', [PlaceController::class, 'mine'])->name('places.mine');
    Route::post('/places', [PlaceController::class, 'store'])->middleware('throttle:places')->name('places.store');

    Route::middleware('can:moderate')->group(function () {
        Route::get('/moderation', [ModerationController::class, 'index'])->name('moderation.index');
        Route::get('/moderation/places', [ModerationController::class, 'places'])->name('moderation.places');
        Route::get('/moderation/places/{place}', [ModerationController::class, 'show'])->name('moderation.show');
        Route::post('/moderation/places/{place}/approve', [ModerationController::class, 'approve'])->middleware('can:decide,place')->name('moderation.approve');
        Route::post('/moderation/places/{place}/reject', [ModerationController::class, 'reject'])->middleware('can:decide,place')->name('moderation.reject');
        Route::post('/moderation/places/{place}/reopen', [ModerationController::class, 'reopen'])->middleware('can:decide,place')->name('moderation.reopen');
    });

    Route::middleware('can:administer')->group(function () {
        Route::get('/admin', [AdminController::class, 'index'])->name('admin.index');
        Route::get('/admin/users/{user}', [AdminController::class, 'show'])->name('admin.users.show');
        Route::put('/admin/users/{user}/role', [AdminController::class, 'updateRole'])->middleware('can:changeRole,user')->name('admin.users.role');
    });
});

// The page of a place, open to everyone when the place is approved (the policy decides). It is the last of the routes of
// /places/ so that /places/create, the form, is matched first.
Route::get('/places/{place}', PlacePageController::class)->name('places.show');
