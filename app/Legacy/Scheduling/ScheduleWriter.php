<?php

namespace App\Legacy\Scheduling;

use App\Enums\ScheduleState;
use App\Enums\ShiftAudience;
use App\Legacy\DateText;
use App\Legacy\Importers\MemberImporter;
use App\Legacy\Run;
use App\Legacy\TableSync;
use App\Models\Group;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftKind;
use App\Models\SignUp;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;

/**
 * Writes one Group's scheduling to v2 (spec #1114, #1129): the part of the scheduling import
 * that is the same for every Group. A {@see GroupScheduling} reads its own Legacy tables and
 * gives this writer its shift kinds, its Schedules and one {@see Seat} per Legacy seat row;
 * {@see write()} then folds the seats into Shifts and Sign-ups.
 *
 * - **A Shift is the seats that agree** on Schedule, day, start, end and kind. Its capacity is
 *   how many seat rows that is, held or free (ADR-0021 §2).
 * - **A Sign-up is one Member on one Shift.** A Member who holds two seats of a Shift gets one
 *   Sign-up, and what the two rows recorded is added up.
 * - **Keys.** A kind and a Schedule are found again by their Legacy id. A Shift has no Legacy
 *   row of its own, so its key is the columns that define it
 *   (`<Schedule key>|<day>|<start>|<end>|<kind key>`, and `|<apart>` for a seat that has one),
 *   under the seat table's name. A Sign-up's key is its Shift's key and the Legacy MemberID.
 * - **Audience.** A Shift's audience is its first seat's; a `chosen` Shift's Groups go in
 *   `group_shift`, and the Group gets `chosen_audiences` on.
 */
final class ScheduleWriter
{
    public const KIND_OWNED = ['group_id', 'name', 'active'];

    public const SCHEDULE_OWNED = ['group_id', 'name', 'starts_on', 'ends_on', 'state', 'description', 'group_tour_month'];

    public const SHIFT_OWNED = ['schedule_id', 'starts_at', 'ends_at', 'capacity', 'shift_kind_id', 'audience'];

    public const SIGN_UP_OWNED = [
        'shift_id', 'member_id', 'tour_id', 'visitor_count', 'extra_interaction_count',
        'visitors_france_europe', 'visitors_quebec', 'visitors_toronto', 'visitors_rest_of_canada', 'visitors_other_countries',
    ];

    /** The part of a Sign-up a seat's holder records, empty. A seat fills in what its Group collects. */
    private const NO_RECORD = [
        'tour_id' => null, 'visitor_count' => null, 'extra_interaction_count' => null,
        'visitors_france_europe' => null, 'visitors_quebec' => null, 'visitors_toronto' => null,
        'visitors_rest_of_canada' => null, 'visitors_other_countries' => null,
    ];

    /** The pivot of a `chosen` Shift's Groups. */
    /** The `status` of a month only its Scheduler sees yet. */
    private const BEING_BUILT = 'edit';

    private const AUDIENCE_GROUPS = 'group_shift';

    private const NO_SCHEDULE = 'no schedule';

    private const NO_START = 'no start';

    private const OUTSIDE = 'outside';

    private const NO_LENGTH = 'no length';

    /**
     * The seat rows the report lists by id, and how it says each: the level, the words after
     * "1 <table> row" and after "3 <table> rows", and what the import did with them.
     */
    private const LISTED = [
        self::NO_SCHEDULE => ['error', 'that someone holds is on no Schedule', 'that someone holds are on no Schedule', 'not imported'],
        self::NO_START => ['warning', 'has no day or no time', 'have no day or no time', 'not imported'],
        self::OUTSIDE => ['warning', 'is on a day outside its Schedule', 'are on a day outside its Schedule', 'not imported'],
        self::NO_LENGTH => ['warning', 'has no length', 'have no length', 'imported with the end at the start'],
    ];

    private readonly TableSync $kindSync;

    private readonly TableSync $scheduleSync;

    private readonly TableSync $shiftSync;

