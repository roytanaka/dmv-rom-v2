<?php

namespace App\Features;

use App\Models\Member;
use App\Support\Flags\Flag;
use Laravel\Pennant\Feature;

/**
 * Hides the new Meetings (spec #1192, ADR-0044): drafts with Publish and Unpublish, Participants,
 * meeting files, Copy, the Meetings list for non-members and the My Calendar Meetings option.
 * Off, today's Meetings tab is unchanged and the new routes answer 404.
 */
class Meetings extends Flag
{
    public string $name = 'meetings';

    public const ?int CLEANUP_ISSUE = 1203;

    /** Whether the flag is on for the Member: the one check the code behind it uses. */
    public static function isOnFor(Member $member): bool
    {
        return Feature::for($member)->active(self::class);
    }
}
