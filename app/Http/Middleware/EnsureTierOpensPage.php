<?php

namespace App\Http\Middleware;

use App\Enums\AccessTier;
use App\Models\Member;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * A signed-in Member at access tier None (a Donor or Guest) sees what the Legacy app's home
 * pages showed them, and nothing else (ADR-0038 §4, amended 2026-12-19, #1117; #1176): their own Profile,
 * the Calendar, their own Hours and News, plus Help, sign-out and the Persona switch. Every
 * other page answers 403. The Dashboard sends them to the Calendar, so signing in lands on a
 * page they can open.
 *
 * Super-tier is unaffected, as is a support operator in their own session. A Persona the
 * operator switched to is gated like the Member it stands for, which is how a Donor's view is
 * checked; the switch routes stay open so the operator can always get back.
 *
 * The navigation asks {@see opens()} too, so it never offers a page this refuses.
 */
class EnsureTierOpensPage
{
    /**
     * The route names a tier None Member may open. A trailing `*` matches a prefix.
     * The language switch needs none of its own: it links to the same route in French.
     *
     * @var list<string>
     */
    private const OPEN = [
        'home',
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
        // Set password (#1177): a tier None Member who signed in with the First sign-in is held
        // there by EnsurePasswordIsChosen, which runs after this gate, until they save one.
        'set-password',
        'set-password.update',
        'logout',
        'impersonation.start',
        'impersonation.stop',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Member|null $member */
        $member = $request->user();
        $route = $request->route();

        if ($member === null || ! self::restricts($member) || ! $route instanceof Route) {
            return $next($request);
        }

        if ($route->getName() === 'dashboard') {
            return redirect()->route('calendar');
        }

        abort_unless(self::opens($member, $route), 403);

        return $next($request);
    }

    /**
     * Whether the page gate applies to this Member at all.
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
     * Whether a route name is one a restricted Member may open.
     */
    public static function opensName(string $name): bool
    {
        foreach (self::OPEN as $open) {
            if ($name === $open || (str_ends_with($open, '*') && str_starts_with($name, rtrim($open, '*')))) {
                return true;
            }
        }

        return false;
    }
}
