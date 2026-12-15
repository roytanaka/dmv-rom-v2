<?php

namespace App\Support\Scheduling;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\SignUp;
use App\Support\LocalizedUrl;
use App\Support\RouteSegments;
use Illuminate\Support\Collection;

/**
 * The links on an empty "my Shifts" line (#1026, #1044): the Schedule section of each of the
 * Member's own Groups that runs scheduling, by name. Own means a belonging standing in an active
 * Group, as the rail's My Groups reads it. Empty for a Member with no such Group. The Dashboard's
 * My next Shifts panel and My Calendar both show them.
 */
final class ScheduleLinks
{
    /**
     * @return list<array{name: string, href: string}>
     */
    public static function for(Member $member): array
    {
        $section = RouteSegments::localized('scheduling', app()->getLocale());

        return self::groups($member)
            ->map(fn (Group $group) => [
                'name' => $group->name,
                'href' => LocalizedUrl::path('groups.show', ['group' => $group->slug, 'section' => $section]),
            ])
            ->values()
            ->all();
    }

    /**
     * The Member's own Groups that run scheduling, by name: a belonging standing in an active
     * Group. My Calendar's Group filter (#1048) offers these too.
     *
     * @return Collection<int, Group>
     */
    public static function groups(Member $member): Collection
    {
        return $member->memberships()
            ->with('group')
            ->get()
            ->filter(fn (GroupMember $membership) => $membership->status->countsAsBelonging())
            ->map(fn (GroupMember $membership) => $membership->group)
            ->filter(fn (Group $group) => $group->has_scheduling && $group->isActive())
            ->unique('id')
            ->sortBy('name')
            ->values()
            ->toBase();
    }

    /** The Schedule a Sign-up's Shift sits on, the link each of the Member's Shifts opens. */
    public static function toSchedule(SignUp $signUp): string
    {
        return LocalizedUrl::path('groups.scheduling.show', [
            'group' => $signUp->shift->schedule->group->slug,
            'schedule' => $signUp->shift->schedule->id,
        ]);
    }
}
