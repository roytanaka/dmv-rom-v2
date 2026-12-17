<?php

namespace App\Legacy\Scheduling;

use App\Enums\ScheduleState;
use App\Legacy\Importers\TourImporter;
use App\Legacy\Run;
use Carbon\CarbonImmutable;

/**
 * GDR's daily tours (spec #1114, #1132), on the Visitor Guides pattern. The field map:
 *
 * | Legacy | v2 |
 * | --- | --- |
 * | `gdrsignupTour` row | a shift kind: the slot a guide signs up for ("Le choix du guide", an exhibition tour) |
 * | `Name`, `Active` | its name, and whether it is active. The name loses Legacy's padding and its trailing `>` ("pick a tour") |
 * | `gdrSchedules` row, `status` not `group` | a Schedule. A second such row for a month is left out: Legacy reads the first |
 * | `gdrSchedules` row, `status` `group` | not here: the month's group tours, which the Bookings import (#1135) reads |
 * | `YYYYMM` | the first and last day of that month |
 * | `MONTH_YEAR` | the name ("Fevrier, 2027"); empty: "February 2027" |
 * | `notes` | the description |
 * | `status` | `edit` (only the Scheduler sees it) is a draft. `signup`, `freeze` and `final` are published |
 * | `gdrscheduledTours` row | one seat. The rows that agree on `YYYYMM`, `Date`, `Time` and `SignupTourID` are one Shift, and its capacity is how many they are |
 * | `YYYYMM` | the Schedule |
 * | `Date`, `Time` | the start, on the museum's wall clock. Both are DATETIME columns: the day of `Date`, the time of `Time` |
 * | (none) | the length: one hour. Legacy stores a start only and credits one hour per tour (`_confirm_statistics_scheduled`), so v2's hours from the Shift's length match |
 * | `SignupTourID` | the shift kind |
 * | `GDRID` | the `gdr` roster row, whose `MemberID` is the Sign-up's Member |
 * | `Visitors` | visitor_count. Null stays null |
 * | `Visitorsfr`, `Visitorspq`, `Visitorsto`, `Visitorsroc`, `Visitorsoth` | visitors_france_europe, visitors_quebec, visitors_toronto, visitors_rest_of_canada, visitors_other_countries. Null stays null |
 * | `TourID` | the Sign-up's Tour (#1135). 0, NULL or a Tour Legacy deleted: none |
 * | `Interactions` | extra_interaction_count. 0 is null: the column is NOT NULL, so Legacy cannot tell an empty box from a zero |
 *
 * Not imported: `Count` (1 on every row), `Confirmed` (v2 records no attendance, ADR-0023 §1), `Day`,
 * `PostedTour`, `IsVet`, `DocentNOTQualified`, `VetText`, `gdrSchedules.confirmed`, and the
 * tables `gdrweeklySchedule` and `gdrHistory`.
 */
final class GdrScheduling implements GroupScheduling
{
    private const KINDS = 'gdrsignupTour';

    private const SCHEDULES = 'gdrSchedules';

    private const SEATS = 'gdrscheduledTours';

    /** The `gdrSchedules.status` of a month only its Scheduler sees yet. */
    private const BEING_BUILT = 'edit';

    /** The `gdrSchedules.status` of a month's group-tour row. */
    private const GROUP_TOURS = 'group';

    /** A tour's length. Legacy credits one hour per tour. */
    private const TOUR_MINUTES = 60;

    /** The five `gdrscheduledTours` columns of where the visitors came from (ADR-0023 §3). */
    private const PROVENANCE = [
        'Visitorsfr' => 'visitors_france_europe',
        'Visitorspq' => 'visitors_quebec',
        'Visitorsto' => 'visitors_toronto',
        'Visitorsroc' => 'visitors_rest_of_canada',
        'Visitorsoth' => 'visitors_other_countries',
    ];

    public function symbol(): string
    {
        return 'gdr';
    }

    public function import(Run $run, ScheduleWriter $to): void
    {
        $this->kinds($run, $to);
        $months = $this->schedules($run, $to);

        $seats = $run->legacy->rows($run->legacy->table(self::SEATS)->orderBy('Date')->orderBy('Time')->orderBy('ID'));

        // The `gdr` roster: its row id (`GDRID`) to the Member.
        $roster = $run->legacy->table($this->symbol())->where('MemberID', '>', 0)->pluck('MemberID', 'ID')->all();

        foreach ($seats as $row) {
            $rosterId = (int) $row->GDRID;
            $member = (int) ($roster[$rosterId] ?? 0);

            $record = [
                'tour_id' => TourImporter::tourId($run, $this->symbol(), (int) $row->TourID),
                'visitor_count' => self::count($row->Visitors),
                'extra_interaction_count' => (int) $row->Interactions ?: null,
            ];

            foreach (self::PROVENANCE as $column => $field) {
                $record[$field] = self::count($row->{$column});
            }

            $to->seat(self::SEATS, new Seat(
                id: $row->ID,
                schedule: $months[trim((string) $row->YYYYMM)] ?? null,
                date: self::day($row->Date),
                time: self::time($row->Time),
                minutes: self::TOUR_MINUTES,
                kind: (int) $row->SignupTourID ?: null,
                member: $member ?: null,
                lostHolder: $member === 0 && $rosterId > 0 ? "GDRID {$rosterId}" : null,
                record: $record,
            ));
        }
    }

    /** `gdrsignupTour`: the slots. A seat row names its slot by id. */
    private function kinds(Run $run, ScheduleWriter $to): void
    {
        foreach ($run->legacy->rows($run->legacy->table(self::KINDS)->orderBy('ID')) as $row) {
            // "Le choix du guide               >": the arrow says the guide picks the tour.
            $name = trim(rtrim(trim((string) $row->Name), '>'));

            if ($name === '') {
                continue;
            }

            $to->kind(self::KINDS, $row->ID, $name, (int) $row->Active === 1);
        }
    }

    /**
     * `gdrSchedules`: one daily row per month, and one `group` row the Bookings import reads.
     *
     * @return array<string, int> YYYYMM => Legacy ID
     */
    private function schedules(Run $run, ScheduleWriter $to): array
    {
        $months = [];

        foreach ($run->legacy->rows($run->legacy->table(self::SCHEDULES)->orderBy('ID')) as $row) {
            $status = trim((string) $row->status);

            if ($status === self::GROUP_TOURS) {
                continue;
            }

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
                state: $status === self::BEING_BUILT ? ScheduleState::Draft : ScheduleState::Published,
                description: trim((string) $row->notes) ?: null,
            );

            $months[$yyyymm] = (int) $row->ID;
        }

        return $months;
    }

    /** The day of a DATETIME value. */
    private static function day(?string $dateTime): ?string
    {
        return $dateTime === null ? null : strtok(trim($dateTime), ' ');
    }

    /** The time of a DATETIME value: Legacy writes it on Access's day zero, 1899-12-30. */
    private static function time(?string $dateTime): ?string
    {
        if ($dateTime === null) {
            return null;
        }

        $parts = explode(' ', trim($dateTime));

        return end($parts);
    }

    /** A DOUBLE count as a whole number. Null (nobody typed one) stays null. */
    private static function count(mixed $value): ?int
    {
        return $value === null ? null : (int) round((float) $value);
    }
}
