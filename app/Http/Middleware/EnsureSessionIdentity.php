<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ImpersonationController;
use App\Models\Member;
use App\Support\SessionIdentity;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A session stays the same person (#1022). Staging keeps sessions across a reseed, and the
 * reseed can put a different person under the same Member id. A request whose Member, or whose
 * impersonating support operator, is no longer the person the session saved
 * ({@see SessionIdentity}) is signed out, never resumed as someone else.
 */
class EnsureSessionIdentity
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Member|null $member */
        $member = $request->user();

        if ($member === null) {
            return $next($request);
        }

        $session = $request->session();

        if (! SessionIdentity::confirm($session, SessionIdentity::MEMBER, $member->getKey(), $member->email)) {
            return $this->signOut($request);
        }

        $operatorId = $session->get(ImpersonationController::OPERATOR_KEY);

        if ($operatorId !== null) {
            $operatorEmail = Member::whereKey($operatorId)->value('email');

            if (! SessionIdentity::confirm($session, SessionIdentity::OPERATOR, $operatorId, $operatorEmail)) {
                return $this->signOut($request);
            }
        }

        return $next($request);
    }

    /**
     * Sign this session out only. Not a full logout: that would cycle the remember token of the
     * person now under this id, and break their own "Remember me".
     */
    private function signOut(Request $request): Response
    {
        Auth::guard('web')->logoutCurrentDevice();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
