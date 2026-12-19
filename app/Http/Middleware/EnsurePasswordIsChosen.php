<?php

namespace App\Http\Middleware;

use App\Help\HelpManifest;
use App\Http\Controllers\ImpersonationController;
use App\Models\Member;
use App\Support\Authorization\AlwaysOpenRoutes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Holds a Member who signed in with the First sign-in on Set password until they save a password
 * (#1177, ADR-0035 §7). Every page sends them there, except Set password itself, sign-out and the
 * Beta FAQ the Beta banner links. The language switch is a link to Set password's twin, so it
 * stays open too.
 *
 * Runs after HandleInertiaRequests, so an Inertia visit gets Inertia's redirect (303 after a PUT,
 * PATCH or DELETE). A support operator's impersonation session is left alone (ADR-0009): the real
 * person is the operator, who must not choose a Persona's password.
 */
class EnsurePasswordIsChosen
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Member|null $member */
        $member = $request->user();

        if ($member === null
            || $member->hasChosenPassword()
            || $request->routeIs(...AlwaysOpenRoutes::NAMES)
            || self::readsBetaFaq($request)
            || $request->session()->has(ImpersonationController::OPERATOR_KEY)) {
            return $next($request);
        }

        return redirect()->route('set-password');
    }

    /**
     * Whether this is the Beta FAQ, which the Beta banner on Set password links (#1178). It is the
     * one help article open here, as it is to a guest (ADR-0035 §6).
     */
    private static function readsBetaFaq(Request $request): bool
    {
        return $request->routeIs('help.show') && $request->route('article') === HelpManifest::BETA_FAQ;
    }
}
