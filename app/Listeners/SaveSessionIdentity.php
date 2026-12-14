<?php

namespace App\Listeners;

use App\Models\Member;
use App\Support\SessionIdentity;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Saves who signed in to the session (#1022, {@see SessionIdentity}), so a staging reseed that
 * puts someone else under the same Member id signs the session out. Runs on every sign-in: the
 * form, a Remember me cookie, and the support operator's become and stop.
 */
class SaveSessionIdentity
{
    public function __construct(private Request $request) {}

    public function handle(Login $event): void
    {
        if (! $this->request->hasSession()) {
            return;
        }

        /** @var Member $member */
        $member = $event->user;

        SessionIdentity::save($this->request->session(), SessionIdentity::MEMBER, $member);
    }
}
