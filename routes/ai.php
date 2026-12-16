<?php

use App\Http\Middleware\AuthenticateFeedbackToken;
use App\Http\Middleware\AuthenticateFlagsToken;
use App\Mcp\Servers\FeedbackServer;
use App\Mcp\Servers\FlagsServer;
use Laravel\Mcp\Facades\Mcp;

// The feedback MCP endpoint (ADR-0041). Outside the localized route groups and the `web`
// middleware: no session, no CSRF, a Feedback token on every request. Layer one of the
// environment boundary: registered only in local and staging (and testing, for the test
// suite). The middleware refuses everywhere else as layer two.
if (app()->environment(FeedbackServer::ENVIRONMENTS)) {
    Mcp::web('/mcp/feedback', FeedbackServer::class)
        ->middleware(AuthenticateFeedbackToken::class)
        ->name('mcp.feedback');
}

// The Feature flag MCP endpoint (ADR-0042 §11, #1088). A server of its own, registered in
// every environment, production included, since flags matter there; the feedback server
// above stays off in production. A Flags token on every request.
Mcp::web('/mcp/flags', FlagsServer::class)
    ->middleware(AuthenticateFlagsToken::class)
    ->name('mcp.flags');