    private readonly TableSync $signUpSync;

    /** @var array<string, int> Legacy key => v2 id */
    private array $kinds = [];

    /** @var array<string, array{id: int, from: string, to: string}> by Legacy key */
    private array $schedules = [];

    /**
     * The Shifts so far, by seat table and Shift key.
     *
     * @var array<string, array<string, array{owned: array<string, mixed>, capacity: int, holders: array<int, array{int, array<string, mixed>, list<int|string>}>, groups: list<int>}>>
     */
    private array $shifts = [];

    /** @var array<string, array<string, list<int|string>>> why => seat table => the ids of the rows the report lists */
    private array $listed = [];

    /** @var array<string, array<string, int>> seat table => a kind's name Legacy's list lacks => rows that name it */
    private array $unknownKinds = [];

    /** @var array<string, array<string, int>> seat table => who Legacy lost ("VgID 26") => seats they held */
    private array $lost = [];

    /** Whether the Group has any scheduling in Legacy at all. */
    private bool $given = false;

    /** @var array<string, array<int|string, int>> seat table => seat row id => the v2 id of the Sign-up it became */
    private array $signUps = [];

    /** @var list<callable(): void> */
    private array $afterWrite = [];

    /**
     * @param  string  $symbol  the Group's committee symbol in Legacy
     * @param  ?int  $groupId  the Group's v2 id, or null when this run did not import it: then nothing is written and the run reports it
     */
    public function __construct(private readonly Run $run, private readonly string $symbol, private readonly ?int $groupId)
    {
        [$this->kindSync, $this->scheduleSync, $this->shiftSync, $this->signUpSync] = self::syncs($run);
    }

    /**
     * The four scheduling tables, in the order their rows point at each other, so the run
     * deletes Sign-ups before Shifts, Shifts before Schedules, and kinds last.
     *
     * @return array{TableSync, TableSync, TableSync, TableSync} kinds, Schedules, Shifts, Sign-ups
     */
    public static function syncs(Run $run): array
    {
        return [
            $run->sync(ShiftKind::class, self::KIND_OWNED),
            $run->sync(Schedule::class, self::SCHEDULE_OWNED),
            $run->sync(Shift::class, self::SHIFT_OWNED),
            $run->sync(SignUp::class, self::SIGN_UP_OWNED),
        ];
    }

    /**
     * One of the Group's shift kinds. `$source` is the Legacy table and `$key` its id there;
     * seats name the kind by that key. A new kind takes the next place in the Group's order, and
     * `$onInsert` (columns that are v2's from then on, such as `off_site`).
     *
     * @param  array<string, mixed>  $onInsert
     */
    public function kind(string $source, int|string $key, string $name, bool $active = true, array $onInsert = []): void
    {
        if ($this->hasNoGroup()) {
            return;
        }

        $this->kinds[(string) $key] = $this->kindSync->put($source, $key,
            owned: ['group_id' => $this->groupId, 'name' => $name, 'active' => $active],
            onInsert: ['sort_order' => count($this->kinds) + 1] + $onInsert,
        );
    }

    /**
     * One of the Group's Schedules. `$source` is the Legacy table and `$key` its id there; seats
     * name the Schedule by that key. The dates are `Y-m-d`, both ends included.
     */
    public function schedule(
        string $source,
        int|string $key,
        string $name,
        string $startsOn,
        string $endsOn,
        ScheduleState $state,
        ?string $description = null,
        ?string $groupTourMonth = null,
    ): void {
        if ($this->hasNoGroup()) {
            return;
        }

        $id = $this->scheduleSync->put($source, $key, owned: [
            'group_id' => $this->groupId,
            'name' => $name,
            'starts_on' => $startsOn,
            'ends_on' => $endsOn,
            'state' => $state,
            'description' => $description,
            'group_tour_month' => $groupTourMonth,
        ]);

        $this->schedules[(string) $key] = ['id' => $id, 'from' => $startsOn, 'to' => $endsOn];
    }

