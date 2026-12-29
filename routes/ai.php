<?php

use App\Http\Middleware\AuthenticateFeedbackToken;
use App\Http\Middleware\AuthenticateFlagsToken;
use App\Mcp\Servers\FeedbackServer;
use App\Mcp\Servers\FlagsServer;
use Laravel\Mcp\Facades\Mcp;

// The feedback MCP endpoint (ADR-0041). Outside the localized route groups and the `web`
// middleware: no session, no CSRF, a Feedback token on every request. Registered in every
// environment, production (Beta) included; each app's endpoint reads only its own items.
Mcp::web('/mcp/feedback', FeedbackServer::class)
    ->middleware(AuthenticateFeedbackToken::class)
    ->name('mcp.feedback');

// The Feature flag MCP endpoint (ADR-0042 §11, #1088). A server of its own, registered in
// every environment, production included. A Flags token on every request.
Mcp::web('/mcp/flags', FlagsServer::class)
    ->middleware(AuthenticateFlagsToken::class)
    ->name('mcp.flags');
