<?php

use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\SetPasswordController;
use Illuminate\Support\Facades\Route;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

// Sign in, Forgot password and Reset password (ADR-0008 §5, #1284), in both languages:
// /login ↔ /fr/connexion, /forgot-password ↔ /fr/mot-de-passe-oublie and
// /reset-password/{token} ↔ /fr/reinitialiser-mot-de-passe/{token}. The route names and the
// English addresses are unchanged, so links and emails already sent keep working. A page in
// French builds its links in French, so a signed-out visit to a French page lands on the French
// sign-in and a reset asked for in French emails the French link.
Route::group([
    'prefix' => LaravelLocalization::setLocale(),
    'middleware' => ['localize', 'guest'],
], function () {
    Route::get(LaravelLocalization::transRoute('routes.login'), [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post(LaravelLocalization::transRoute('routes.login'), [AuthenticatedSessionController::class, 'store']);

    Route::get(LaravelLocalization::transRoute('routes.password.request'), [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post(LaravelLocalization::transRoute('routes.password.request'), [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get(LaravelLocalization::transRoute('routes.password.reset'), [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post(LaravelLocalization::transRoute('routes.password.store'), [NewPasswordController::class, 'store'])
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
