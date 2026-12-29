<?php

namespace App\Support;

use App\Models\HoursRecord;
use App\Models\Member;
use Illuminate\Support\Collection;

/**
 * One Member's **Hours record** matrix for one fiscal year (#409, #1149, ADR-0022 §8) — every
 * Group they have hours in, broken out by month April to March with scheduled, extra and total
 * apart and a year-to-date column, plus the fiscal years they may pick.
 *
 * My Hours builds it for the signed-in Member; the Member record builds it for the Member on
 * file (#1147). Both read the same payload, so the two views can never disagree.
 */
class MemberHoursMatrix
{
    /**
     * The payload for one Member and fiscal year: `fiscalYear`, `fiscalYears` (pickable,
     * newest first), `months` (twelve columns) and `groups` (one row per Group with hours).
     *
     * @return array{fiscalYear: int, fiscalYears: list<int>, months: list<array{year_month: string, month: string}>, groups: list<array<string, mixed>>}
     */
    public static function for(Member $member, int $fiscalYear): array
    {
        $months = OrgTime::fiscalYearMonths($fiscalYear);

        $records = HoursRecord::query()
            ->where('member_id', $member->getKey())
            ->whereIn('year_month', $months)
            ->with('group')
            ->get();

        return [
            'fiscalYear' => $fiscalYear,
            'fiscalYears' => self::pickableFiscalYears($member),
            'months' => array_map(fn (string $yearMonth): array => [
                'year_month' => $yearMonth,
                'month' => OrgTime::monthStart($yearMonth),
            ], $months),
            'groups' => self::groupsMatrix($records, $months),
        ];
    }

    /**
     * The fiscal years the Member may pick — every year up to the current one that they have any
     * hours in, plus the current fiscal year so there is always somewhere to land, newest first. Read across
     * all of the Member's records, not just the window in view, so the picker can reach a
     * year two back (§8).
     *
     * @return list<int>
     */
    private static function pickableFiscalYears(Member $member): array
    {
        $current = OrgTime::currentFiscalYear();

        // Never a year after the current one (#1254), even with a record dated in the future.
        return HoursRecord::query()
            ->where('member_id', $member->getKey())
            ->distinct()
            ->pluck('year_month')
            ->map(fn (string $yearMonth): int => OrgTime::fiscalYearOf($yearMonth))
            ->push($current)
            ->filter(fn (int $year): bool => $year <= $current)
            ->unique()
            ->sortDesc()
            ->values()
            ->all();
    }

    /**
     * The Member's records folded into one row per Group, each a twelve-month matrix in
     * April-to-March order with a year-to-date total. A Group appears iff the Member has
     * hours in it within the window; a month with nothing on file reads zero, not a gap, so
     * the twelve columns always line up. Ordered by Group name for a stable display.
     *
     * All rows for a (Group, month) are summed — the no-meeting bucket and any meeting rows
     * together — so the total is the Member's whole contribution, matching the report a Chair
     * sees. Scheduled and extra stay apart (what the app counted vs. what they told it, §8).
     *
     * @param  Collection<int, HoursRecord>  $records
     * @param  array<int, string>  $months
     * @return list<array<string, mixed>>
     */
    private static function groupsMatrix(Collection $records, array $months): array
    {
        return $records
            ->groupBy('group_id')
            ->map(function (Collection $groupRecords) use ($months): array {
                $group = $groupRecords->first()->group;

                $cells = collect(array_map(function (string $yearMonth) use ($groupRecords): array {
                    $forMonth = $groupRecords->where('year_month', $yearMonth);
                    $scheduled = (int) $forMonth->sum('scheduled_hours');
                    $extra = (int) $forMonth->sum('extra_hours');

                    return [
                        'year_month' => $yearMonth,
                        'scheduled_hours' => $scheduled,
                        'extra_hours' => $extra,
                        'total_hours' => $scheduled + $extra,
                    ];
                }, $months));

                return [
                    'id' => $group->getKey(),
                    'name' => $group->name,
                    'months' => $cells->all(),
                    'ytd' => [
                        'scheduled_hours' => (int) $cells->sum('scheduled_hours'),
                        'extra_hours' => (int) $cells->sum('extra_hours'),
                        'total_hours' => (int) $cells->sum('total_hours'),
                    ],
                ];
            })
            ->sortBy('name')
            ->values()
            ->all();
    }
}
