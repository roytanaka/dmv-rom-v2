<?php

namespace App\Legacy\Scheduling;

use App\Legacy\Importers\ObjectImporter;
use App\Legacy\Run;
use App\Models\HandlingObject;
use Illuminate\Database\Query\Builder;

/**
 * Gallery Interpreters' scheduling (spec #1114, #1131), on the Visitor Guides pattern. In GI a
 * row is a Shift and a Sign-up in one: the GI wrote it about themselves, choosing the station,
 * the start, the length and the Objects (ADR-0026 §1, §10). The field map:
 *
 * | Legacy | v2 |
 * | --- | --- |
 * | `gitour` row | a shift kind (the station). `Name` is its name, `Active` whether it is active. In the order of Legacy's picker: category, then name. A new station of category 5 (off-site events) or named "Off site" is off site (ADR-0026 §4, §10); from then on that is v2's |
 * | `giSchedules` row | a Schedule. A second row for a month is left out: Legacy reads the first |
 * | `YYYYMM` | the first and last day of that month |
 * | `MONTH_YEAR` | the name ("December, 2026") |
 * | `notes` | the description |
 * | `status` | `edit` (only the Scheduler sees it) is a draft. `signup`, `confirm` and the rest are published |
 * | `gischeduledTours` row with a GI or a station | one Shift with a capacity of 1, never folded with another row |
 * | `gischeduledTours` row with neither | nothing: the template's empty row for a start time (ADR-0026 §9) |
 * | `YYYYMM` | the Schedule |
 * | `Date`, `Time` | the start, on the museum's wall clock |
 * | `Count` | the number of 45-minute units, which gives the end. It is never copied anywhere |
 * | `TourID` | the shift kind |
 * | `MemberID` | the Sign-up's Member. 0 is a free Shift |
 * | `Visitors` | the Sign-up's visitor count. Null stays null; a negative number is none, with a warning |
 * | `ObjectID` | the Sign-up's Objects (`object_sign_up`): a list of `giArtefact` IDs, with or without commas around it. A retired catalogue row (`hasObject` 0) is an Archived Object ({@see ObjectImporter}); a row Legacy deleted is one too while a row that chose it alone still names it, and is left out otherwise. The column holds 100 characters, so a list that fills it lost its end: its last, cut-off ID is left out |
 *
 * Not imported: `Confirmed` (v2 records no attendance, ADR-0023 §1), `Day`, `EventID` (an event
 * is its Shifts, ADR-0026 §8), `ObjectText` (Legacy's copy of the Object names; it names only
 * an Object Legacy deleted),
 * `giSchedules.confirmed`, the station categories `giCategory`, and the tables `giEvent`,
 * `giweeklySchedule` and `giHistory`.
 */
final class GalleryInterpretersScheduling implements GroupScheduling
{
    private const KINDS = 'gitour';

    private const SCHEDULES = 'giSchedules';

    private const SEATS = 'gischeduledTours';

    /** How long one of a GI's units is (ADR-0026 §2). */
    private const UNIT_MINUTES = 45;

    /** The pivot between Sign-ups and Objects. It has no model, so no Legacy key. */
    private const LINKS = 'object_sign_up';

    /** How long `gischeduledTours.ObjectID` is: a list this long was cut. */
    private const OBJECT_ID_LENGTH = 100;

    /** The `gitour.CategoryID` of the off-site events (ADR-0026 §4). */
    private const EVENTS = 5;

    /** The one other station whose Objects leave the museum. */
    private const OFF_SITE = 'off site';

    public function symbol(): string
    {
        return 'gi';
    }

    public function import(Run $run, ScheduleWriter $to): void
    {
        $this->kinds($run, $to);
        $months = $to->months(self::SCHEDULES);

        $rows = self::seats($run)->orderBy('Date')->orderBy('Time')->orderBy('ID');

        /** @var array<int, list<int>> seat row ID => the giArtefact IDs its GI chose */
        $chosen = [];
        $cut = [];
        $negative = [];

        foreach ($run->legacy->rows($rows) as $row) {
            [$chosen[(int) $row->ID], $wasCut] = self::objectIds((string) $row->ObjectID);

            if ($wasCut) {
                $cut[] = (int) $row->ID;
            }

            $visitors = $row->Visitors === null ? null : (int) round((float) $row->Visitors);

            // v2 counts no fewer than nobody.
            if ($visitors !== null && $visitors < 0) {
                $negative[] = (int) $row->ID;
                $visitors = null;
            }

            $to->seat(self::SEATS, new Seat(
                id: $row->ID,
                schedule: $months[trim((string) $row->YYYYMM)] ?? null,
                date: $row->Date,
                time: $row->Time,
                minutes: (int) $row->Count * self::UNIT_MINUTES,
                kind: (int) $row->TourID ?: null,
                member: (int) $row->MemberID ?: null,
                record: ['visitor_count' => $visitors],
                apart: (string) $row->ID,
            ));
        }

        if ($negative !== []) {
            $run->warn('sign_ups', count($negative).' '.self::SEATS.(count($negative) === 1 ? ' row has' : ' rows have')
                .' a negative visitor count ('.ScheduleWriter::ids($negative).'): imported with none.');
        }

        $to->afterWrite(fn () => $this->linkObjects($run, $to, $chosen, $cut));
    }

