<?php

namespace App\Legacy\Importers;

use App\Legacy\DateText;
use App\Legacy\Importer;
use App\Legacy\Run;
use App\Legacy\TableSync;
use App\Models\BookingType;
use App\Models\GroupMember;
use App\Models\Qualification;
use App\Models\Tour;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Docents' and GDR's Tours, booking types and tour qualifications (spec #1114, #1135, ADR-0032,
 * ADR-0033). After {@see MembershipImporter}, since a qualification hangs off a membership, and
 * before {@see SchedulingImporter}, since a Sign-up names its Tour and `sign_ups.tour_id`
 * restricts deletes: Tours must be deleted after Sign-ups and Bookings. The field map:
 *
 * | Legacy | v2 |
 * | --- | --- |
 * | `docenttour`, `gdrtour` row | a Tour of the Group. `Name` trimmed, `Active` |
 * | (Legacy's code) | open to all: the tours Legacy lets anyone give, by id (Docents 1 Museum Highlights, 2 Family Museum, 33 Custom (Group), 35 Family Museum-ROMCAP; GDR 1 Les trésors du musée, 33 Custom (Group)). Set on insert, then v2's |
 * | a second Tour of the same name, as v2 compares names (no case, no accents) | the name with ` (<ID>)` after it. An active Tour keeps the plain name before an inactive one |
 * | `docentgroupTourType`, `gdrgroupTourType` row | a booking type. `Name` and `PaidType` make the name ("Tour Paid", "Spot Libre"); `RatePerVisitor`, `RatePerDocentHour` the rates. Active and in Legacy's order on insert |
 * | `docentToTour`, `gdrToTour` row | a qualification: the membership of the roster row's Member, on the Tour. `Active`, `LastVetDate`. Rows of one Member and Tour fold: active when one is, the latest vet date |
 *
 * Not imported: `SectionID` (ADR-0033: the Tour list is flat), `ChoiceTour` (the slot-to-Tour
 * table says it), `PublicTour` (the public listing), `gdrToTour.Status` (always `Active`). The
 * status rules (the trainee and starter Tours) are Group settings, left to v2. A qualification
 * naming a Tour or a roster row Legacy deleted is left out with one warning per kind and table:
 * Legacy's own lists never show them.
 */
final class TourImporter implements Importer
{
    /** The committees with Tours. */
    public const GROUPS = ['docent', 'gdr'];

    public const TOUR_OWNED = ['group_id', 'name', 'active'];

    public const BOOKING_TYPE_OWNED = ['group_id', 'name', 'rate_per_visitor', 'rate_per_docent_hour'];

    public const QUALIFICATION_OWNED = ['group_member_id', 'tour_id', 'active', 'last_vet_date'];

    /** The tours Legacy's code lets anyone give (ADR-0033 §6). */
    private const OPEN_TO_ALL = ['docent' => [1, 2, 33, 35], 'gdr' => [1, 33]];

    /** The column of each committee's tables that names a roster row. */
    public const ROSTER_LINK = ['docent' => 'DocentID', 'gdr' => 'GDRID'];

    private Run $run;

    /** The Tour table of a committee, which is also the legacy_keys source of its Tours. */
    public static function tours(string $symbol): string
    {
        return "{$symbol}tour";
    }

    /** The v2 Tour of a Legacy Tour ID, or null. */
    public static function tourId(Run $run, string $symbol, int $legacyId): ?int
    {
        return $legacyId > 0 ? $run->idOf(Tour::class, self::tours($symbol), $legacyId) : null;
    }

    public function import(Run $run): void
    {
        $this->run = $run;
        $tours = $run->sync(Tour::class, self::TOUR_OWNED);
        $types = $run->sync(BookingType::class, self::BOOKING_TYPE_OWNED);
        $qualifications = $run->sync(Qualification::class, self::QUALIFICATION_OWNED);
        $groupIds = GroupImporter::committeeIds($run);

        foreach (self::GROUPS as $symbol) {
            $groupId = $groupIds[$symbol] ?? null;

            if ($groupId === null) {
                continue;
            }

            $this->tourList($tours, $symbol, $groupId);
            $this->bookingTypes($types, $symbol, $groupId);
            $this->qualifications($qualifications, $symbol);
        }
    }

    private function tourList(TableSync $sync, string $symbol, int $groupId): void
    {
        $source = self::tours($symbol);
        $rows = $this->run->legacy->rows($this->run->legacy->table($source)->orderByDesc('Active')->orderBy('ID'));
        $named = [];

        foreach ($rows as $row) {
            $name = trim((string) $row->Name);

            if (isset($named[self::nameKey($name)])) {
                $name = "{$name} ({$row->ID})";
            }

            $named[self::nameKey($name)] = ['id' => (int) $row->ID, 'name' => $name, 'active' => (int) $row->Active === 1];
        }

        $made = $this->releaseNames($sync, Tour::class, $source, $groupId, $named);

        foreach ($named as $key => $tour) {
            $this->putNamed($sync, $source, $tour['id'], $made[$key] ?? null,
                owned: ['group_id' => $groupId, 'name' => $tour['name'], 'active' => $tour['active']],
                onInsert: ['open_to_all' => in_array($tour['id'], self::OPEN_TO_ALL[$symbol], true)],
            );
        }
    }

    private function bookingTypes(TableSync $sync, string $symbol, int $groupId): void
    {
        $source = "{$symbol}groupTourType";
        $named = [];

        foreach ($this->run->legacy->rows($this->run->legacy->table($source)->orderBy('ID')) as $row) {
            $name = trim(trim((string) $row->Name).' '.trim((string) $row->PaidType));

            if (isset($named[self::nameKey($name)])) {
                $name = "{$name} ({$row->ID})";
            }

            $named[self::nameKey($name)] = ['id' => (int) $row->ID, 'name' => $name, 'visitor' => (int) $row->RatePerVisitor, 'hour' => (int) $row->RatePerDocentHour];
        }

        $made = $this->releaseNames($sync, BookingType::class, $source, $groupId, $named);
        $order = 0;

        foreach ($named as $key => $type) {
            $this->putNamed($sync, $source, $type['id'], $made[$key] ?? null,
                owned: [
                    'group_id' => $groupId,
                    'name' => $type['name'],
                    'rate_per_visitor' => number_format($type['visitor'], 2, '.', ''),
                    'rate_per_docent_hour' => number_format($type['hour'], 2, '.', ''),
                ],
                onInsert: ['active' => true, 'sort_order' => $order++],
            );
        }
    }

    private function qualifications(TableSync $sync, string $symbol): void
    {
        $source = "{$symbol}ToTour";
        $link = self::ROSTER_LINK[$symbol];
        $roster = $this->run->legacy->table($symbol)->pluck('MemberID', 'ID')->map(fn ($id) => (int) $id)->all();
        $folded = [];
        $noTour = [];
        $noOne = [];

        foreach ($this->run->legacy->rows($this->run->legacy->table($source)->orderBy('TourID')->orderBy($link)) as $row) {
            $tourId = self::tourId($this->run, $symbol, (int) $row->TourID);

            if ($tourId === null) {
                $noTour[] = (int) $row->TourID;

                continue;
            }

            $legacyMemberId = $roster[(int) $row->{$link}] ?? 0;
            $membershipId = $legacyMemberId > 0 ? $this->run->idOf(GroupMember::class, $symbol, $legacyMemberId) : null;

            if ($membershipId === null) {
                $noOne[] = (int) $row->{$link};

                continue;
            }

            $key = "{$legacyMemberId}:{$row->TourID}";
            $date = DateText::date($row->LastVetDate);
            $held = $folded[$key] ?? null;

            $folded[$key] = [
                'group_member_id' => $membershipId,
                'tour_id' => $tourId,
                'active' => ($held['active'] ?? false) || (int) $row->Active === 1,
                'last_vet_date' => max($held['last_vet_date'] ?? null, $date),
            ];
        }

        // v2 allows one qualification per membership and Tour, so one made in v2 is taken over.
        $made = [];

        foreach (Qualification::query()->toBase()->get(['id', 'group_member_id', 'tour_id']) as $row) {
            $made["{$row->group_member_id}|{$row->tour_id}"] = (int) $row->id;
        }

        foreach ($folded as $key => $owned) {
            $this->putNamed($sync, $source, $key, $made["{$owned['group_member_id']}|{$owned['tour_id']}"] ?? null, $owned);
        }

        $this->warnMissing($source, $noTour, 'a Tour Legacy no longer has', 'TourID');
        $this->warnMissing($source, $noOne, 'someone Legacy no longer has on the roster', $link);
    }

    /**
     * Put a row, taking over the one v2 made for it (same name, same pair) the first time.
     *
     * @param  array<string, mixed>  $owned
     * @param  array<string, mixed>  $onInsert
     */
    private function putNamed(TableSync $sync, string $source, int|string $key, ?int $made, array $owned, array $onInsert = []): int
    {
        return $made !== null && ! $sync->has($source, $key) && ! $sync->isKeyed($made)
            ? $sync->adopt($source, $key, $made, $owned)
            : $sync->put($source, $key, $owned, $onInsert);
    }

    /**
     * Free each name this run gives to another row of the Group, as {@see ObjectImporter} does:
     * a name moving between two rows would trip the unique index. A row made in v2 with a name
     * this run gives keeps it, and the Legacy row takes that row over.
     *
     * @param  class-string<Model>  $model
     * @param  array<string, array{id: int, name: string}>  $named  name key => row
     * @return array<string, int> name key => id of the row made in v2 with that name
     */
    private function releaseNames(TableSync $sync, string $model, string $source, int $groupId, array $named): array
    {
        $table = (new $model)->getTable();
        $made = [];

        foreach (DB::table($table)->where('group_id', $groupId)->get(['id', 'name']) as $row) {
            $key = self::nameKey($row->name);
            $id = (int) $row->id;

            if (! isset($named[$key])) {
                continue;
            }

            $owner = $sync->knownId($source, $named[$key]['id']);

            if ($owner === $id) {
                continue;
            }

            if ($owner === null && ! $sync->isKeyed($id)) {
                $made[$key] = $id;

                continue;
            }

            DB::table($table)->where('id', $id)->update(['name' => "legacy-import-parked-{$id}"]);
        }

        return $made;
    }

    /** @param  list<int>  $ids  one per row */
    private function warnMissing(string $source, array $ids, string $what, string $column): void
    {
        if ($ids === []) {
            return;
        }

        $rows = count($ids);
        $named = array_unique($ids);
        sort($named);

        $this->run->warn('qualifications', "{$rows} {$source} ".($rows === 1 ? 'row names' : 'rows name')." {$what} ({$column} ".implode(', ', $named).'): not imported.');
    }

    /** A name as v2's unique index compares it: no case, no accents, no outer spaces. */
    private static function nameKey(string $name): string
    {
        return Str::lower(Str::ascii(trim($name)));
    }
}
