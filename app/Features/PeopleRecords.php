<?php

namespace App\Features;

use App\Models\Member;
use App\Support\Flags\Flag;
use Laravel\Pennant\Feature;

/**
 * Hides People records (spec #1205, ADR-0038 §4, §5 and §16): the Emergency information page,
 * Add donor, Remove a Donor, Donations, Add member, and a Donor's access to their Friends Groups.
 * Off, today's pages are unchanged and the new routes answer 404. The Takes donors setting, the
 * password rule and the staging Personas are not behind it.
 */
class PeopleRecords extends Flag
{
    public string $name = 'people-records';

    public const ?int CLEANUP_ISSUE = 1217;

    /** Whether the flag is on for the Member: the one check the code behind it uses. */
    public static function isOnFor(Member $member): bool
    {
        return Feature::for($member)->active(self::class);
    }
}
