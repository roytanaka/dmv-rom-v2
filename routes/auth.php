<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\SetPasswordController;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

Route::middleware('guest')->group(function () {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.store');
});

Route::middleware('auth')->group(function () {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});

// Set password (#1177, ADR-0035 §7): where a Member who signed in with the First sign-in chooses
// their v2 password (/set-password ↔ /fr/definir-mot-de-passe). EnsurePasswordIsChosen sends them
// here from every other page until they save one.
Route::group([
    'prefix' => LaravelLocalization::setLocale(),
    'middleware' => ['localize', 'auth'],
], function () {
    Route::get(LaravelLocalization::transRoute('routes.set-password'), [SetPasswordController::class, 'edit'])
        ->name('set-password');
    Route::put(LaravelLocalization::transRoute('routes.set-password'), [SetPasswordController::class, 'update'])
        ->name('set-password.update');
});
