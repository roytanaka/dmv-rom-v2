<?php

namespace App\Http\Middleware;

use App\Mcp\Servers\FlagsServer;
use App\Models\Member;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Feature flag MCP endpoint's door (ADR-0042 §11, #1088): a Flags token, a Sanctum bearer
 * token with the `flags` ability, whose owner passes {@see Member::isSupportOperator()} on this
 * request. Read directly, never through a Gate, so super-tier doesn't get it through
 * `Gate::before` (ADR-0017 §5), as for a Feedback token (ADR-0041 §3). No environment check:
 * this endpoint runs in production.
 *
 * On success the `sanctum` guard becomes the request's default, so the tools read the owner
 * with `$request->user()`.
 */
class AuthenticateFlagsToken
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $member = Auth::guard('sanctum')->user();

        abort_unless($member instanceof Member, 401);

        abort_unless(
            in_array(FlagsServer::ABILITY, $member->currentAccessToken()->abilities ?? [], true) && $member->isSupportOperator(),
            403,
        );

        Auth::shouldUse('sanctum');

        return $next($request);
    }
}
