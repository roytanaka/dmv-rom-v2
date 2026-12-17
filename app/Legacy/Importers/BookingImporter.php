<?php

namespace App\Legacy\Importers;

use App\Enums\ScheduleState;
use App\Enums\ShiftAudience;
use App\Legacy\DateText;
use App\Legacy\DeletionBrake;
use App\Legacy\Importer;
use App\Legacy\Run;
use App\Legacy\Scheduling\ScheduleWriter;
use App\Legacy\TableSync;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\Group;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\ShiftKind;
use App\Models\SignUp;
use App\Support\Scheduling\GroupTourSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Docents' and GDR's group tours as Bookings (spec #1114, #1135, ADR-0032), and the tour slots'
 * Tours (ADR-0033 §1). After {@see SchedulingImporter}, which makes the slots (shift kinds), and
 * {@see TourImporter}. The field map:
 *
 * | Legacy | v2 |
 * | --- | --- |
 * | `docentSchedules`, `gdrSchedules` row with `status` `group` | the month's group-tour Schedule: published, the whole month, `group_tour_month` its first day, named as v2 names a new one ("Group tours – December 2026"; GDR in French). `notes` is the description. A second row for a month is left out |
 * | (none) | the Group's group-tour shift kind, "Group Tour" (GDR "Visite de groupe"), made when the Group has group tours, and set as the Group's group-tour kind. One the Group already has in v2 is taken over |
 * | `docentgroupTours`, `gdrgroupTours` row | a Booking, with one Shift on the Schedule of its `YYYYMM` |
 * | `Date`, `Start_Time`, `End_Time` | the Shift's start and end, on the museum's clock. An end at or before the start is read on a 12-hour clock, as Legacy's screens print it ("9:30-10:30" is 21:30 to 22:30) |
 * | `Required` | the Shift's capacity: the docents needed. More people on it in Legacy: as many as they are |
 * | `docentgroupToDocent`, `gdrgroupToGDR` row | a Sign-up on the Shift: the roster row's Member, giving the Booking's Tour. A Member on it twice is one Sign-up |
 * | `TourID` | the Tour |
 * | `GroupTourTypeID` | the booking type |
 * | `Client_Name`, `Visitors`, `GroupLeader`, `OrderNumber`, `Comments` | client, visitors, leader, order number, comments (trimmed; empty is none) |
 * | `OrderDate` | the order date. Legacy holds typed text ("March 18, 2025", "Friday, March 1", "N/A"): a month and day, with or without the year and the weekday. No year: the last such day on or before the tour. Anything else: none, with a warning |
 * | `Earned` | v2 works Earned out (ADR-0032 §7). Where Legacy's figure differs (old rates, a Statistician's change, Spot hours counted as shifts), it is the Booking's correction, so the reports add up as Legacy's do |
 * | `docentsignupTourToTour`, `gdrsignupTourToTour` row | the slot (shift kind) gives that Tour |
 *
 * Not imported: `DocentShifts`/`GDRShifts`, `NumberOfShifts` and `Shifts` (ADR-0032 §1: one
 * Shift per Booking; multi-shift group tours stopped in 2019), `Posted`, `confirmed`,
 * `ExhibitionRevenue`. Rows of `docentgroupToDocent` on a group tour Legacy deleted are its
 * debris and left out silently.
 */
final class BookingImporter implements Importer
{
    public const OWNED = [
        'group_id', 'shift_id', 'tour_id', 'booking_type_id', 'client', 'visitors', 'leader',
        'order_number', 'order_date', 'comments', 'earned_correction',
    ];

    /** Each committee's tables, its group-tour kind's name, and the language of its Schedule names. */
    private const GROUPS = [
        'docent' => ['schedules' => 'docentSchedules', 'bookings' => 'docentgroupTours', 'givers' => 'docentgroupToDocent', 'kind' => 'Group Tour', 'locale' => 'en'],
        'gdr' => ['schedules' => 'gdrSchedules', 'bookings' => 'gdrgroupTours', 'givers' => 'gdrgroupToGDR', 'kind' => 'Visite de groupe', 'locale' => 'fr'],
    ];

