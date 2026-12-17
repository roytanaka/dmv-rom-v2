<?php

namespace App\Legacy\Scheduling;

use App\Legacy\Run;

/**
 * Reception's scheduling (spec #1114, #1134), on the Visitor Guides pattern
 * ({@see VisitorGuidesScheduling}). The field map:
 *
 * | Legacy | v2 |
 * | --- | --- |
 * | `receptionSchedules` row | a Schedule. A second row for a month is left out: Legacy reads the first |
 * | `YYYYMM` | the first and last day of that month |
 * | `MONTH_YEAR` | the name ("December, 2026") |
 * | `notes` | the description |
 * | `status` | `edit` (only the Scheduler sees it) is a draft. `final` (posted for sign-up) and `confirm` are published |
 * | `receptionscheduledTours` row | one seat. The rows that agree on `YYYYMM`, `Date`, `Time` and `TimeEnd` are one Shift, and its capacity is how many they are |
 * | `YYYYMM` | the Schedule |
 * | `Date`, `Time` | the start, on the museum's wall clock |
 * | `TimeEnd` | the end, as Legacy's monthly schedule shows it. A `TimeEnd` that is no time of day, or not after the start, gives a Shift with no length |
 * | `commID` | the `reception` roster row, whose `MemberID` is the Sign-up's Member. 0 is a free seat |
 * | `Visitors` | the Sign-up's visitor count. Null stays null |
 *
 * Reception has no shift kinds: every Shift has none, and its audience is the Group.
 *
 * Not imported: `Count` (the hours the Statistician credits for the seat, which is the hours
 * import's business, ADR-0022; Legacy's Who's who screen also prints `Time` + `Count` hours as
 * the end, which disagrees with `TimeEnd` on the 11:00 to 14:30 Saturdays), `Confirmed` (v2
 * records no attendance, ADR-0023 §1), `Day`, `Colour`, `IsVet`, `VetText`,
 * `receptionSchedules.confirmed`, and the tables `receptionweeklySchedule` and
 * `receptionHistory`.
 */
final class ReceptionScheduling implements GroupScheduling
{
    private const SCHEDULES = 'receptionSchedules';

    private const SEATS = 'receptionscheduledTours';

    public function symbol(): string
    {
        return 'reception';
    }

    public function import(Run $run, ScheduleWriter $to): void
    {
        $months = $to->months(self::SCHEDULES);

        $seats = $run->legacy->rows($run->legacy->table(self::SEATS)->orderBy('Date')->orderBy('Time')->orderBy('ID'));

        // The `reception` roster: its row id (`commID`) to the Member.
        $roster = $run->legacy->table($this->symbol())->where('MemberID', '>', 0)->pluck('MemberID', 'ID')->all();

        foreach ($seats as $row) {
            $rosterId = (int) $row->commID;
            $member = (int) ($roster[$rosterId] ?? 0);

            $to->seat(self::SEATS, new Seat(
                id: $row->ID,
                schedule: $months[trim((string) $row->YYYYMM)] ?? null,
                date: $row->Date,
                time: $row->Time,
                minutes: self::minutes($row->Time, $row->TimeEnd),
                member: $member ?: null,
                lostHolder: $member === 0 && $rosterId > 0 ? "commID {$rosterId}" : null,
                record: ['visitor_count' => $row->Visitors === null ? null : (int) round((float) $row->Visitors)],
            ));
        }
    }

    /** From `Time` to `TimeEnd`, or 0 when either is no time of day or the end is not after the start. */
    private static function minutes(?string $start, ?string $end): int
    {
        $start = self::minuteOfDay($start);
        $end = self::minuteOfDay($end);

        return $start === null || $end === null ? 0 : max(0, $end - $start);
    }

    /** A MariaDB `TIME` as minutes after midnight, or null when it is not a time of day (`230:00:00`). */
    private static function minuteOfDay(?string $time): ?int
    {
        if (preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', trim((string) $time), $parts) !== 1 || (int) $parts[1] > 23) {
            return null;
        }

        return (int) $parts[1] * 60 + (int) $parts[2];
    }
}
