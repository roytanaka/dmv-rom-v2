<?php

namespace App\Features;

use App\Support\Flags\Flag;

/**
 * The first Feature flag (#1086, ADR-0042 §10): hides the super-tier Flag status page at
 * /officer/site-status/flags (the Site status row's Flags tab, #1171), which shows every flag's Rollout. It proves the path: a flagged route,
 * the shared `flags` prop, the switch commands and the switch log.
 */
class FlagStatusPage extends Flag
{
    public string $name = 'flag-status-page';

    public const ?int CLEANUP_ISSUE = 1118;
}