    /** The legacy_keys source of a Group's group-tour shift kind; the key is the committee symbol. */
    private const KIND = 'groupTour';

    private const KIND_TOURS = 'shift_kind_tour';

    private const MONTHS = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    private Run $run;

    private TableSync $kinds;

    private TableSync $schedules;

    private TableSync $shifts;

    private TableSync $signUps;

    private TableSync $bookings;

    /** @var array<string, array<string, list<int|string>>> level|message => table => listed ids */
    private array $listed = [];

    public function import(Run $run): void
    {
        $this->run = $run;
        [$this->kinds, $this->schedules, $this->shifts, $this->signUps] = ScheduleWriter::syncs($run);
        $this->bookings = $run->sync(Booking::class, self::OWNED);
        $groupIds = GroupImporter::committeeIds($run);

        foreach (self::GROUPS as $symbol => $tables) {
            if (isset($groupIds[$symbol])) {
                $this->group($symbol, $tables, Group::findOrFail($groupIds[$symbol]));
            }
        }

        $this->report();
        $this->kindTours();
    }

    /** @param  array{schedules: string, bookings: string, givers: string, kind: string, locale: string}  $tables */
    private function group(string $symbol, array $tables, Group $group): void
    {
        $months = $this->months($tables['schedules'], $group, $tables['locale']);
        $rows = $this->run->legacy->rows($this->run->legacy->table($tables['bookings'])->orderBy('ID'))->all();

        if ($rows === []) {
            return;
        }

        $kindId = $this->groupTourKind($symbol, $tables['kind'], $group);
        $rates = $this->run->legacy->table("{$symbol}groupTourType")->get(['ID', 'RatePerVisitor', 'RatePerDocentHour'])->keyBy('ID');
        $link = TourImporter::ROSTER_LINK[$symbol];
        $roster = $this->run->legacy->table($symbol)->pluck('MemberID', 'ID')->map(fn ($id) => (int) $id)->all();
        $givers = [];

        foreach ($this->run->legacy->table($tables['givers'])->orderBy('GroupTourID')->orderBy($link)->get() as $row) {
            $givers[(int) $row->GroupTourID][] = (int) $row->{$link};
        }

        $lost = [];

        foreach ($rows as $row) {
            $source = $tables['bookings'];
            $tourId = TourImporter::tourId($this->run, $symbol, (int) $row->TourID);
            $typeId = $this->run->idOf(BookingType::class, "{$symbol}groupTourType", (int) $row->GroupTourTypeID);
            $schedule = $months[trim((string) $row->YYYYMM)] ?? null;

            if ($tourId === null) {
                $this->list('error', 'names a Tour Legacy no longer has', 'name a Tour Legacy no longer has', 'not imported', $source, $row->ID);

                continue;
            }

            if ($typeId === null) {
                $this->list('error', 'names a booking type Legacy no longer has', 'name a booking type Legacy no longer has', 'not imported', $source, $row->ID);

                continue;
            }

            if ($schedule === null) {
                $this->list('error', "is in a month with no group-tour row in {$tables['schedules']}", "are in a month with no group-tour row in {$tables['schedules']}", 'not imported', $source, $row->ID);

                continue;
            }

            [$startsAt, $endsAt] = self::times($row) ?? [null, null];

            if ($startsAt === null) {
                $this->list('warning', 'has no day or no time', 'have no day or no time', 'not imported', $source, $row->ID);

                continue;
            }

            if ($startsAt->format('Y-m') !== substr($schedule['month'], 0, 7)) {
                $this->list('warning', 'is on a day outside its month', 'are on a day outside its month', 'not imported', $source, $row->ID);

                continue;
            }

            if ($endsAt->equalTo($startsAt)) {
                $this->list('warning', 'has no length', 'have no length', 'imported with the end at the start', $source, $row->ID);
            }

            // Who gives it: one Sign-up per Member.
            $members = [];
            $lostSeats = 0;

            foreach (array_unique($givers[(int) $row->ID] ?? []) as $rosterId) {
                $legacyMemberId = $roster[$rosterId] ?? 0;
                $memberId = $legacyMemberId > 0 ? $this->run->idOf(Member::class, MemberImporter::SOURCE, $legacyMemberId) : null;

                if ($memberId === null) {
                    $who = $legacyMemberId > 0 ? "MemberID {$legacyMemberId}" : "{$link} {$rosterId}";
                    $lost[$tables['givers']][$who] = ($lost[$tables['givers']][$who] ?? 0) + 1;
                    $lostSeats++;

                    continue;
                }

                $members[$legacyMemberId] = $memberId;
            }

            $mayHoldOthers = $this->shifts->has($source, $row->ID);
            $shiftId = $this->shifts->put($source, $row->ID, [
                'schedule_id' => $schedule['id'],
                'starts_at' => $startsAt->utc(),
                'ends_at' => $endsAt->utc(),
                'capacity' => max((int) $row->Required, count($members) + $lostSeats, 1),
                'shift_kind_id' => $kindId,
                'audience' => ShiftAudience::Group,
            ]);

            foreach ($members as $legacyMemberId => $memberId) {
                $this->signUp($tables['givers'], "{$row->ID}|{$legacyMemberId}", $shiftId, $memberId, $tourId, $mayHoldOthers);
            }

            $orderDate = self::orderDate($row->OrderDate, $startsAt);

            if ($orderDate === false) {
                $this->list('warning', 'has an order date that is not a date', 'have an order date that is not a date', 'imported with none', $source, $row->ID);
                $orderDate = null;
            }

            $rate = $rates[$row->GroupTourTypeID];
            $minutes = (int) $startsAt->diffInMinutes($endsAt);
            $worked = (int) $rate->RatePerVisitor * 100 * max(0, (int) $row->Visitors)
                + (int) round((int) $rate->RatePerDocentHour * 100 * count($members) * $minutes / 60);
            $earned = (int) round((float) $row->Earned * 100);

            $this->bookings->put($source, $row->ID, [
                'group_id' => $group->id,
                'shift_id' => $shiftId,
                'tour_id' => $tourId,
                'booking_type_id' => $typeId,
                'client' => trim((string) $row->Client_Name),
                'visitors' => max(0, (int) $row->Visitors),
                'leader' => self::text($row->GroupLeader),
                'order_number' => self::text($row->OrderNumber),
                'order_date' => $orderDate,
                'comments' => self::text($row->Comments),
                'earned_correction' => $earned === $worked ? null : number_format($earned / 100, 2, '.', ''),
            ]);
        }

        foreach ($lost as $source => $holders) {
            ksort($holders, SORT_NATURAL);
            $count = array_sum($holders);

            $this->run->error('sign_ups', "{$count} {$source} ".($count === 1 ? 'row is' : 'rows are').' held by someone Legacy no longer has ('.implode(', ', array_keys($holders)).'): imported as free seats.');
        }
    }

