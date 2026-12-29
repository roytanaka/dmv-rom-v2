<?php

namespace App\Support;

use App\Models\Booking;
use App\Models\Group;
use App\Models\HoursRecord;
use App\Models\SignUp;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Summary Visitor Interactions (#451, PRD #443, ADR-0023 §6) — the department's headline visitor
 * number, composed in exactly one place. Given the DMV root Group and a fiscal year it returns,
 * for every Group in the tree that carries visitor data of its own, a twelve-month April-to-March
 * figure over that Group's whole subtree, plus the year-to-date.
 *
 * **The composition rule, for every Group, with no special cases** (ADR-0023 §6):
 *
 * > a Group's figure for a month is the sum of that Group's **Sign-ups** (`visitor_count` +
 * > `extra_interaction_count`), its **booked group tours** (the Booking's `visitors`), and its
 * > **extra interactions** ({@see HoursRecord::$extra_interactions}), rolled up through the whole
 * > sub-Group subtree.
 *
 * Three sources, one rule. On a group tour the visitors are the Booking's, counted once: Sign-ups
 * on a Shift that has a Booking add nothing, so a tour with three docents does not count its
 * group three times. This is {@see TourStatistics}' rule (ADR-0032 §12). A Booking counts once its
 * Shift has ended, so the current year never counts expected visitors in advance (#1254).
 *
 * Legacy assembled the same figure five different ways, double-counted in two places, never read
 * the per-shift second column at all, and cut its month at a different point than the hours grid
 * beside it. All of that goes: {@see own()} is the one place the rule lives, and {@see figure()}
 * folds it over the subtree.
 *
 * **Which Groups get a row.** Every Group below the root whose *own* figure is non-zero across the
 * year — a page-less Container section (PRD #289) carries none, so it never appears, and the
 * programs beneath it do. Each listed Group's displayed figure rolls up its whole subtree, so a
 * program's sub-cohorts fold into it. Name-ordered for a stable display.
 *
 * **The Total** is the DMV root's own figure rolled up over the whole tree (#1254), the same rule
 * as {@see CommitteeHoursStatistics}' org total. It is not the sum of the rows, which would count a
 * sub-Group inside its parent's row twice. The root never appears as an ordinary row; any extra
 * interactions of its own are inside the Total. Null when no Group has figures.
 *
 * **The month window is the hours reports' window** — the same twelve {@see OrgTime} buckets, so
 * the visitor figure and the hours grid on the same screen cover the same period. A Sign-up or a
 * Booking falls in the month of its Shift's `ends_at` (ADR-0023 §4), resolved in the org zone; an
 * Hours record falls in its `year_month`. All are bucketed in PHP, so the result does not depend on
 * the engine's date handling (the sandbox note on engine drift). The queries only narrow the load
 * to the year, with a day's margin either side, so a long history is never read whole.
 */
class VisitorInteractionStatistics
{
    /**
     * @param  array<int, string>  $months  the twelve `YYYYMM` buckets, April-to-March order
     * @param  list<array<string, mixed>>  $groups  one row per Group carrying visitor data, name-ordered
     * @param  array<string, mixed>|null  $total  the root's figure over the whole tree, null when no Group has figures
     */
    private function __construct(
        public readonly array $months,
        public readonly array $groups,
        public readonly ?array $total,
    ) {}

    /**
     * Build the statistics for the DMV root Group and one fiscal year.
     */
    public static function for(Group $root, int $fiscalYear): self
    {
        $months = OrgTime::fiscalYearMonths($fiscalYear);
        $subtrees = self::subtrees($root);

        // The one place the rule lives: each Group's *own* interactions per bucket, [id][ym] => int.
        $own = self::ownFor($root, $months, $subtrees);

        // A Group below the root appears iff it carries visitor data of its own this year; its
        // figure rolls up the whole subtree. Name-ordered so the report is stable across runs.
        $groups = Group::query()
            ->whereIn('id', array_keys($subtrees))
            ->whereKeyNot($root->getKey())
            ->get()
            ->sortBy('name')
            ->filter(fn (Group $group): bool => array_sum($own[$group->getKey()]) > 0)
            ->map(fn (Group $group): array => self::figure($group, $subtrees[$group->getKey()], $own, $months))
            ->values()
            ->all();

        $total = self::figure($root, $subtrees[$root->getKey()], $own, $months);
        $hasFigures = array_sum(array_map('array_sum', $own)) > 0;

        return new self($months, $groups, $hasFigures ? $total : null);
    }

    /**
     * The composition rule as a per-Group per-month map over the root's subtree — [groupId][YYYYMM]
     * => interactions, each Group's *own* figure before any rollup. This is the report's one home
     * (ADR-0023 §6: one rule, one home, two readers), exposed so Detailed Committee Statistics can
     * break out its fourth row from the same rule and the same place rather than re-implementing it.
     * The caller rolls it up over whatever subtree its row spans.
     *
     * @param  array<int, string>  $months  the twelve `YYYYMM` buckets, April-to-March order
     * @param  array<int, list<int>>|null  $subtrees  {@see subtrees()}, when the caller has it already
     * @return array<int, array<string, int>> [groupId][YYYYMM] => interactions, seeded to zero
     */
    public static function ownFor(Group $root, array $months, ?array $subtrees = null): array
    {
        $zone = config('app.org_timezone');
        $subtreeIds = ($subtrees ?? self::subtrees($root))[$root->getKey()];

        // The year's window as instants, a day wider either side: the query only narrows the load,
        // and own() buckets each row on the org clock, so a zone edge never drops a row.
        $from = CarbonImmutable::createFromFormat('YmdHis', $months[0].'01000000', $zone)->subDay()->utc();
        $until = CarbonImmutable::createFromFormat('YmdHis', end($months).'01000000', $zone)->addMonth()->addDay()->utc();
        $inWindow = fn (Builder $shift) => $shift->where('ends_at', '>=', $from)->where('ends_at', '<', $until);

        // The three sources of the composition rule, loaded once. Sign-ups are reached through the
        // Shift's Schedule, which carries the owning Group, and leave out a Booking's Shift, whose
        // visitors are the Booking's. Bookings and Hours records carry the Group directly.
        $signUps = SignUp::query()
            ->whereHas('shift', fn (Builder $shift) => $inWindow($shift)
                ->whereDoesntHave('booking')
                ->whereHas('schedule', fn (Builder $query) => $query->whereIn('group_id', $subtreeIds)))
            ->with('shift.schedule')
            ->get();

        // A Booking counts once its Shift has ended: an upcoming tour's visitors are only expected.
        $bookings = Booking::query()
            ->whereIn('group_id', $subtreeIds)
            ->whereHas('shift', fn (Builder $shift) => $inWindow($shift)->where('ends_at', '<=', CarbonImmutable::now()))
            ->with('shift')
            ->get();

        $records = HoursRecord::query()
            ->whereIn('group_id', $subtreeIds)
            ->whereIn('year_month', $months)
            ->get();

        return self::own($subtreeIds, $months, $signUps, $bookings, $records, $zone);
    }

    /**
     * Every Group in the root's subtree mapped to its own subtree ids (self first, then every
     * descendant to any depth), from one load of the Groups table rather than a query per node.
     * The tree is tens of Groups, so it is walked in memory.
     *
     * @return array<int, list<int>> [groupId] => the ids of that Group and everything below it
     */
    private static function subtrees(Group $root): array
    {
        $children = [];
        foreach (Group::query()->get(['id', 'parent_id']) as $group) {
            if ($group->parent_id !== null) {
                $children[$group->parent_id][] = $group->id;
            }
        }

        $subtrees = [];
        $walk = function (int $id) use (&$walk, &$subtrees, $children): array {
            $ids = [$id];
            foreach ($children[$id] ?? [] as $child) {
                if (! isset($subtrees[$child])) {
                    $ids = [...$ids, ...$walk($child)];
                }
            }

            return $subtrees[$id] = $ids;
        };
        $walk($root->getKey());

        return $subtrees;
    }

    /**
     * The composition rule — every Group's own interactions per month, before any subtree rollup.
     * This is the sole place `visitor_count`, `extra_interaction_count`, a Booking's `visitors`
     * and `extra_interactions` are added together. Every subtree Group is seeded with twelve zero buckets, so a Group with
     * no data still reads zero rather than dropping out of the map.
     *
     * @param  list<int>  $subtreeIds
     * @param  array<int, string>  $months
     * @param  Collection<int, SignUp>  $signUps  Sign-ups on Shifts without a Booking
     * @param  Collection<int, Booking>  $bookings  Bookings whose Shift has ended
     * @param  Collection<int, HoursRecord>  $records
     * @return array<int, array<string, int>> [groupId][YYYYMM] => interactions
     */
    private static function own(array $subtreeIds, array $months, Collection $signUps, Collection $bookings, Collection $records, string $zone): array
    {
        $own = [];
        foreach ($subtreeIds as $id) {
            $own[$id] = array_fill_keys($months, 0);
        }

        foreach ($signUps as $signUp) {
            $groupId = $signUp->shift->schedule->group_id;
            $yearMonth = $signUp->shift->ends_at->setTimezone($zone)->format('Ym');
            if (! isset($own[$groupId][$yearMonth])) {
                continue; // outside the twelve buckets, or a Group not in the tree
            }
            $own[$groupId][$yearMonth] += (int) $signUp->visitor_count + (int) $signUp->extra_interaction_count;
        }

        foreach ($bookings as $booking) {
            $yearMonth = $booking->shift->ends_at->setTimezone($zone)->format('Ym');
            if (! isset($own[$booking->group_id][$yearMonth])) {
                continue;
            }
            $own[$booking->group_id][$yearMonth] += (int) $booking->visitors;
        }

        foreach ($records as $record) {
            if (! isset($own[$record->group_id][$record->year_month])) {
                continue;
            }
            $own[$record->group_id][$record->year_month] += (int) $record->extra_interactions;
        }

        return $own;
    }

    /**
     * One Group's report row — its twelve-month figure rolled up over its whole subtree (self plus
     * every descendant, to any depth), the year-to-date, and the incomplete marker. A month with
     * nothing on file reads zero, so the twelve columns always line up.
     *
     * @param  list<int>  $subtreeIds  the Group and every Group below it
     * @param  array<int, array<string, int>>  $own
     * @param  array<int, string>  $months
     * @return array<string, mixed>
     */
    private static function figure(Group $group, array $subtreeIds, array $own, array $months): array
    {
        $cells = array_map(function (string $yearMonth) use ($subtreeIds, $own): array {
            $interactions = 0;
            foreach ($subtreeIds as $id) {
                $interactions += $own[$id][$yearMonth] ?? 0;
            }

            return ['year_month' => $yearMonth, 'interactions' => $interactions];
        }, $months);

        return [
            'id' => $group->getKey(),
            'name' => $group->name,
            'incomplete' => $group->visitor_figures_await_booking,
            'months' => $cells,
            'ytd' => array_sum(array_column($cells, 'interactions')),
        ];
    }
}
