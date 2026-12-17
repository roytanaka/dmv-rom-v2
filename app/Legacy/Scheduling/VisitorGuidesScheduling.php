<?php

namespace App\Legacy\Scheduling;

use App\Enums\ShiftAudience;
use App\Legacy\Importers\GroupImporter;
use App\Legacy\Run;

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
 * | audience | Visitor Guides (`group`). A row Legacy staples to a Wayfinders seat (`specialSchedule.VGScheduleID`) is offered as that seat's role offers it, and to Visitor Guides: Everyone `open`, else `chosen` with the role's Groups and Visitor Guides ({@see EventScheduling::linkedSeats()}). Such a row is a Shift apart from the plain seats beside it |
 *
 * Not imported: `Confirmed` (v2 records no attendance, ADR-0023 §1), `Day`, `Colour`, `IsVet`
 * and `VetText` (the two-week pattern, ADR-0021 §5), `SPScheduleID` (the link from this side;
 * the import reads the Wayfinders side's), `vgSchedules.confirmed`, and the tables `vgweeklySchedule`,
 * `vgHistory`, `vgCategory`, `vgGalleryTheme` and `vgscheduledToursbu`.
 */
final class VisitorGuidesScheduling implements GroupScheduling
{
    private const KINDS = 'vgShiftTypes';

    private const SCHEDULES = 'vgSchedules';

    private const SEATS = 'vgscheduledTours';

    public function symbol(): string
    {
        return 'vg';
    }

    public function import(Run $run, ScheduleWriter $to): void
    {
        $kinds = $this->kinds($run, $to);
        $months = $to->months(self::SCHEDULES);

        $seats = $run->legacy->rows($run->legacy->table(self::SEATS)->orderBy('Date')->orderBy('Time')->orderBy('ID'));

        // The `vg` roster: its row id (`VgID`) to the Member.
        $roster = $run->legacy->table($this->symbol())->where('MemberID', '>', 0)->pluck('MemberID', 'ID')->all();

        $linked = EventScheduling::linkedSeats($run);
        $ownGroup = GroupImporter::committeeIds($run)[$this->symbol()] ?? null;
        $unknown = [];

        foreach ($seats as $row) {
            $rosterId = (int) $row->VgID;
            $member = (int) $row->MemberID ?: (int) ($roster[$rosterId] ?? 0);

            $type = trim((string) $row->Type);
            $kind = $kinds[mb_strtolower($type)] ?? null;

            [$audience, $groups, $apart] = [ShiftAudience::Group, [], null];

            // A seat Wayfinders offer too: offered as their role offers it, and kept apart from
            // the seats beside it, which only Visitor Guides may take.
            if (isset($linked[(int) $row->ID])) {
                [$eligible, $offered] = $linked[(int) $row->ID];

                if ($offered === []) {
                    $unknown[$eligible] = ($unknown[$eligible] ?? 0) + 1;
                } else {
                    $groups = $offered === null ? [] : array_values(array_unique([...$offered, ...array_filter([$ownGroup])]));
                    $audience = match (true) {
                        $offered === null => ShiftAudience::Open,
                        $groups === [$ownGroup] => ShiftAudience::Group,
                        default => ShiftAudience::Chosen,
                    };
                    $apart = $audience === ShiftAudience::Group ? null : "Eligible {$eligible}";
                }
            }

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
                audience: $audience,
                audienceGroups: $audience === ShiftAudience::Chosen ? $groups : [],
                apart: $apart,
            ));
        }

        if ($unknown !== []) {
            ksort($unknown);
            $count = array_sum($unknown);

            $run->warn('shifts', $count.' '.self::SEATS.' '.($count === 1 ? 'row is a Wayfinders seat' : 'rows are Wayfinders seats')
                .' too, offered to a committee or sub-committee v2 does not have (Eligible '.implode(', ', array_keys($unknown))
                .'): offered to Visitor Guides only.');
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
}