    /**
     * The group-tour Schedules, from the `group` rows of the month table.
     *
     * @return array<string, array{id: int, month: string}> YYYYMM => the Schedule
     */
    private function months(string $table, Group $group, string $locale): array
    {
        $months = [];

        foreach ($this->run->legacy->rows($this->run->legacy->table($table)->where('status', 'group')->orderBy('ID')) as $row) {
            $yyyymm = trim((string) $row->YYYYMM);

            if (preg_match('/^\d{4}(0[1-9]|1[0-2])$/', $yyyymm) !== 1) {
                $this->run->warn('schedules', "{$table} row {$row->ID} names no month (\"{$yyyymm}\"): not imported.");

                continue;
            }

            if (isset($months[$yyyymm])) {
                $this->run->warn('schedules', "{$table} row {$row->ID} is a second group-tour row for {$yyyymm}: not imported.");

                continue;
            }

            $month = CarbonImmutable::createFromFormat('!Ym', $yyyymm);
            $owned = [
                'group_id' => $group->id,
                'name' => GroupTourSchedule::nameFor($group, $month, $locale),
                'starts_on' => $month->toDateString(),
                'ends_on' => $month->endOfMonth()->toDateString(),
                'state' => ScheduleState::Published,
                'description' => trim((string) $row->notes) ?: null,
                'group_tour_month' => $month->toDateString(),
            ];

            // v2 holds one group-tour Schedule per Group and month: one a Booker made is taken over.
            $made = $this->schedules->has($table, $row->ID) ? null
                : Schedule::where('group_id', $group->id)->where('group_tour_month', $month->toDateString())->value('id');

            $id = $made !== null && ! $this->schedules->isKeyed($made)
                ? $this->schedules->adopt($table, $row->ID, $made, $owned)
                : $this->schedules->put($table, $row->ID, $owned);

            $months[$yyyymm] = ['id' => $id, 'month' => $month->toDateString()];
        }

        return $months;
    }

