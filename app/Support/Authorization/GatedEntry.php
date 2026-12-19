<?php

namespace App\Support\Authorization;

use App\Models\Member;
use Laravel\Pennant\Feature;

/**
 * The one visibility rule for a gated nav entry: the Officer Tools rail items and the Site
 * status tabs (App\Support\SiteStatus). An entry shows when the Member passes its Gate
 * ability (`gate`, with optional `arguments`) and, for a flagged screen, its Feature `flag`
 * is on for them. A flag never grants: it only hides what the gate already allows.
 */
final class GatedEntry
{
    /**
     * @param  array{gate: string, arguments?: array<int, mixed>, flag?: class-string}  $entry
     */
    public static function visibleTo(Member $member, array $entry): bool
    {
        return $member->can($entry['gate'], $entry['arguments'] ?? [])
            && ! (isset($entry['flag']) && Feature::for($member)->inactive($entry['flag']));
    }
}
