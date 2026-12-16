<?php

namespace Tests\Fixtures\Flags;

use App\Support\Flags\Flag;

/** A flag that names its cleanup issue, for FlagCleanupIssueTest. Never discovered by Pennant. */
class FlagWithCleanupIssue extends Flag
{
    public string $name = 'flag-with-cleanup-issue';

    public const ?int CLEANUP_ISSUE = 1;
}
