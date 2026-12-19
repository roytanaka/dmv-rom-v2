<?php

namespace App\Http\Middleware;

use App\Models\Member;
use App\Support\Authorization\NoneTierPages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces {@see NoneTierPages} (ADR-0038 §4, #1176): a tier None Member opens only the pages it
 * lists, and every other page answers 403. The Dashboard sends them to the Calendar, so signing in
 * lands on a page they can open.
 */
class EnsureTierOpensPage
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Member|null $member */
        $member = $request->user();
        $route = $request->route();

        if ($member === null || ! NoneTierPages::restricts($member) || ! $route instanceof Route) {
            return $next($request);
        }

        if ($route->getName() === 'dashboard') {
            return redirect()->route('calendar');
        }

        abort_unless(NoneTierPages::opens($member, $route), 403);

        return $next($request);
    }
}
