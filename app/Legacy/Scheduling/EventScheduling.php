<?php

namespace App\Legacy\Scheduling;

use App\Enums\ScheduleState;
use App\Enums\ShiftAudience;
use App\Legacy\DateText;
use App\Legacy\Importers\GroupImporter;
use App\Legacy\Run;
use App\Models\Group;

/**
 * The scheduling of Legacy's events (spec #1114, #1133): Visitor Wayfinders' tool, which the
 * Wayfinders Scheduler also ran for some Friends committees. Each event names its committee, and
 * that committee's Group owns it, as on Legacy's committee pages. One instance per committee:
 * {@see WayfindersScheduling} for Wayfinders, and this class for each of {@see FRIENDS}. The
 * field map:
 *
 * | Legacy | v2 |
 * | --- | --- |
 * | `specialEvents` row | a Schedule of the Group its `committee` names |
 * | `Name`, `startdate`, `enddate`, `comments` | its name, first and last day, and description. An event with no start, no end, or an end before the start is left out |
 * | `Active`, `visible`, `Confirmed` | published when Active and posted for sign-up (`visible`) or closed (`Confirmed`); a draft otherwise. Legacy shows an event that is not Active on no screen |
 * | `specialActivities` row | a shift kind. Wayfinders get the whole list; a Friends committee the activities its seats use. A row with no name is left out |
 * | `specialRoles` row | an activity on one event. Its seats are Shifts of their own, even beside another role of the same activity |
 * | `Eligible` | the Shifts' audience: 1 Everyone `open`; the owning committee `group`; 99 MIS `chosen` with the six MIS committees; another committee, or a Wayfinders sub-committee (100 + its id), `chosen` with that Group; 0 No one `group` (the Scheduler places people) |
 * | `specialSchedule` row | one seat. The rows that agree on event, role, `shiftDate`, `shiftStartTime`, `shiftEndTime` and `ActivityID` are one Shift, and its capacity is how many they are |
 * | `shiftDate`, `shiftStartTime` | the start, on the museum's wall clock |
 * | `shiftEndTime` | the end. One before the start is read as Legacy prints it, on a twelve-hour clock: 21:30 to 10:30 ends at 22:30 |
 * | `ActivityID` | the shift kind. 0 (events before 2016, which name their roles only) is no kind |
 * | `MemberID` | the Sign-up's Member |
 * | `Visitors` | the Sign-up's visitor count. 0 is null: Legacy's column cannot tell "none" from "not written" |
 * | `VGScheduleID` | a seat Legacy staples to a `vgscheduledTours` row: see {@see LINKED_SEATS_GO_TO_VISITOR_GUIDES} |
 *
 * Not imported: `Confirmed`, `Count` (hours credit, ADR-0022), `YYYYMM`, `VgID`, `VGActivity`,
 * `ScheduleUsing`, `DisplayStyle`, `CreatorID`, `specialRoles.Required` (the capacity is the
 * seat rows) and `Description`, and the patterns `specialDayPattern` and `specialDateTimes`
 * (ADR-0021: no persisted recurrence).
 */
class EventScheduling implements GroupScheduling
{
    /**
     * The Friends committees whose events the Wayfinders Scheduler built in Legacy's event tool
     * (#1133): Earth and Space, Palaeontology, and Textiles and Costume. Each imports its own;
     * Wayfinders take every other committee's events.
     */
    public const FRIENDS = ['fes', 'fop', 'ftc'];

    /**
     * Legacy staples one seat into both Visitor Guides' `vgscheduledTours` and Wayfinders'
     * `specialSchedule` (`VGScheduleID`), and keeps the pair in step. Visitor Guides imports its
     * half (#1129), so with this on a `specialSchedule` row whose `VGScheduleID` names a
     * `vgscheduledTours` row that is still there is left out, and the seat is imported once:
     * as the Visitor Guides Shift. Legacy's Wayfinders schedule shows the Visitor Guides
     * holder on such a seat, too. That Shift is offered to whom the Wayfinders role offers the
     * seat, and to Visitor Guides ({@see linkedSeats()}), so Wayfinders can still take it. Off
     * imports both halves: the seat is then in v2 twice, and its holder has two Sign-ups at the
     * same time.
     */
    public const LINKED_SEATS_GO_TO_VISITOR_GUIDES = true;

