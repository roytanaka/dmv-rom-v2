<?php

namespace App\Listeners;

use App\Models\Member;
use App\Support\Communications\FlashMessagePopup;
use Illuminate\Auth\Events\Login;
use Illuminate\Http\Request;

/**
 * Starts a visit for the Flash Message pop-up (#1162, ADR-0043 §5): a sign-in, or a Remember me
 * restore, marks the Member's live messages due on the next page. It skips what the Sign-in log
 * skips ({@see RecordSignIn}): impersonation, and a Member who is no longer Current.
 */
class MarkFlashMessagesDue
{
    public function __construct(private Request $request) {}

    public function handle(Login $event): void
    {
        if ($this->request->routeIs('impersonation.*')) {
            return;
        }

        /** @var Member $member */
        $member = $event->user;

        if (! $member->isCurrent()) {
            return;
        }

        FlashMessagePopup::markDue($this->request, $member);
    }
}
