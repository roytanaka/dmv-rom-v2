<?php

namespace App\Http\Middleware;

use App\Mcp\Servers\FeedbackServer;
use App\Models\Member;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The feedback MCP endpoint's door (ADR-0041). Two jobs:
 *
 *   1. Layer two of the environment boundary: 404 outside {@see FeedbackServer::ENVIRONMENTS},
 *      before anything else, so a refactor that registers the route in production still
 *      refuses.
 *   2. A Feedback token: a Sanctum bearer token with the `feedback` ability, whose owner
 *      passes {@see Member::isSupportOperator()} on this request. Read directly, never
 *      through a Gate, so super-tier doesn't get it through `Gate::before` (ADR-0017 §5).
 *
 * On success the `sanctum` guard becomes the request's default, so the MCP tools read the
 * owner with `$request->user()` and the token with `currentAccessToken()`.
 */
class AuthenticateFeedbackToken
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment(FeedbackServer::ENVIRONMENTS), 404);

        $member = Auth::guard('sanctum')->user();

        abort_unless($member instanceof Member, 401);

        abort_unless(
            in_array(FeedbackServer::ABILITY, $member->currentAccessToken()->abilities ?? [], true) && $member->isSupportOperator(),
            403,
        );

        Auth::shouldUse('sanctum');

        return $next($request);
    }
}