    /** The committees Legacy's "MIS only" means (`special.php`, `$isMIS`). */
    public const MIS = ['gi', 'docent', 'gdr', 'vg', 'outreach', 'special'];

    /** Visitor Wayfinders' symbol: they take the events no other class imports. */
    protected const WAYFINDERS = 'special';

    protected const ACTIVITIES = 'specialActivities';

    private const EVENTS = 'specialEvents';

    private const ROLES = 'specialRoles';

    private const SEATS = 'specialSchedule';

    private const VISITOR_GUIDES_SEATS = 'vgscheduledTours';

    private const ELIGIBLE_NO_ONE = 0;

    private const ELIGIBLE_EVERYONE = 1;

    private const ELIGIBLE_MIS = 99;

    /** `Eligible` above this is a sub-committee: the id is `Eligible` less this. */
    private const ELIGIBLE_SUB_COMMITTEE = 100;

    /** @param  string  $symbol  the committee's symbol in Legacy, lowercase */
    public function __construct(private readonly string $symbol) {}

    public function symbol(): string
    {
        return $this->symbol;
    }

    /** Whether this class imports an event of that committee (lowercase). */
    protected function takes(string $committee): bool
    {
        return $committee === $this->symbol();
    }

    /** Whether this class also reads the seat rows whose event Legacy deleted, to report them. */
    protected function takesSeatsWithNoEvent(): bool
    {
        return false;
    }

    /** Whether the Group's shift kinds are all of Legacy's activities, or only those its seats use. */
    protected function ownsActivities(): bool
    {
        return false;
    }

    /** The `legacy_keys` source of the Group's shift kinds: Legacy has one list for every Group. */
    protected function kindSource(): string
    {
        return self::ACTIVITIES.':'.$this->symbol();
    }

    public function import(Run $run, ScheduleWriter $to): void
    {
        $events = [];
        $everyEvent = [];

        foreach ($run->legacy->rows($run->legacy->table(self::EVENTS)->orderBy('ID')) as $row) {
            $everyEvent[] = (int) $row->ID;

            if ($this->takes(mb_strtolower(trim((string) $row->committee)))) {
                $events[(int) $row->ID] = $row;
            }
        }

        $seats = $run->legacy->rows($run->legacy->table(self::SEATS)
            ->where(function ($query) use ($events, $everyEvent) {
                $query->whereIn('EventID', array_keys($events));

                if ($this->takesSeatsWithNoEvent()) {
                    $query->orWhereNotIn('EventID', $everyEvent);
                }
            })
            ->orderBy('shiftDate')->orderBy('shiftStartTime')->orderBy('ID'))->all();

        $this->kinds($run, $to, array_map(fn (object $seat) => (int) $seat->ActivityID, $seats));
        $this->schedules($run, $to, $events);
        $this->seats($run, $to, $seats);
    }

    /**
     * `specialActivities`.
     *
     * @param  list<int>  $used  the ActivityID of every seat row
     */
    private function kinds(Run $run, ScheduleWriter $to, array $used): void
    {
        $used = array_flip($used);

        foreach ($run->legacy->rows($run->legacy->table(self::ACTIVITIES)->orderBy('ID')) as $row) {
            $name = trim((string) $row->Name);

            // Legacy holds rows with no name, switched off and used by no seat.
            if ($name === '' || (! $this->ownsActivities() && ! isset($used[(int) $row->ID]))) {
                continue;
            }

            $to->kind($this->kindSource(), $row->ID, $name, (int) $row->Active === 1);
        }
    }

