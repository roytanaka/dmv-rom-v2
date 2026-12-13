<?php

namespace App\Mcp\Servers;

use App\Http\Middleware\AuthenticateFeedbackToken;
use App\Mcp\Tools\CommentOnFeedback;
use App\Mcp\Tools\GetFeedback;
use App\Mcp\Tools\ListFeedback;
use App\Mcp\Tools\SetFeedbackStatus;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The feedback board's MCP server (ADR-0041): lets an assistant holding a Feedback token
 * read and triage Feedback items (ADR-0029). Served at `/mcp/feedback` (routes/ai.php),
 * behind {@see AuthenticateFeedbackToken}.
 */
#[Name('DMV-ROM Feedback')]
#[Version('1.0.0')]
#[Instructions('Read and triage Feedback items that Testers send from the DMV-ROM staging and Beta apps. list_feedback lists items newest activity first; items are numbered and get_feedback opens one with its comments and images; comment_on_feedback replies on one, signed with this token’s name; set_feedback_status sets its status, with an optional comment.')]
class FeedbackServer extends Server
{
    /**
     * Where the endpoint exists (§2): local and staging, plus `testing` so the test suite can
     * reach it. Its own list, not the Feedback tool's "outside production" rule, so it stays
     * off in production after Beta turns feedback on there.
     */
    public const ENVIRONMENTS = ['local', 'staging', 'testing'];

    /** The one ability a Feedback token carries. */
    public const ABILITY = 'feedback';

    protected array $tools = [
        GetFeedback::class,
        ListFeedback::class,
        CommentOnFeedback::class,
        SetFeedbackStatus::class,
    ];
}
