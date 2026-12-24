<?php

namespace App\Support;

use App\Models\Member;
use Illuminate\Http\Request;

/**
 * A signed-in Member's closed Beta banner (#1243, ADR-0035 §6). Kept in the session under their id,
 * so sign-out clears it and the next person on a shared computer, or a Persona in the same session,
 * still sees the banner.
 */
final class BetaBanner
{
    /** Session key: the id of the Member who closed the banner. */
    public const SESSION_KEY = 'beta_banner_closed';

    public static function close(Request $request, Member $member): void
    {
        $request->session()->put(self::SESSION_KEY, $member->id);
    }

    public static function isClosed(Request $request): bool
    {
        $member = $request->user();

        return $member instanceof Member && $request->session()->get(self::SESSION_KEY) === $member->id;
    }
}
