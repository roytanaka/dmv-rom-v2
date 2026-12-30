<?php

use App\Http\Middleware\EnsureCodeOfConductAccepted;
use App\Http\Middleware\EnsureMemberCanSignIn;
use App\Http\Middleware\EnsurePasswordIsChosen;
use App\Http\Middleware\EnsureSessionIdentity;
use App\Http\Middleware\EnsureTierOpensPage;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LocalizeFromReferer;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRedirectFilter;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationRoutes;
use Mcamara\LaravelLocalization\Middleware\LaravelLocalizationViewPath;
use Mcamara\LaravelLocalization\Middleware\LocaleCookieRedirect;
use Mcamara\LaravelLocalization\Middleware\LocaleSessionRedirect;
use Sentry\Laravel\Integration;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    // The Legacy import keeps its commands in its own module (app/Legacy/, spec #1114).
    ->withCommands([__DIR__.'/../app/Legacy/Commands'])
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(append: [
            // A session kept across a staging reseed must still be the same person (#1022).
            EnsureSessionIdentity::class,
            // Before Inertia shares props, so a departed Member is never served a page.
            EnsureMemberCanSignIn::class,
            // A tier None Member opens only their Legacy home pages (#1176).
            EnsureTierOpensPage::class,
            HandleInertiaRequests::class,
            // After Inertia, so a visit gets Inertia's redirect to Set password (#1177).
            EnsurePasswordIsChosen::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // mcamara/laravel-localization — resolves the locale from the URL prefix
        // and translated path segments (ADR-0008). Applied per-route via the
        // localized route group in routes/web.php.
        $middleware->alias([
            'localize' => LaravelLocalizationRoutes::class,
            'localizationRedirect' => LaravelLocalizationRedirectFilter::class,
            'localeSessionRedirect' => LocaleSessionRedirect::class,
            'localeCookieRedirect' => LocaleCookieRedirect::class,
            'localeViewPath' => LaravelLocalizationViewPath::class,
            // A non-localized write answers in the language of the page that sent it (#668).
            'localizeFromReferer' => LocalizeFromReferer::class,
            // Renewal steps 2 to 4 send a Member back to the code of conduct until it is accepted.
            'renewal.code-of-conduct' => EnsureCodeOfConductAccepted::class,
        ]);

        // The sidebar:state cookie is written client-side by the shadcn
        // SidebarProvider (document.cookie), so it's unencrypted; except it so
        // the server can read it back to seed the sidebar's open state.
        $middleware->encryptCookies(except: ['sidebar:state']);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Crash reports to Sentry (ADR-0024 §10, #493): every reported exception, scrubbed of
        // email addresses by config/sentry.php. Does nothing when no DSN is set.
        Integration::handles($exceptions);

        // A 419 (CSRF token mismatch) almost always means the session expired
        // while the page sat open. Never show the bare "Page Expired" screen:
        // a guest goes to sign-in and lands back on the page they were on; a
        // signed-in member goes back to that page with a fresh token. 303 so
        // Inertia follows with a GET after a PUT/PATCH/DELETE.
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            // An Inertia visit that ends in 403, 404 or 500 would show the error page in
            // Inertia's modal over the old page. Send the browser to the URL itself instead,
            // so it gets the full branded page (resources/views/errors, #1183). Writes keep
            // their response, so the visit doesn't repeat a POST as a GET.
            if ($request->isMethod('GET')
                && $request->header('X-Inertia')
                && ! $request->expectsJson()
                && in_array($response->getStatusCode(), [403, 404, 500], true)) {
                return Inertia::location($request->fullUrl());
            }

            if ($response->getStatusCode() !== 419 || $request->expectsJson()) {
                return $response;
            }

            $previous = url()->previous();
            $sameOrigin = $previous === url('/') || str_starts_with($previous, url('/').'/');

            if (Auth::check()) {
                return redirect()->to($sameOrigin ? $previous : route('dashboard'), 303);
            }

            if ($sameOrigin && $previous !== route('login')) {
                redirect()->setIntendedUrl($previous);
            }

            return redirect()->route('login', status: 303)->with('sessionExpired', true);
        });
    })->create();
