<?php

namespace App\Support\Scheduling;

use App\Models\Member;
use App\Models\Shift;
use App\Models\SignUp;
use App\Policies\SchedulePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The Member's next Sign-ups (spec #814, ticket #1026): seats on Shifts that haven't started,
 * across every Group, soonest first, Shift, kind, Schedule and Group eager-loaded. A Shift leaves
 * once it starts, the same bound {@see Shift::hasStarted()} reads.
 *
 * Every seat links to its Schedule, so a seat the Member can't open is left out: a Group that no
 * longer runs scheduling or is not active (the Group page 404s), and a Schedule the
 * {@see SchedulePolicy::view()} rule hides (a draft). The Group rule runs in SQL;
 * the policy runs page by page and stops once the list is full.
 */
final class NextShifts
{
    /**
     * Up to $limit of the Member's upcoming Sign-ups whose Schedule they can open.
     *
     * @return Collection<int, SignUp>
     */
    public static function for(Member $member, int $limit): Collection
    {
        return SignUp::query()
            ->select('sign_ups.*')
            ->join('shifts', 'shifts.id', '=', 'sign_ups.shift_id')
            ->where('sign_ups.member_id', $member->getKey())
            ->where('shifts.starts_at', '>', CarbonImmutable::now())
            ->whereHas('shift.schedule.group', fn (Builder $group) => $group
                ->where('has_scheduling', true)
                ->active())
            ->with(['shift.kind', 'shift.schedule.group'])
            ->orderBy('shifts.starts_at')
            ->orderBy('sign_ups.id')
            ->lazy($limit)
            ->filter(fn (SignUp $signUp) => $member->can('view', $signUp->shift->schedule))
            ->take($limit)
            ->values()
            ->collect();
    }
}
