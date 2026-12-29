<?php

namespace App\Mcp\Servers;

use App\Http\Middleware\AuthenticateFlagsToken;
use App\Mcp\Tools\ListFeatureFlags;
use App\Mcp\Tools\SwitchFeatureFlag;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

/**
 * The Feature flag MCP server (ADR-0042 §11, #1088): lets an assistant holding a Flags token
 * list the flags and switch one on the maintainer's request. Served at `/mcp/flags`
 * (routes/ai.php) in every environment, production included, behind
 * {@see AuthenticateFlagsToken}. A server of its own, so a Flags token never reaches
 * the feedback board, nor a Feedback token the flags.
 */
#[Name('DMV-ROM Feature flags')]
#[Version('1.0.0')]
#[Instructions('List and switch DMV-ROM Feature flags. list_flags lists each flag and who it is on for (everyone, Member emails, Group names). switch_flag switches one flag on or off for everyone, for Members by email, or for the Members of Groups by name. Switch only on the maintainer’s request; every switch is logged.')]
class FlagsServer extends Server
{
    /** The one ability a Flags token carries. */
    public const ABILITY = 'flags';

    protected array $tools = [
        ListFeatureFlags::class,
        SwitchFeatureFlag::class,
    ];
}
