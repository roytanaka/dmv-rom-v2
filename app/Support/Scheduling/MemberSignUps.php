<?php

namespace App\Support\Scheduling;

use App\Models\Group;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\SignUp;
use App\Policies\SchedulePolicy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * One Member's Sign-ups across every Group (spec #814 ticket #1026, spec #898 ticket #1044),
 * start-ordered (then by Sign-up id), with Shift, kind, Schedule, Group and Tour eager-loaded.
 * The Dashboard's My next Shifts reads {@see upcoming()}; My Calendar reads {@see between()}.
 *
 * Every seat links to its Schedule, so a seat the Member can't open is left out: a Group that no
 * longer runs scheduling or is not active (the Group page 404s), and a Schedule the
 * {@see SchedulePolicy::view()} rule hides (a draft). The Group rule runs in SQL; the policy
 * runs on the loaded rows. A Sign-up on another Group's open Shift or a self-serve Shift is a
 * Sign-up like any other.
 */
final class MemberSignUps
{
    /**
     * Up to $limit of the Member's Sign-ups on Shifts that haven't started, soonest first. A
     * Shift leaves once it starts, the same bound {@see Shift::hasStarted()} reads. The policy
     * runs page by page and stops once the list is full.
     *
     * @return Collection<int, SignUp>
     */
    public static function upcoming(Member $member, int $limit): Collection
    {
        return self::query($member)
            ->where('shifts.starts_at', '>', CarbonImmutable::now())
            ->lazy($limit)
            ->filter(fn (SignUp $signUp) => self::canOpen($member, $signUp))
            ->take($limit)
            ->values()
            ->collect();
    }

    /**
     * The Member's Sign-ups on Shifts starting in [$from, $until), past or not.
     *
     * @return Collection<int, SignUp>
     */
    public static function between(Member $member, CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        // A bound in the org zone would be written to SQL as its wall-clock digits; the column is UTC.
        return self::query($member)
            ->where('shifts.starts_at', '>=', $from->utc())
            ->where('shifts.starts_at', '<', $until->utc())
            ->get()
            ->filter(fn (SignUp $signUp) => self::canOpen($member, $signUp))
            ->values()
            ->toBase();
    }

    /**
     * The Groups the Member holds any Sign-up in, past or ahead, under the same rules as the
     * entries (the Group runs scheduling and is active; the Schedule is one the Member may
     * open). My Calendar's Group filter (#1048) offers these. By name.
     *
     * @return Collection<int, Group>
     */
    public static function groups(Member $member): Collection
    {
        return Schedule::query()
            ->whereHas('group', fn (Builder $group) => $group->runsScheduling())
            ->whereHas('signUps', fn (Builder $signUps) => $signUps->where('sign_ups.member_id', $member->getKey()))
            ->with('group')
            ->get()
            ->filter(fn (Schedule $schedule) => $member->can('view', $schedule))
            ->map(fn (Schedule $schedule) => $schedule->group)
            ->unique('id')
            ->sortBy('name')
            ->values()
            ->toBase();
    }

    /** @return Builder<SignUp> */
    private static function query(Member $member): Builder
    {
        return SignUp::query()
            ->select('sign_ups.*')
            ->join('shifts', 'shifts.id', '=', 'sign_ups.shift_id')
            ->where('sign_ups.member_id', $member->getKey())
            ->whereHas('shift.schedule.group', fn (Builder $group) => $group->runsScheduling())
            ->with(['shift.kind', 'shift.schedule.group', 'tour'])
            ->orderBy('shifts.starts_at')
            ->orderBy('sign_ups.id');
    }

    private static function canOpen(Member $member, SignUp $signUp): bool
    {
        return $member->can('view', $signUp->shift->schedule);
    }
}
