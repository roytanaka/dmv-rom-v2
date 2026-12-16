<?php

namespace App\Enums;

/**
 * How a Feature flag was switched (ADR-0042 §11): the artisan command on the server, or the
 * MCP tool. Stored on each switch-log row.
 */
enum FlagSwitchChannel: string
{
    case Command = 'command';
    case Mcp = 'mcp';
}
