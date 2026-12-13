<?php

use App\Http\Middleware\AuthenticateFeedbackToken;
use App\Mcp\Servers\FeedbackServer;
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