    /**
     * The `gischeduledTours` rows this import reads: those a GI holds or that are on a station.
     * The rest are the template's empty rows. {@see ObjectImporter} reads them too, for the
     * catalogue rows they name.
     */
    public static function seats(Run $run): Builder
    {
        return $run->legacy->table(self::SEATS)
            ->where(fn ($row) => $row->where('MemberID', '<>', 0)->orWhere('TourID', '<>', 0));
    }

    /**
     * The giArtefact IDs in a row's `ObjectID`, and whether its end was cut off.
     *
     * @return array{list<int>, bool}
     */
    public static function objectIds(string $text): array
    {
        $text = trim($text);
        $parts = explode(',', $text);
        $cut = strlen($text) >= self::OBJECT_ID_LENGTH && ! str_ends_with($text, ',');

        if ($cut) {
            array_pop($parts);
        }

        $ids = array_filter(array_map(fn (string $part) => ctype_digit(trim($part)) ? (int) trim($part) : 0, $parts));

        return [array_values(array_unique($ids)), $cut];
    }

    /**
     * Put on each Sign-up the Objects its row names, once {@see ScheduleWriter::write()} has given
     * the Sign-ups their ids.
     *
     * @param  array<int, list<int>>  $chosen  seat row ID => giArtefact IDs
     * @param  list<int>  $cut  the seat rows whose list was cut
     */
    private function linkObjects(Run $run, ScheduleWriter $to, array $chosen, array $cut): void
    {
        $links = [];
        $rows = [];
        $notObjects = [];

        foreach ($chosen as $seatId => $artefactIds) {
            $signUpId = $to->signUpOf(self::SEATS, $seatId);

            if ($signUpId === null) {
                continue;
            }

            foreach ($artefactIds as $artefactId) {
                $objectId = $run->idOf(HandlingObject::class, ObjectImporter::SOURCE, $artefactId);

                if ($objectId === null) {
                    $rows[$seatId] = $seatId;
                    $notObjects[$artefactId] = $artefactId;

                    continue;
                }

                $links["{$objectId}|{$signUpId}"] = [$objectId, $signUpId];
            }
        }

        if ($rows !== []) {
            sort($notObjects);
            $run->warn(self::LINKS, count($rows).' '.self::SEATS.(count($rows) === 1 ? ' row names' : ' rows name')
                .' catalogue rows Legacy deleted and no longer names ('.ScheduleWriter::ids(array_values($rows)).'; giArtefact '.ScheduleWriter::ids($notObjects).'): imported without them.');
        }

        if ($cut !== []) {
            $run->warn(self::LINKS, count($cut).' '.self::SEATS.(count($cut) === 1 ? ' row has an Object list' : ' rows have an Object list')
                .' Legacy cut at '.self::OBJECT_ID_LENGTH.' characters ('.ScheduleWriter::ids($cut).'): imported without the last, cut-off Object.');
        }

        // A link has no Legacy row of its own, so the table is compared whole. Only GI has Objects.
        $run->syncPivot(self::LINKS, ['object_id', 'sign_up_id'], $links, timestamps: true);
    }

    /** `gitour`: the stations. A row names its station by the station's id. */
    private function kinds(Run $run, ScheduleWriter $to): void
    {
        $tours = $run->legacy->table(self::KINDS)->orderBy('CategoryID')->orderBy('Name')->orderBy('ID');

        foreach ($run->legacy->rows($tours) as $row) {
            $name = trim((string) $row->Name);
            $offSite = (int) $row->CategoryID === self::EVENTS || mb_strtolower($name) === self::OFF_SITE;

            $to->kind(self::KINDS, $row->ID, $name, (int) $row->Active === 1, onInsert: ['off_site' => $offSite]);
        }
    }
}