    /**
     * `specialEvents`: one Schedule each.
     *
     * @param  array<int, object>  $events
     */
    private function schedules(Run $run, ScheduleWriter $to, array $events): void
    {
        $undated = [];

        foreach ($events as $id => $row) {
            $startsOn = DateText::date($row->startdate);
            $endsOn = DateText::date($row->enddate);

            if ($startsOn === null || $endsOn === null || $endsOn < $startsOn) {
                $undated[] = $id;

                continue;
            }

            $posted = (int) $row->visible === 1 || (int) $row->Confirmed === 1;

            $to->schedule(self::EVENTS, $id,
                name: trim((string) $row->Name) ?: "Event {$id}",
                startsOn: $startsOn,
                endsOn: $endsOn,
                state: (int) $row->Active === 1 && $posted ? ScheduleState::Published : ScheduleState::Draft,
                description: trim((string) $row->comments) ?: null,
            );
        }

        if ($undated !== []) {
            $run->warn('schedules', count($undated).' '.self::EVENTS.' '.(count($undated) === 1 ? 'row has' : 'rows have')
                .' no start or no end, or end before they start (ID '.implode(', ', $undated).'): not imported.');
        }
    }

    /**
     * `specialSchedule`: one seat each.
     *
     * @param  array<int, object>  $seats
     */
    private function seats(Run $run, ScheduleWriter $to, array $seats): void
    {
        $roles = [];

        foreach ($run->legacy->rows($run->legacy->table(self::ROLES)->select(['ID', 'Eligible'])) as $row) {
            $roles[(int) $row->ID] = (int) $row->Eligible;
        }

        $visitorGuidesSeats = self::LINKED_SEATS_GO_TO_VISITOR_GUIDES
            ? array_flip($run->legacy->table(self::VISITOR_GUIDES_SEATS)->pluck('ID')->map(fn ($id) => (int) $id)->all())
            : [];

        $audiences = [];
        $unknown = [];
        $linked = 0;

        foreach ($seats as $row) {
            if (isset($visitorGuidesSeats[(int) $row->VGScheduleID])) {
                $linked++;

                continue;
            }

            $activity = (int) $row->ActivityID;
            $eligible = $roles[(int) $row->RoleID] ?? self::ELIGIBLE_NO_ONE;
            [$audience, $groups] = $audiences[$eligible] ??= $this->audience($run, $eligible);

            if ($audience === null) {
                $unknown[$eligible] = ($unknown[$eligible] ?? 0) + 1;
                $audience = ShiftAudience::Group;
            }

            $to->seat(self::SEATS, new Seat(
                id: $row->ID,
                schedule: $row->EventID,
                date: $row->shiftDate,
                time: $row->shiftStartTime,
                minutes: self::minutes($row->shiftStartTime, $row->shiftEndTime),
                kind: $activity > 0 ? $activity : null,
                member: (int) $row->MemberID ?: null,
                record: ['visitor_count' => (int) $row->Visitors > 0 ? (int) $row->Visitors : null],
                audience: $audience,
                audienceGroups: $groups,
                apart: (string) (int) $row->RoleID,
            ));
        }

        if ($unknown !== []) {
            ksort($unknown);
            $count = array_sum($unknown);

            $run->warn('shifts', $count.' '.self::SEATS.' '.($count === 1 ? 'row is' : 'rows are')
                .' offered to a committee or sub-committee v2 does not have (Eligible '.implode(', ', array_keys($unknown))
                ."): offered to the Group's own Members.");
        }

        if ($linked > 0) {
            $run->warn('shifts', $linked.' '.self::SEATS.' '.($linked === 1 ? 'row is a Visitor Guides seat' : 'rows are Visitor Guides seats')
                .' too (VGScheduleID): imported once, as the Visitor Guides Shift.');
        }
    }

