<?php

namespace App\Legacy\Scheduling;

use App\Enums\ScheduleState;
use App\Legacy\Importers\TourImporter;
use App\Legacy\Run;
use Carbon\CarbonImmutable;

/**
 * Docents' daily tours (spec #1114, #1130), on the Visitor Guides pattern. The group tours in
 * the same tables are Bookings (#1135). The field map:
 *
 * | Legacy | v2 |
 * | --- | --- |
 * | `docentsignupTour` row | a shift kind: the tour slot a docent signs up to ("Museum Highlights", "Gallery/Theme >") |
 * | `Name`, `Active` | its name, spaces run together as Legacy's page shows them, and whether it is active |
 * | `docentSchedules` row | a Schedule, when its `status` is not `group` (the month's group tours, #1135) or `dummy` (one empty placeholder, July 2011). A second row for a month is left out: Legacy reads the first |
 * | `YYYYMM` | the first and last day of that month |
 * | `MONTH_YEAR` | the name ("December, 2026") |
 * | `notes` | the description |
 * | `status` | `edit` (only the Scheduler sees it) is a draft. `signup`, `freeze` and `final` are published |
 * | `docentscheduledTours` row | one tour, so one seat. The rows that agree on `YYYYMM`, `Date`, `Time` and `SignupTourID` are one Shift, and its capacity is how many they are |
 * | `YYYYMM` | the Schedule |
 * | `Date`, `Time` | the start, on the museum's wall clock. Legacy keeps the day at midnight in `Date` and the time on 30 December 1899 in `Time` |
 * | (none) | the end: an hour after the start. Legacy stores no end; it credits one hour for each tour |
 * | `SignupTourID` | the shift kind |
 * | `DocentID` | the Sign-up's Member, through the `docent` roster row it names |
 * | `Visitors` | the Sign-up's visitor count. Null stays null |
 * | `Interactions` | the Sign-up's extra interaction count. Null where `Visitors` is null: the column cannot be null in Legacy, so its 0 says nothing until the docent signed out |
 * | `TourID` | the Sign-up's Tour (#1135). 0, NULL or a Tour Legacy deleted: none |
 *
 * Not imported: `Count` (always 1: one tour), `Confirmed` (v2 records no attendance,
 * ADR-0023 §1), `Day`, `PostedTour` (empty), `IsVet`, `VetText` and `DocentNOTQualified` (the
 * vetting mark is not ported, ADR-0033), `docentsignupTour.VetTour`,
 * `docentSchedules.ExhibitionRevenue` and `confirmed`, and the table `docentweeklySchedule` (the
 * weekly pattern, ADR-0021 §5). `docentsignupTourToTour` (slot to Tours) and `docentToTour`
 * (qualifications) are #1135's.
 */
final class DocentsScheduling implements GroupScheduling
{
    private const KINDS = 'docentsignupTour';

    private const SCHEDULES = 'docentSchedules';

    private const SEATS = 'docentscheduledTours';

    /** The `docentSchedules.status` of a month only its Scheduler sees yet. */
    private const BEING_BUILT = 'edit';

    /** The `docentSchedules.status` values that are not a daily-tour month: group tours, and a placeholder. */
    private const NOT_DAILY = ['group', 'dummy'];

    /** A tour's length. Legacy records none and credits an hour for each tour. */
    private const TOUR_MINUTES = 60;

    public function symbol(): string
    {
        return 'docent';
    }

    public function import(Run $run, ScheduleWriter $to): void
    {
        $this->kinds($run, $to);
        $months = $this->schedules($run, $to);

        $tours = $run->legacy->rows($run->legacy->table(self::SEATS)->orderBy('Date')->orderBy('Time')->orderBy('ID'));

        // The `docent` roster: its row id (`DocentID`) to the Member.
        $roster = $run->legacy->table($this->symbol())->where('MemberID', '>', 0)->pluck('MemberID', 'ID')->all();

        foreach ($tours as $row) {
            $rosterId = (int) $row->DocentID;
            $member = (int) ($roster[$rosterId] ?? 0);
            $signedOut = $row->Visitors !== null;

            $to->seat(self::SEATS, new Seat(
                id: $row->ID,
                schedule: $months[trim((string) $row->YYYYMM)] ?? null,
                date: $row->Date === null ? null : substr(trim($row->Date), 0, 10),
                time: self::time($row->Time),
                minutes: self::TOUR_MINUTES,
                kind: (int) $row->SignupTourID,
                member: $member ?: null,
                lostHolder: $member === 0 && $rosterId > 0 ? "DocentID {$rosterId}" : null,
                record: [
                    'tour_id' => TourImporter::tourId($run, $this->symbol(), (int) $row->TourID),
                    'visitor_count' => $signedOut ? (int) round((float) $row->Visitors) : null,
                    'extra_interaction_count' => $signedOut ? (int) $row->Interactions : null,
                ],
            ));
        }
    }

    /** The time of day in Legacy's `Time` (`1899-12-30 14:00:00`), or null. */
    private static function time(?string $time): ?string
    {
        return preg_match('/(\d{1,2}:\d{2}(:\d{2})?)$/', trim((string) $time), $parts) === 1 ? $parts[1] : null;
    }

    /** `docentsignupTour`: a tour row names its slot by the slot's id. */
    private function kinds(Run $run, ScheduleWriter $to): void
    {
        foreach ($run->legacy->rows($run->legacy->table(self::KINDS)->orderBy('ID')) as $row) {
            $name = trim((string) preg_replace('/\s+/', ' ', (string) $row->Name));

            if ($name === '') {
                continue;
            }

            $to->kind(self::KINDS, $row->ID, $name, (int) $row->Active === 1);
        }
    }

    /**
     * `docentSchedules`: the daily-tour row of each month.
     *
     * @return array<string, int> YYYYMM => Legacy ID
     */
    private function schedules(Run $run, ScheduleWriter $to): array
    {
        $months = [];
        $daily = $run->legacy->table(self::SCHEDULES)
            ->where(fn ($query) => $query->whereNull('status')->orWhereNotIn('status', self::NOT_DAILY))
            ->orderBy('ID');

        foreach ($run->legacy->rows($daily) as $row) {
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
