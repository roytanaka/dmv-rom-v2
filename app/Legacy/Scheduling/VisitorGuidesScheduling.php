<?php

namespace App\Legacy\Scheduling;

use App\Enums\ScheduleState;
use App\Legacy\Run;
use Carbon\CarbonImmutable;

/**
 * Visitor Guides' scheduling (spec #1114, #1129): the first Group, and the pattern for the rest.
 * The field map:
 *
 * | Legacy | v2 |
 * | --- | --- |
 * | `vgShiftTypes` row | a shift kind |
 * | `Shift`, `Active` | its name, and whether it is active. A row with no name is left out |
 * | `vgSchedules` row | a Schedule. A second row for a month is left out: Legacy reads the first |
 * | `YYYYMM` | the first and last day of that month |
 * | `MONTH_YEAR` | the name ("December, 2026") |
 * | `notes` | the description |
 * | `status` | `edit` (only the Scheduler sees it) is a draft. `final` (posted for sign-up) and `confirm` (the month is closed) are published |
 * | `vgscheduledTours` row | one seat. The rows that agree on `YYYYMM`, `Date`, `Time`, `Count` and `Type` are one Shift, and its capacity is how many they are |
 * | `YYYYMM` | the Schedule. A row with no month is on none of Legacy's schedule screens |
 * | `Date`, `Time` | the start, on the museum's wall clock |
 * | `Count` | the length in hours, which gives the end: Legacy's schedule shows `Time` to `Time` + `Count` hours. It is never copied anywhere |
 * | `Type` | the shift kind with that name, whatever the case |
 * | `MemberID` | the Sign-up's Member. The oldest rows have 0 here and name the `vg` roster row in `VgID` |
 * | `Visitors` | the Sign-up's visitor count. Null stays null |
 *
 * Not imported: `Confirmed` (v2 records no attendance, ADR-0023 §1), `Day`, `Colour`, `IsVet`
 * and `VetText` (the two-week pattern, ADR-0021 §5), `SPScheduleID` (the link to the Wayfinders
 * seat a row was made from), `vgSchedules.confirmed`, and the tables `vgweeklySchedule`,
 * `vgHistory`, `vgCategory`, `vgGalleryTheme` and `vgscheduledToursbu`.
 */
final class VisitorGuidesScheduling implements GroupScheduling
{
    private const KINDS = 'vgShiftTypes';

    private const SCHEDULES = 'vgSchedules';

    private const SEATS = 'vgscheduledTours';

    /** The `vgSchedules.status` of a month only its Scheduler sees yet. */
    private const BEING_BUILT = 'edit';

    public function symbol(): string
    {
        return 'vg';
    }

    public function import(Run $run, ScheduleWriter $to): void
    {
        $kinds = $this->kinds($run, $to);
        $months = $this->schedules($run, $to);

        $seats = $run->legacy->rows($run->legacy->table(self::SEATS)->orderBy('Date')->orderBy('Time')->orderBy('ID'));

        // The `vg` roster: its row id (`VgID`) to the Member.
        $roster = $run->legacy->table($this->symbol())->where('MemberID', '>', 0)->pluck('MemberID', 'ID')->all();

        foreach ($seats as $row) {
            $rosterId = (int) $row->VgID;
            $member = (int) $row->MemberID ?: (int) ($roster[$rosterId] ?? 0);

            $type = trim((string) $row->Type);
            $kind = $kinds[mb_strtolower($type)] ?? null;

            $to->seat(self::SEATS, new Seat(
                id: $row->ID,
                schedule: $months[trim((string) $row->YYYYMM)] ?? null,
                date: $row->Date,
                time: $row->Time,
                minutes: (int) round((float) $row->Count * 60),
                kind: $kind,
                unknownKind: $kind === null ? $type : null,
                member: $member ?: null,
                lostHolder: $member === 0 && $rosterId > 0 ? "VgID {$rosterId}" : null,
                record: ['visitor_count' => $row->Visitors === null ? null : (int) round((float) $row->Visitors)],
            ));
        }
    }

    /**
     * `vgShiftTypes`. A seat row names its kind by the kind's text, not its id.
     *
     * @return array<string, int> lowercase name => Legacy ID
     */
    private function kinds(Run $run, ScheduleWriter $to): array
    {
        $kinds = [];

        foreach ($run->legacy->rows($run->legacy->table(self::KINDS)->orderBy('ID')) as $row) {
            $name = trim((string) $row->Shift);

            // Legacy holds rows with no name, switched off.
            if ($name === '') {
                continue;
            }

            $to->kind(self::KINDS, $row->ID, $name, (int) $row->Active === 1);
            $kinds[mb_strtolower($name)] ??= (int) $row->ID;
        }

        return $kinds;
    }

    /**
     * `vgSchedules`: one row per month.
     *
     * @return array<string, int> YYYYMM => Legacy ID
     */
    private function schedules(Run $run, ScheduleWriter $to): array
    {
        $months = [];

        foreach ($run->legacy->rows($run->legacy->table(self::SCHEDULES)->orderBy('ID')) as $row) {
            $yyyymm = trim((string) $row->YYYYMM);

            if (preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $yyyymm) !== 1) {
                $run->warn('schedules', self::SCHEDULES." row {$row->ID} names no month (\"{$yyyymm}\"): not imported.");

                continue;
            }

            // Legacy's screens read the first row of a month.
            if (isset($months[$yyyymm])) {
                $run->warn('schedules', self::SCHEDULES." row {$row->ID} is a second row for {$yyyymm}: not imported.");

                continue;
            }

            $month = CarbonImmutable::createFromFormat('!Ym', $yyyymm);

            $to->schedule(self::SCHEDULES, $row->ID,
                name: trim((string) $row->MONTH_YEAR) ?: $month->format('F Y'),
                startsOn: $month->toDateString(),
                endsOn: $month->endOfMonth()->toDateString(),
                state: trim((string) $row->status) === self::BEING_BUILT ? ScheduleState::Draft : ScheduleState::Published,
                description: trim((string) $row->notes) ?: null,
            );

            $months[$yyyymm] = (int) $row->ID;
        }

        return $months;
    }
}
