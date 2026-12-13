<?php

namespace App\Listeners;

use App\Http\Middleware\EnsureSessionIdentity;
use App\Models\Member;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Saves who signed in, by id and email, to the session (#1022), so {@see EnsureSessionIdentity}
 * can tell when a staging reseed has put someone else under the same Member id. Runs on every
 * sign-in: the form, a Remember me cookie, and the support operator's become and stop.
 */
class RememberSignedInMember
{
    public function __construct(private Request $request) {}

    public function handle(Login $event): void
    {
        if (! $this->request->hasSession()) {
            return;
        }

        /** @var Member $member */
        $member = $event->user;

        EnsureSessionIdentity::remember($this->request->session(), EnsureSessionIdentity::MEMBER_KEY, $member);
    }
}
