<?php

namespace App\Support;

use App\Models\Group;
use App\Models\Shift;
use App\Models\SignUp;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Wayfinders activity (#1152, spec #1147) — the org report that replaces Legacy's Project
 * Activity Report. For one month, each Member beside each Visitor Wayfinders Schedule they held
 * a Sign-up on, one row per pair however many Shifts they worked. Every Schedule state counts,
 * draft included: about 40% of Legacy's rows came from events hidden from sign-up. Sub-groups of
 * Visitor Wayfinders are not included (Legacy had none).
 *
 * The screen and its CSV both read this payload, so the two can never disagree.
 */
class WayfindersActivity
{
    /**
     * The payload for one month (its first instant on the org wall clock): `month` in view,
     * `months` the picker offers (newest first) and `rows` (Member, Schedule), sorted by
     * surname, given name, then Schedule.
     *
     * @return array{month: array{value: string, month: string}, months: list<array{value: string, month: string}>, rows: list<array{member: string, schedule: string}>}
     */
    public static function for(CarbonImmutable $month): array
    {
        $wayfinders = Group::where('slug', Group::WAYFINDERS_SLUG)->firstOrFail();

        return [
            'month' => self::monthOption($month),
            'months' => self::pickableMonths($wayfinders, $month),
            'rows' => self::rows($wayfinders, $month),
        ];
    }

    /**
     * One row per Member and Schedule with a Sign-up on a Shift starting in the month.
     *
     * @return list<array{member: string, schedule: string}>
     */
    private static function rows(Group $wayfinders, CarbonImmutable $month): array
    {
        return SignUp::query()
            ->whereHas('shift', fn (Builder $shift) => self::onWayfinders($shift, $wayfinders)
                ->where('starts_at', '>=', $month->utc())
                ->where('starts_at', '<', $month->addMonth()->utc()))
            ->with(['member', 'shift.schedule'])
            ->get()
            ->unique(fn (SignUp $signUp): string => $signUp->member_id.'-'.$signUp->shift->schedule_id)
            ->sortBy(fn (SignUp $signUp): string => $signUp->member->surnameKey()."\0".mb_strtolower($signUp->shift->schedule->name))
            ->map(fn (SignUp $signUp): array => [
                'member' => $signUp->member->nameLastFirst(),
                'schedule' => $signUp->shift->schedule->name,
            ])
            ->values()
            ->all();
    }

    /**
     * The months the picker offers, newest first: from this month back to the earliest month any
     * Wayfinders Sign-up's Shift started in, stretched either way to reach the month in view, so
     * an older or a future pick always has its own option.
     *
     * @return list<array{value: string, month: string}>
     */
    private static function pickableMonths(Group $wayfinders, CarbonImmutable $month): array
    {
        $thisMonth = OrgTime::now()->startOfMonth();
        $oldest = $month->min($thisMonth);
        $earliest = self::onWayfinders(Shift::query(), $wayfinders)->whereHas('signUps')->min('starts_at');
        if ($earliest !== null) {
            $oldest = $oldest->min(CarbonImmutable::parse($earliest, 'UTC')->setTimezone(config('app.org_timezone'))->startOfMonth());
        }

        $months = [];
        for ($cursor = $month->max($thisMonth); $cursor->gte($oldest); $cursor = $cursor->subMonth()) {
            $months[] = self::monthOption($cursor);
        }

        return $months;
    }

    /**
     * Shifts on a Schedule Visitor Wayfinders owns, whatever its state.
     *
     * @param  Builder<Shift>  $shifts
     * @return Builder<Shift>
     */
    private static function onWayfinders(Builder $shifts, Group $wayfinders): Builder
    {
        return $shifts->whereHas('schedule', fn (Builder $schedule) => $schedule->where('group_id', $wayfinders->getKey()));
    }

    /**
     * A month as the page reads it: the `YYYY-MM` query value and its first day as an ISO date,
     * for a localized month name.
     *
     * @return array{value: string, month: string}
     */
    private static function monthOption(CarbonImmutable $month): array
    {
        return ['value' => $month->format('Y-m'), 'month' => $month->toDateString()];
    }
}