    /** The Group's group-tour shift kind, and the Group pointed at it. */
    private function groupTourKind(string $symbol, string $name, Group $group): int
    {
        $owned = ['group_id' => $group->id, 'name' => $name, 'active' => true];
        $made = $group->group_tour_shift_kind_id;

        if (! $this->kinds->has(self::KIND, $symbol) && $made !== null && ! $this->kinds->isKeyed($made)) {
            $id = $this->kinds->adopt(self::KIND, $symbol, $made, $owned);
        } else {
            $id = $this->kinds->put(self::KIND, $symbol, $owned, [
                'sort_order' => (int) ShiftKind::where('group_id', $group->id)->max('sort_order') + 1,
            ]);
        }

        if ($made !== $id) {
            Group::whereKey($group->id)->update(['group_tour_shift_kind_id' => $id]);
        }

        return $id;
    }

    /** One Sign-up; one made in v2 for the same Member on the Shift is taken over. */
    private function signUp(string $source, string $key, int $shiftId, int $memberId, int $tourId, bool $shiftMayHoldOthers): void
    {
        $owned = array_fill_keys(ScheduleWriter::SIGN_UP_OWNED, null);
        $owned = ['shift_id' => $shiftId, 'member_id' => $memberId, 'tour_id' => $tourId] + $owned;

        if ($shiftMayHoldOthers && ! $this->signUps->has($source, $key)) {
            $made = SignUp::where('shift_id', $shiftId)->where('member_id', $memberId)->value('id');

            if ($made !== null && ! $this->signUps->isKeyed($made)) {
                $this->signUps->adopt($source, $key, $made, $owned);

                return;
            }
        }

        $this->signUps->put($source, $key, $owned);
    }

    /**
     * When a group tour starts and ends, on the museum's clock, or null when its day or start is
     * not one. An end at or before the start is read on a 12-hour clock.
     *
     * @return ?array{CarbonImmutable, CarbonImmutable}
     */
    private static function times(object $row): ?array
    {
        $date = DateText::date($row->Date === null ? null : substr(trim($row->Date), 0, 10));
        $start = self::minuteOfDay($row->Start_Time);

        if ($date === null || $start === null) {
            return null;
        }

        $day = CarbonImmutable::parse($date, config('app.org_timezone'));
        $end = self::minuteOfDay($row->End_Time) ?? $start;

        while ($end < $start) {
            $end += 720;
        }

        return [$day->addMinutes($start), $day->addMinutes($end)];
    }

    /** Minutes since midnight of a `H:i:s` TIME value, or null. */
    private static function minuteOfDay(?string $time): ?int
    {
        if (preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:\d{2})?$/', trim((string) $time), $parts) !== 1) {
            return null;
        }

