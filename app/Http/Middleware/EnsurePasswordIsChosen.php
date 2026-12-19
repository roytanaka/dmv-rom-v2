<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ImpersonationController;
use App\Models\Member;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holds a Member who signed in with the First sign-in on Set password until they save a password
 * (#1177, ADR-0035 §7). Every page sends them there, except Set password itself and sign-out. The
 * language switch is a link to Set password's twin, so it stays open too.
 *
 * Runs after HandleInertiaRequests, so an Inertia visit gets Inertia's redirect (303 after a PUT,
 * PATCH or DELETE). A support operator's impersonation session is left alone (ADR-0009): the real
 * person is the operator, who must not choose a Persona's password.
 */
class EnsurePasswordIsChosen
{
    /** The routes a Member with no password may still reach. */
    private const OPEN_ROUTES = ['set-password', 'set-password.update', 'logout', 'impersonation.stop'];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Member|null $member */
        $member = $request->user();

        if ($member === null
            || $member->hasChosenPassword()
            || $request->routeIs(...self::OPEN_ROUTES)
            || $request->session()->has(ImpersonationController::OPERATOR_KEY)) {
            return $next($request);
        }

        return redirect()->route('set-password');
    }
}
