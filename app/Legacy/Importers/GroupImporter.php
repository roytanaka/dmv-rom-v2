<?php

namespace App\Legacy\Importers;

use App\Enums\Kind;
use App\Enums\LifecycleState;
use App\Enums\ListingVisibility;
use App\Legacy\Importer;
use App\Legacy\Maps\GroupMap;
use App\Legacy\Run;
use App\Legacy\TableSync;
use App\Models\Group;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Groups and sub-groups (spec #1114, #1121): Legacy's `Committee` and `subCommittee` tables
 * become v2's Group tree.
 *
 * The import owns a Group's name, parent and lifecycle. Every other column is v2's: it gets a
 * first value when the import makes the Group (slug, Kind, capabilities, the About text) and is
 * never written again, so a Group changed in DMV Settings keeps its settings. One exception:
 * Takes donors is turned on for the Friends Groups on every run ({@see TAKES_DONORS}).
 *
 * The tree: the `Members` pseudo-committee is the DMV root; each committee sits under the
 * section {@see GroupMap} names; a sub-committee sits under its committee, and the root's own
 * sub-committees under the Governance section. A committee Legacy switched off is archived.
 */
final class GroupImporter implements Importer
{
    /** The `groups` columns the import owns. */
    public const OWNED = ['name', 'parent_id', 'lifecycle_state'];

    /** The `legacy_keys` sources: the two Legacy tables, and the sections the import makes itself. */
    public const COMMITTEE = 'Committee';

    public const SUB_COMMITTEE = 'subCommittee';

    public const SECTION = 'section';

    /**
     * The committees that take donors (#1206, ADR-0038 §16): the seven with donation columns in
     * Legacy, Les Amis included though it sits under Programs. Unlike the other v2 columns, every
     * run turns it on for them, so Groups from an earlier import get it too. It is never turned
     * off, so a v2 choice on any other Group stands.
     */
    public const TAKES_DONORS = ['bw', 'fcc', 'fes', 'fop', 'fsa', 'ftc', 'famis'];

    private TableSync $groups;

    public function import(Run $run): void
    {
        $this->groups = $run->sync(Group::class, self::OWNED, parentColumn: 'parent_id');

        $committees = $run->legacy->rows($run->legacy->table(self::COMMITTEE)->orderBy('ID'))
            ->keyBy(fn (object $row) => self::symbol($row->symbol))
            ->except(GroupMap::SKIPPED)
            ->all();

        $root = $committees[GroupMap::ROOT]
            ?? throw new RuntimeException('Legacy has no "Members" committee, which is the DMV root.');
        unset($committees[GroupMap::ROOT]);

        $rootId = $this->put(self::COMMITTEE, $root->ID, self::name($root), null, true, Group::ROOT_SLUG, $this->newGroup(Kind::StandingCommittee));

        $sections = [];
        foreach (GroupMap::SECTIONS as $slug => $section) {
            $sections[$slug] = $this->put(self::SECTION, $slug, $section['name'], $rootId, true, $slug, $this->newGroup(Kind::Container, [
                'display_order' => $section['display_order'],
            ]));
        }

        $slugs = [GroupMap::ROOT => null];
        $takesDonors = [];
        foreach ($committees as $symbol => $row) {
            $map = GroupMap::COMMITTEES[$symbol] ?? null;

            if ($map === null) {
                $run->warn('groups', "Committee \"{$row->symbol}\" (ID {$row->ID}) is not in the Group map: imported under the root as a standing committee.");
                $map = ['slug' => Str::slug(self::name($row)) ?: $symbol, 'kind' => Kind::StandingCommittee, 'section' => null];
            }

            $slugs[$symbol] = $map['slug'];
            $parentId = $map['section'] === null ? $rootId : $sections[$map['section']];

            $id = $this->put(self::COMMITTEE, $row->ID, self::name($row), $parentId, (int) $row->Active === 1, $map['slug'], $this->newGroup($map['kind'], [
                'display_order' => $map['display_order'] ?? (int) $row->DisplayOrder,
                'description' => self::about($row->aboutUs),
                'has_scheduling' => (int) $row->HasSchedule === 1,
                // ADR-0039 §1: Objects are on for Gallery Interpreters only, as v2's seed has it.
                'has_objects' => $symbol === 'gi',
                // ADR-0032 §2, ADR-0033 §4: Docents and GDR take Bookings and keep tour qualifications.
                'has_bookings' => in_array($symbol, TourImporter::GROUPS, true),
                'has_vetting' => in_array($symbol, TourImporter::GROUPS, true),
                'takes_donors' => in_array($symbol, self::TAKES_DONORS, true),
                // ADR-0026 §1, §2, §7: a GI writes their own Shift in 45-minute units, each credited as an hour.
                ...($symbol === 'gi' ? ['self_serve_shifts' => true, 'self_serve_unit_minutes' => 45, 'hours_multiplier' => '1.333'] : []),
            ]));

            if (in_array($symbol, self::TAKES_DONORS, true)) {
                $takesDonors[] = $id;
            }
        }

        Group::whereKey($takesDonors)->where('takes_donors', false)->update(['takes_donors' => true]);

        // The root's own sub-committees are the org's standing committees: the Governance section.
        $parents = [GroupMap::ROOT => $sections[GroupMap::GOVERNANCE]] + self::committeeIds($run);

        // Live sub-committees first, so a live one takes the plain slug before a dead namesake.
        $subCommittees = $run->legacy->rows($run->legacy->table(self::SUB_COMMITTEE)->orderByDesc('Active')->orderBy('ID'));

        foreach ($subCommittees as $row) {
            $symbol = self::symbol($row->committee);
            $name = trim($row->Name);

            if (! isset($parents[$symbol])) {
                $run->warn('groups', "Sub-committee \"{$name}\" (ID {$row->ID}) names the committee \"{$row->committee}\", which Legacy does not have: not imported.");

                continue;
            }

            $slug = implode('-', array_filter([$slugs[$symbol], Str::slug($name) ?: (string) $row->ID]));

            $this->put(self::SUB_COMMITTEE, $row->ID, $name, $parents[$symbol], (int) $row->Active === 1, $slug, $this->newGroup(GroupMap::subGroupKind($symbol), [
                'description' => self::about($row->aboutUs) ?? self::about((string) $row->Description),
            ]));
        }
    }

    /**
     * The v2 Group of each Legacy committee this run imported, by lowercase symbol: `docent`
     * gives the Docents Group and `members` the DMV root. For the importers whose rows name a
     * committee by its symbol (memberships, hours, documents).
     *
     * @return array<string, int>
     */
    public static function committeeIds(Run $run): array
    {
        $ids = [];

        foreach ($run->legacy->rows($run->legacy->table(self::COMMITTEE)->select(['ID', 'symbol'])) as $row) {
            $id = $run->idOf(Group::class, self::COMMITTEE, $row->ID);

            if ($id !== null) {
                $ids[self::symbol($row->symbol)] = $id;
            }
        }

        return $ids;
    }

    /**
     * Write one Group. A Legacy row with no key yet takes over the Group v2 already has under
     * its slug, if that Group is not an import itself; otherwise it becomes a new Group.
     *
     * @param  array<string, mixed>  $onInsert
     */
    private function put(string $source, int|string $key, string $name, ?int $parentId, bool $active, string $slug, array $onInsert): int
    {
        $owned = [
            'name' => $name,
            'parent_id' => $parentId,
            'lifecycle_state' => $active ? LifecycleState::Active : LifecycleState::Archived,
        ];

        if ($this->groups->has($source, $key)) {
            return $this->groups->put($source, $key, $owned);
        }

        $existing = Group::where('slug', $slug)->value('id');

        if ($existing !== null && ! $this->groups->isKeyed($existing)) {
            return $this->groups->adopt($source, $key, $existing, $owned);
        }

        return $this->groups->put($source, $key, $owned, ['slug' => $existing === null ? $slug : "{$slug}-{$key}"] + $onInsert);
    }

    /**
     * The v2-owned columns of a new Group of that Kind. Every Legacy committee has meetings and
     * a document library; a Container has nothing.
     *
     * @param  array<string, mixed>  $columns
     * @return array<string, mixed>
     */
    private function newGroup(Kind $kind, array $columns = []): array
    {
        return $columns + [
            'kind' => $kind,
            'listing_visibility' => $kind === Kind::WorkingGroup ? ListingVisibility::Group : ListingVisibility::Public,
            'has_meetings' => $kind !== Kind::Container,
            'has_documents' => $kind !== Kind::Container,
        ];
    }

    /** A committee symbol as the maps key it. Legacy compares symbols without regard to case. */
    private static function symbol(string $symbol): string
    {
        return strtolower(trim($symbol));
    }

    /** A committee's name: the long name, which spells out what the short one abbreviates. */
    private static function name(object $committee): string
    {
        return trim($committee->LongName) ?: trim($committee->Name) ?: $committee->symbol;
    }

    /** Legacy's "About us" text as a new Group's About text, or null when there is none. */
    private static function about(string $text): ?string
    {
        return trim($text) === '' ? null : trim($text);
    }
}