        return (int) $parts[1] * 60 + (int) $parts[2];
    }

    /**
     * The order date Legacy's text names, `Y-m-d`; null when there is no text; false when the
     * text is not a date.
     */
    private static function orderDate(?string $text, CarbonImmutable $tour): string|false|null
    {
        $text = trim((string) $text);

        if ($text === '') {
            return null;
        }

        if (($date = DateText::date($text)) !== null) {
            return $date;
        }

        // "Friday, September 9, 2011", "Aug. 30 2011", "sept 21", "May 2".
        $text = (string) preg_replace('/^(mon|tue|wed|thu|fri|sat|sun)[a-z]*\.?,?\s+/i', '', $text);

        if (preg_match('/^([a-z]+)\.?\s+(\d{1,2})(?:st|nd|rd|th)?(?:,?\s*(\d{4}))?$/i', $text, $parts) !== 1) {
            return false;
        }

        $month = array_search(strtolower(substr($parts[1], 0, 3)), self::MONTHS, true);

        if ($month === false || ! checkdate($month + 1, (int) $parts[2], (int) ($parts[3] ?? 2000))) {
            return false;
        }

        if (($parts[3] ?? '') !== '') {
            return sprintf('%04d-%02d-%02d', $parts[3], $month + 1, $parts[2]);
        }

        // No year: the last such day on or before the tour.
        $year = $tour->year;
        $date = sprintf('%04d-%02d-%02d', $year, $month + 1, $parts[2]);

        if ($date > $tour->toDateString() || ! checkdate($month + 1, (int) $parts[2], $year)) {
            $date = sprintf('%04d-%02d-%02d', $year - 1, $month + 1, $parts[2]);
        }

        return checkdate($month + 1, (int) $parts[2], (int) substr($date, 0, 4)) ? $date : false;
    }

    private static function text(?string $text): ?string
    {
        return trim((string) $text) ?: null;
    }

    private function list(string $level, string $one, string $many, string $done, string $source, int|string $id): void
    {
        $this->listed["{$level}|{$one}|{$many}|{$done}"][$source][] = $id;
    }

    /** One line per Legacy table for each kind of row the import could not bring over whole. */
    private function report(): void
    {
        foreach ($this->listed as $why => $sources) {
            [$level, $one, $many, $done] = explode('|', $why);

            foreach ($sources as $source => $ids) {
                $count = count($ids);
                $message = "{$count} {$source} ".($count === 1 ? "row {$one}" : "rows {$many}").' ('.ScheduleWriter::ids($ids)."): {$done}.";

                $level === 'error' ? $this->run->error('bookings', $message) : $this->run->warn('bookings', $message);
            }
        }

        $this->listed = [];
    }

    /**
     * Make `shift_kind_tour` exactly Legacy's slot-to-Tour tables. The pivot has no Legacy row of
     * its own, so it is compared whole, as `member_skill` is: a mapping made in v2 is deleted.
     * A row naming a slot or a Tour Legacy deleted is its debris, left out silently.
     *
     * @throws DeletionBrake
     */
    private function kindTours(): void
    {
        $pairs = [];

        foreach (TourImporter::GROUPS as $symbol) {
            foreach ($this->run->legacy->table("{$symbol}signupTourToTour")->get() as $row) {
                $kindId = $this->run->idOf(ShiftKind::class, "{$symbol}signupTour", (int) $row->SignUpTourID);
                $tourId = TourImporter::tourId($this->run, $symbol, (int) $row->TourID);

                if ($kindId !== null && $tourId !== null) {
                    $pairs["{$kindId}|{$tourId}"] = [$kindId, $tourId];
                }
            }
        }

        $counts = $this->run->counts(self::KIND_TOURS);
        $stale = [];

        foreach (DB::table(self::KIND_TOURS)->get(['id', 'shift_kind_id', 'tour_id']) as $row) {
            if (isset($pairs["{$row->shift_kind_id}|{$row->tour_id}"])) {
                unset($pairs["{$row->shift_kind_id}|{$row->tour_id}"]);
                $counts->unchanged++;
            } else {
                $stale[] = (int) $row->id;
            }
        }

        $total = $counts->unchanged + count($stale);

        if (! $this->run->allowMassDelete && count($stale) > $total * Run::BRAKE) {
            throw new DeletionBrake(self::KIND_TOURS, count($stale), $total);
        }

        DB::table(self::KIND_TOURS)->whereIn('id', $stale)->delete();

        $now = now();
        DB::table(self::KIND_TOURS)->insert(array_map(fn (array $pair) => [
            'shift_kind_id' => $pair[0], 'tour_id' => $pair[1], 'created_at' => $now, 'updated_at' => $now,
        ], array_values($pairs)));

        $counts->deleted += count($stale);
        $counts->inserted += count($pairs);
    }
}
