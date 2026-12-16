<?php

namespace Tests\Fixtures\Flags;

use App\Support\Flags\Flag;

/** A flag that forgets its cleanup issue, for FlagCleanupIssueTest. Never discovered by Pennant. */
class FlagWithoutCleanupIssue extends Flag
{
    public string $name = 'flag-without-cleanup-issue';
}