    /**
     * The `vgscheduledTours` rows Legacy staples to a seat of an event ({@see LINKED_SEATS_GO_TO_VISITOR_GUIDES}),
     * and whom that seat's role offers it to, as the Group that owns the event reads `Eligible`:
     * null for everyone, or the v2 Groups (none when `Eligible` names a Group v2 does not have).
     *
     * @return array<int, array{int, ?list<int>}> vgscheduledTours ID => [Eligible, Group ids]
     */
    public static function linkedSeats(Run $run): array
    {
        if (! self::LINKED_SEATS_GO_TO_VISITOR_GUIDES) {
            return [];
        }

        $owners = [];

        foreach ($run->legacy->rows($run->legacy->table(self::EVENTS)->select(['ID', 'committee'])) as $row) {
            $committee = mb_strtolower(trim((string) $row->committee));
            $owners[(int) $row->ID] = in_array($committee, self::FRIENDS, true) ? $committee : self::WAYFINDERS;
        }

        $roles = $run->legacy->table(self::ROLES)->pluck('Eligible', 'ID')->map(fn ($eligible) => (int) $eligible)->all();
        $committees = GroupImporter::committeeIds($run);

        $seats = $run->legacy->table(self::SEATS)
            ->join(self::VISITOR_GUIDES_SEATS, self::VISITOR_GUIDES_SEATS.'.ID', '=', self::SEATS.'.VGScheduleID')
            ->orderBy(self::SEATS.'.ID')
            ->get([self::SEATS.'.VGScheduleID', self::SEATS.'.EventID', self::SEATS.'.RoleID']);

        $linked = [];
        $offers = [];

        foreach ($seats as $seat) {
            $owner = $owners[(int) $seat->EventID] ?? self::WAYFINDERS;
            $eligible = $roles[(int) $seat->RoleID] ?? self::ELIGIBLE_NO_ONE;

            $offer = "{$owner}|{$eligible}";

            if (! array_key_exists($offer, $offers)) {
                [$audience, $groups] = (new self($owner))->audience($run, $eligible);

                $offers[$offer] = match ($audience) {
                    ShiftAudience::Open => null,
                    ShiftAudience::Group => array_values(array_filter([$committees[$owner] ?? null])),
                    ShiftAudience::Chosen => $groups,
                    null => [],
                };
            }

            $linked[(int) $seat->VGScheduleID] ??= [$eligible, $offers[$offer]];
        }

        return $linked;
    }

    /**
     * Who a role's seats are offered to (ADR-0021 §4 amendment), as Legacy's `Eligible` says,
     * and for `chosen` the v2 Groups. A null audience: `Eligible` names a Group v2 does not have.
     *
     * @return array{?ShiftAudience, list<int>}
     */
    private function audience(Run $run, int $eligible): array
    {
        if ($eligible === self::ELIGIBLE_EVERYONE) {
            return [ShiftAudience::Open, []];
        }

        // Nobody may sign up and the Scheduler places people: v2 has no such audience.
        if ($eligible === self::ELIGIBLE_NO_ONE) {
            return [ShiftAudience::Group, []];
        }

        $committees = GroupImporter::committeeIds($run);

        $groups = match (true) {
            $eligible === self::ELIGIBLE_MIS => array_values(array_filter(array_map(fn (string $symbol) => $committees[$symbol] ?? null, self::MIS))),
            $eligible > self::ELIGIBLE_SUB_COMMITTEE => [$run->idOf(Group::class, GroupImporter::SUB_COMMITTEE, $eligible - self::ELIGIBLE_SUB_COMMITTEE)],
            default => [$run->idOf(Group::class, GroupImporter::COMMITTEE, $eligible)],
        };

        return match (true) {
            $groups === [] || in_array(null, $groups, true) => [null, []],
            $groups === [$committees[$this->symbol()] ?? null] => [ShiftAudience::Group, []],
            default => [ShiftAudience::Chosen, $groups],
        };
    }

    /**
     * The length from the start to the end. Legacy prints both on a twelve-hour clock, so an end
     * before the start is the same digits after it: 21:30 to 10:30 is an hour.
     */
    private static function minutes(?string $start, ?string $end): int
    {
        $minute = fn (?string $time) => preg_match('/^(\d{1,2}):(\d{2})/', trim((string) $time), $parts) === 1 ? (int) $parts[1] * 60 + (int) $parts[2] : null;

        [$from, $to] = [$minute($start), $minute($end)];

        if ($from === null || $to === null) {
            return 0;
        }

        $minutes = $to - $from;

        while ($minutes < 0) {
            $minutes += 12 * 60;
        }

        return $minutes;
    }
}
