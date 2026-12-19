<?php

namespace App\Support\Authorization;

use App\Enums\AccessTier;
use App\Models\Member;
use Illuminate\Routing\Route;

/**
 * Which pages a signed-in Member at access tier None (a Donor or Guest) may open (ADR-0038 §4,
 * amended 2026-12-19, #1117; #1176): what the Legacy app's home pages showed them, and nothing
 * else. The Dashboard, their own Profile, the Calendar, their own Hours and News, plus Help, sign-out and the
 * Persona switch. A route allowlist, so a new page is closed to them until it is listed here.
 *
 * Super-tier is unaffected, as is a support operator in their own session. A Persona the operator
 * switched to is gated like the Member it stands for, which is how a Donor's view is checked.
 *
 * EnsureTierOpensPage enforces it; the navigation (HandleInertiaRequests) and the pages that link
 * onwards ask it too, so they never offer a page the gate refuses.
 */
final class NoneTierPages
{
    /**
     * The route names a tier None Member may open, beyond {@see AlwaysOpenRoutes}. A trailing `*`
     * matches a prefix. The language switch needs none of its own: it links to the same route in
     * French.
     *
     * @var list<string>
     */
    private const OPEN = [
        'home',
        'dashboard',
        'settings.*',
        'calendar',
        'hours',
        'news',
        'news.show',
        'help',
        'help.show',
        // Send feedback sits in the Help menu outside production (ADR-0029); it is not
        // registered in production at all.
        'feedback',
        'feedback.*',
        // The operator's switch into a Persona; the way back is in AlwaysOpenRoutes.
        'impersonation.start',
    ];

    /**
     * Whether the page rule applies to this Member at all.
     */
    public static function restricts(Member $member): bool
    {
        return $member->category->accessTier() === AccessTier::None
            && ! $member->isAllDmv()
            && ! $member->isSupportOperator();
    }

    /**
     * Whether a restricted Member may open this route: one of the open names, or their own
     * Member page.
     */
    public static function opens(Member $member, Route $route): bool
    {
        $name = (string) $route->getName();

        if ($name === 'members.show') {
            $subject = $route->parameter('member');

            return (string) ($subject instanceof Member ? $subject->getKey() : $subject) === (string) $member->getKey();
        }

        return self::opensName($name);
    }

    /**
     * Whether this Member may open a route by name: anyone the rule does not restrict, or a
     * restricted Member when the name is open to them. For a link or a menu entry to offer.
     */
    public static function lets(Member $member, string $name): bool
    {
        return ! self::restricts($member) || self::opensName($name);
    }

    /**
     * Whether a route name is one a restricted Member may open.
     */
    public static function opensName(string $name): bool
    {
        foreach ([...self::OPEN, ...AlwaysOpenRoutes::NAMES] as $open) {
            if ($name === $open || (str_ends_with($open, '*') && str_starts_with($name, rtrim($open, '*')))) {
                return true;
            }
        }

        return false;
    }
}
