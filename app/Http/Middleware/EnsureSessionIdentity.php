<?php

namespace App\Http\Middleware;

use App\Http\Controllers\ImpersonationController;
use App\Listeners\RememberSignedInMember;
use App\Models\Member;
use Closure;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A session stays the same person (#1022). Staging keeps sessions across a reseed, and the
 * reseed can put a different person under the same Member id. The session saves the id and
 * email of who signed in ({@see RememberSignedInMember}) and, during an impersonation, of the
 * support operator. A request whose Member, or whose operator, still has that id but no longer
 * that email is signed out, never resumed as someone else.
 *
 * A saved id that differs from the session's Member means a sign-in this check did not see (a
 * session opened before it, or a test's actingAs): the pair is saved again from the Member.
 */
class EnsureSessionIdentity
{
    public const MEMBER_KEY = 'signed_in_member';

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Member|null $member */
        $member = $request->user();

        if ($member === null) {
            return $next($request);
        }

        $session = $request->session();

        if (! $this->stillHolds($session, self::MEMBER_KEY, $member->getKey(), $member->email)) {
            return $this->signOut($request);
        }

        $operatorId = $session->get(ImpersonationController::OPERATOR_KEY);

        if ($operatorId !== null) {
            $operatorEmail = Member::whereKey($operatorId)->value('email');

            if ($operatorEmail === null || ! $this->stillHolds($session, ImpersonationController::OPERATOR_IDENTITY_KEY, $operatorId, $operatorEmail)) {
                return $this->signOut($request);
            }
        }

        return $next($request);
    }

    /** Save who the Member under this session key is, by id and email. */
    public static function remember(Session $session, string $key, Member $member): void
    {
        $session->put($key, ['id' => $member->getKey(), 'email' => $member->email]);
    }

    /** Whether the Member with this id still has the email the session saved for it. */
    private function stillHolds(Session $session, string $key, int|string $id, ?string $email): bool
    {
        $saved = $session->get($key);

        if ((string) ($saved['id'] ?? '') !== (string) $id) {
            $session->put($key, ['id' => $id, 'email' => $email]);

            return true;
        }

        return $saved['email'] === $email;
    }

    private function signOut(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
