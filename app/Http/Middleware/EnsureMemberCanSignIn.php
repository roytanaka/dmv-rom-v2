<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ImpersonationController;
use App\Models\Member;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only a Member who can sign in may stay signed in (ADR-0035 §7, amended 2026-12-19, #1117; #1179): every
 * Category but Resigned, Withdrawn and Deceased. Sign-in already refuses those; this closes a
 * session that was open when the Member moved to one of them, and a Remember me cookie that would
 * restore one. The next request signs them out.
 *
 * A support operator's impersonation session is left alone (ADR-0009): the real person is the
 * operator, and the switcher's Negative Personas cannot sign in on purpose.
 */
class EnsureMemberCanSignIn
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Member|null $member */
        $member = $request->user();

        if ($member === null || $member->canSignIn() || $request->session()->has(ImpersonationController::OPERATOR_KEY)) {
            return $next($request);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
