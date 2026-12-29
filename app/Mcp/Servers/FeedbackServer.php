<?php

namespace App\Mcp\Servers;

use App\Http\Middleware\AuthenticateFeedbackToken;
use App\Mcp\Tools\CommentOnFeedback;
use App\Mcp\Tools\GetFeedback;
use App\Mcp\Tools\ListFeedback;
use App\Mcp\Tools\SetFeedbackStatus;
use App\Models\Scopes\FeedbackEnvironmentScope;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The feedback board's MCP server (ADR-0041): lets an assistant holding a Feedback token
 * read and triage Feedback items (ADR-0029). Served at `/mcp/feedback` (routes/ai.php) in
 * every environment, production (Beta) included, behind {@see AuthenticateFeedbackToken}.
 * Each app's server reads only its own items ({@see FeedbackEnvironmentScope}): Beta's lists
 * only Beta items, and staging's never shows one (§2).
 */
#[Name('DMV-ROM Feedback')]
#[Version('1.0.0')]
#[Instructions('Read and triage Feedback items that Testers send from DMV-ROM. Staging and Beta each have their own server, and this one reads only the items sent from its own app. list_feedback lists items newest activity first; items are numbered and get_feedback opens one with its comments and images; comment_on_feedback replies on one, signed with this token’s name; set_feedback_status sets its status, with an optional comment.')]
class FeedbackServer extends Server
{
    /** The one ability a Feedback token carries. */
    public const ABILITY = 'feedback';

    protected array $tools = [
        GetFeedback::class,
        ListFeedback::class,
        CommentOnFeedback::class,
        SetFeedbackStatus::class,
    ];
}