    /**
     * A Group's monthly Schedules, from its month table (`vgSchedules`), one per row:
     *
     * | Legacy | v2 |
     * | --- | --- |
     * | `YYYYMM` | the first and last day of that month. A row with no month is left out, and so is a second row for a month: Legacy reads the first |
     * | `MONTH_YEAR` | the name ("December, 2026"); with none, the month's ("December 2026") |
     * | `notes` | the description |
     * | `status` | `edit` (only the Scheduler sees it) is a draft; any other status is published |
     *
     * `$rows` narrows the table's rows, for a table that holds other rows than the daily
     * schedule's (Docents' and GDR's group-tour months).
     *
     * @return array<string, int> YYYYMM => Legacy ID
     */
    public function months(string $table, ?Builder $rows = null): array
    {
        $months = [];

        foreach ($this->run->legacy->rows(($rows ?? $this->run->legacy->table($table))->orderBy('ID')) as $row) {
            $yyyymm = trim((string) $row->YYYYMM);

            if (preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $yyyymm) !== 1) {
                $this->run->warn('schedules', "{$table} row {$row->ID} names no month (\"{$yyyymm}\"): not imported.");

                continue;
            }

            // Legacy's screens read the first row of a month.
            if (isset($months[$yyyymm])) {
                $this->run->warn('schedules', "{$table} row {$row->ID} is a second row for {$yyyymm}: not imported.");

                continue;
            }

            $month = CarbonImmutable::createFromFormat('!Ym', $yyyymm);

            $this->schedule($table, $row->ID,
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

    /**
     * One Legacy seat row. `$source` is the Legacy table it comes from. Nothing is written until
     * {@see write()}: a Shift's capacity is only known once every seat is in.
     */
    public function seat(string $source, Seat $seat): void
    {
        if ($this->hasNoGroup()) {
            return;
        }

        $schedule = $this->schedules[(string) $seat->schedule] ?? null;

        // A free seat on no Schedule is on no screen in Legacy either. A held one is a Sign-up lost.
        if ($schedule === null) {
            if ($seat->member !== null || $seat->lostHolder !== null) {
                $this->listed[self::NO_SCHEDULE][$source][] = $seat->id;
            }

            return;
        }

        $startsAt = self::start($seat);

        if ($startsAt === null) {
            $this->listed[self::NO_START][$source][] = $seat->id;

            return;
        }

        if ($startsAt->toDateString() < $schedule['from'] || $startsAt->toDateString() > $schedule['to']) {
            $this->listed[self::OUTSIDE][$source][] = $seat->id;

            return;
        }

        if ($seat->minutes <= 0) {
            $this->listed[self::NO_LENGTH][$source][] = $seat->id;
        }

        $endsAt = $startsAt->addMinutes(max(0, $seat->minutes));
        $kind = $seat->kind === null ? null : (string) $seat->kind;

        // A kind key the Group never gave: the seat row points at a kind Legacy deleted.
        $unknownKind = $kind !== null && ! isset($this->kinds[$kind]) ? $kind : $seat->unknownKind;

        if ($unknownKind !== null) {
            $this->unknownKinds[$source][$unknownKind] = ($this->unknownKinds[$source][$unknownKind] ?? 0) + 1;
            $kind = null;
        }

        $key = implode('|', [$seat->schedule, $startsAt->format('Y-m-d|H:i'), $endsAt->format('H:i'), $kind ?? '-', ...($seat->apart === null ? [] : [$seat->apart])]);

        $this->shifts[$source][$key] ??= [
            'owned' => [
                'schedule_id' => $schedule['id'],
                'starts_at' => $startsAt->utc(),
                'ends_at' => $endsAt->utc(),
                'shift_kind_id' => $kind === null ? null : $this->kinds[$kind],
                'audience' => $seat->audience,
            ],
            'capacity' => 0,
            'holders' => [],
            'groups' => $seat->audience === ShiftAudience::Chosen ? array_values(array_unique($seat->audienceGroups)) : [],
        ];

        $this->shifts[$source][$key]['capacity']++;

        if ($seat->lostHolder !== null) {
            $this->lost[$source][$seat->lostHolder] = ($this->lost[$source][$seat->lostHolder] ?? 0) + 1;
        }

        if ($seat->member === null) {
            return;
        }

        $memberId = MemberImporter::memberId($this->run, $seat->member);

        // Legacy deletes a Member and leaves the seats they held.
        if ($memberId === null) {
            $this->lost[$source]["MemberID {$seat->member}"] = ($this->lost[$source]["MemberID {$seat->member}"] ?? 0) + 1;

            return;
        }

        $held = $this->shifts[$source][$key]['holders'][$seat->member] ?? null;

        $this->shifts[$source][$key]['holders'][$seat->member] = [
            $memberId,
            $held === null ? $seat->record + self::NO_RECORD : self::addUp($held[1], $seat->record),
            [...$held[2] ?? [], $seat->id],
        ];
    }

    /** When a seat starts, on the museum's wall clock, or null when its day or time is not one. */
    private static function start(Seat $seat): ?CarbonImmutable
    {
        $date = DateText::date($seat->date);

        // Legacy's TIME column holds hours past 23 too ("30:00:00"): no time of day.
        if ($date === null || preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:\d{2})?$/', trim((string) $seat->time), $time) !== 1) {
            return null;
        }

        return CarbonImmutable::parse($date, config('app.org_timezone'))->setTime((int) $time[1], (int) $time[2]);
    }

    /**
     * The record of a Member who holds a second seat of the same Shift: the numbers of the two
     * rows added up, where "nobody recorded a value" stays null until one row has a number
     * (ADR-0023 §2). The Tour is the first row's that names one.
     *
     * @param  array<string, mixed>  $held
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private static function addUp(array $held, array $more): array
    {
        foreach ($more as $column => $value) {
            if ($value === null) {
                continue;
            }

            $held[$column] = $column === 'tour_id' || $held[$column] === null ? ($held[$column] ?? $value) : $held[$column] + $value;
        }

        return $held;
    }

    /** Write the Shifts the seats fold into, and their Sign-ups. Call once, after the last seat. */
    public function write(): void
    {
        if ($this->groupId === null && $this->given) {
            $this->run->error('schedules', "The committee \"{$this->symbol}\" was not imported, so its Schedules, Shifts and Sign-ups are not.");
        }

        /** @var array<int, list<int>> v2 Shift id => the Groups a `chosen` Shift is offered to */
        $audienceGroups = [];

        foreach ($this->shifts as $source => $shifts) {
            foreach ($shifts as $key => $shift) {
                // A Shift that is new this run cannot hold a Sign-up made in v2.
                $mayHoldOthers = $this->shiftSync->has($source, $key);
                $shiftId = $this->shiftSync->put($source, $key, $shift['owned'] + ['capacity' => $shift['capacity']]);
                $audienceGroups[$shiftId] = $shift['groups'];

                foreach ($shift['holders'] as $legacyMemberId => [$memberId, $record, $seats]) {
                    $signUpId = $this->signUp($source, "{$key}|{$legacyMemberId}", ['shift_id' => $shiftId, 'member_id' => $memberId] + $record, $mayHoldOthers);

                    foreach ($seats as $seatId) {
                        $this->signUps[$source][$seatId] = $signUpId;
                    }
                }
            }
        }

        $this->shifts = [];

        $this->writeAudienceGroups($audienceGroups);
        $this->report();

        foreach ($this->afterWrite as $callback) {
            $callback();
        }
    }

    /**
     * Run this at the end of {@see write()}, once every Sign-up has its v2 id: for what a Group
     * hangs off its Sign-ups (Gallery Interpreters' Objects).
     *
     * @param  callable(): void  $callback
     */
    public function afterWrite(callable $callback): void
    {
        $this->afterWrite[] = $callback;
    }

    /** The v2 id of the Sign-up a seat row became, or null when it became none. Ask after {@see write()}. */
    public function signUpOf(string $source, int|string $seatId): ?int
    {
        return $this->signUps[$source][$seatId] ?? null;
    }

    /**
     * Make `group_shift` of the Shifts just written exactly the Groups their seats name (#1012,
     * #1133), and turn on the Group's `chosen_audiences` when one of its Shifts is `chosen`
     * (ADR-0021 §4 amendment). The pivot has no Legacy key: the rows of these Shifts are compared
     * whole, under the deletion brake. Rows of Shifts v2 made go when the run deletes those Shifts.
     *
     * @param  array<int, list<int>>  $audienceGroups  v2 Shift id => Group ids
     */
    private function writeAudienceGroups(array $audienceGroups): void
    {
        $pairs = [];

        foreach ($audienceGroups as $shiftId => $groupIds) {
            foreach ($groupIds as $groupId) {
                $pairs[] = [$shiftId, $groupId];
            }
        }

        $this->run->syncPivot(self::AUDIENCE_GROUPS, ['shift_id', 'group_id'], $pairs, within: array_keys($audienceGroups));

        if (array_filter($audienceGroups) !== []) {
            Group::whereKey($this->groupId)->where('chosen_audiences', false)->update(['chosen_audiences' => true]);
        }
    }

    /**
     * Write one Sign-up. v2 allows a Member one seat on a Shift, so a Sign-up made in v2 for the
     * same Member on the same Shift is taken over, not doubled.
     *
     * @param  array<string, mixed>  $owned
     */
    private function signUp(string $source, string $key, array $owned, bool $shiftMayHoldOthers): int
    {
        if ($shiftMayHoldOthers && ! $this->signUpSync->has($source, $key)) {
            $made = SignUp::where('shift_id', $owned['shift_id'])->where('member_id', $owned['member_id'])->value('id');

            if ($made !== null && ! $this->signUpSync->isKeyed($made)) {
                return $this->signUpSync->adopt($source, $key, $made, $owned);
            }
        }

        return $this->signUpSync->put($source, $key, $owned);
    }

    /** Note that the Group has scheduling in Legacy, and say whether there is no Group to write it to. */
    private function hasNoGroup(): bool
    {
        $this->given = true;

        return $this->groupId === null;
    }

    /** One line per seat table for each kind of row the import could not bring over whole. */
    private function report(): void
    {
        foreach ($this->lost as $source => $holders) {
            ksort($holders, SORT_NATURAL);

            $this->run->error('sign_ups', self::rows(array_sum($holders), $source, 'is', 'are').' held by someone Legacy no longer has ('
                .implode(', ', array_keys($holders)).'): imported as free seats.');
        }

        foreach ($this->listed as $why => $sources) {
            foreach ($sources as $source => $ids) {
                [$level, $one, $many, $done] = self::LISTED[$why];
                $message = self::rows(count($ids), $source, $one, $many).' ('.self::ids($ids)."): {$done}.";

                $level === 'error' ? $this->run->error('shifts', $message) : $this->run->warn('shifts', $message);
            }
        }

        foreach ($this->unknownKinds as $source => $names) {
            foreach ($names as $name => $count) {
                $this->run->warn('shifts', self::rows($count, $source, 'has', 'have')." the shift kind \"{$name}\", which Legacy's list of kinds does not have: imported with no kind.");
            }
        }

        $this->lost = [];
        $this->listed = [];
        $this->unknownKinds = [];
    }

    /**
     * "ID 4, 9", and past ten of them "ID 4, 9, ... and 31 more".
     *
     * @param  list<int|string>  $ids
     */
    public static function ids(array $ids): string
    {
        sort($ids);
        $more = count($ids) - 10;

        return 'ID '.implode(', ', array_slice($ids, 0, 10)).($more > 0 ? " and {$more} more" : '');
    }

    /** "1 vgscheduledTours row is" or "3 vgscheduledTours rows are". */
    private static function rows(int $count, string $source, string $one, string $many): string
    {
        return "{$count} {$source} ".($count === 1 ? "row {$one}" : "rows {$many}");
    }
}
