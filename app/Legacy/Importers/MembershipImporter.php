<?php

namespace App\Legacy\Importers;

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Legacy\DateText;
use App\Legacy\Importer;
use App\Legacy\Maps\MembershipMap;
use App\Legacy\Run;
use App\Legacy\TableSync;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use Illuminate\Support\Collection;

/**
 * Memberships and roles (spec #1114, #1124): each committee's roster table, and
 * `subCommitteeMember` for the sub-committees, become `group_member` rows with their roles.
 * After {@see GroupImporter} and {@see MemberImporter}.
 *
 * - **One membership per Member and Group.** Legacy holds a Member twice in one roster now and
 *   then (a Resigned row and a later Full one). The rows fold into one: the present rows win
 *   over the departed ones, and of those the newest (highest ID) gives the standing.
 * - **Admin access rows are skipped** with their roles ({@see MembershipMap::ADMIN}, #1224).
 * - **A position account's seat is its officeholder's** ({@see Run::holderOf()}, #1224), folded
 *   with any seat they hold in their own name.
 * - **Standing** from `StatusID` ({@see MembershipMap::status()}). LOA dates only for a Member
 *   on leave: on a Resigned or Deceased row Legacy's `LOA` holds the day they left, and v2
 *   keeps leave dates on leave only.
 * - **Position** is the `<symbol>Exec` positions on the Member's roster rows, or the
 *   `subCommitteeMember` Position, joined with "; ". A ";"-separated part that only says the
 *   person is a member ("Member", "Membres", "member.") is dropped ({@see self::positionParts()},
 *   #1253): Legacy types it for an ordinary sub-committee member, and in v2 any Position lists
 *   its holder under Leadership. Nothing left is no Position. **Position orders** hold each
 *   position's place in Legacy's `<symbol>Exec` list, in the same order, for the Leadership
 *   card (#1238); a dropped part drops its order, and a sub-committee has none.
 * - **Roles** from the role bits ({@see MembershipMap::ROLE_BITS}). A Resigned or Deceased
 *   membership holds none (ADR-0011 §1). A role whose Group lacks the capability behind it is
 *   left out with one warning per Group and role: the capability is v2's to switch on.
 * - **Les Amis Francophiles follows Guides du ROM**, as Legacy writes it: a GDR Member's Les
 *   Amis standing is their GDR standing, unless Les Amis holds them as a Donor.
 *
 * The DMV root has no roster: its membership is the Member's Category (ADR-0036 §9), so the
 * Members table's role bits and `MembersExec` are not memberships.
 */
final class MembershipImporter implements Importer
{
    public const OWNED = ['group_id', 'member_id', 'status', 'position', 'position_orders', 'loa_start', 'loa_end'];

    public const ROLE_OWNED = ['group_member_id', 'role'];

    public const SUB_COMMITTEE_MEMBER = 'subCommitteeMember';

    /** The `legacy_keys` source of a role: it is a bit on a roster row, not a row. */
    public const ROLE = 'role';

    private const POSITION_LENGTH = 100;

    /** A position part that only says the person is a member, in English or French (#1253). */
    private const PLACEHOLDER_POSITION = '/^(members?|membres?)\\.?$/iu';

    private Run $run;

    private TableSync $memberships;

    private TableSync $roles;

    /** @var array<string, int> "group:member" => id of every membership v2 holds */
    private array $existingMemberships = [];

    /** @var array<string, int> "membership:role" => id of every role v2 holds */
    private array $existingRoles = [];

    /** @var Collection<int, Group> by id, for the capability check */
    private Collection $groups;

    /** @var array<string, int> "group id|role" => Members whose role the Group cannot hold */
    private array $withoutCapability = [];

    public function import(Run $run): void
    {
        $this->run = $run;
        $this->memberships = $run->sync(GroupMember::class, self::OWNED);
        $this->roles = $run->sync(GroupMemberRole::class, self::ROLE_OWNED);

        foreach (GroupMember::query()->toBase()->get(['id', 'group_id', 'member_id']) as $row) {
            $this->existingMemberships["{$row->group_id}:{$row->member_id}"] = (int) $row->id;
        }

        foreach (GroupMemberRole::query()->toBase()->get(['id', 'group_member_id', 'role']) as $row) {
            $this->existingRoles["{$row->group_member_id}:{$row->role}"] = (int) $row->id;
        }

        $this->groups = Group::query()->get(['id', 'name', 'has_scheduling', 'has_vetting', 'has_documents', 'has_bookings'])->keyBy('id');

        $this->committees();
        $this->subCommittees();
        $this->reportMissingCapabilities();
    }

    /** Every committee's roster table, Les Amis last: it follows Guides du ROM. */
    private function committees(): void
    {
        $groupIds = GroupImporter::committeeIds($this->run);
        $folded = [];

        foreach (MembershipMap::ROSTERS as $symbol => $link) {
            $folded[$symbol] = $this->roster($symbol, $link);
        }

        $folded[MembershipMap::FOLLOWER] = self::follow($folded[MembershipMap::FOLLOWER], $folded[MembershipMap::LEADER]);

        foreach ($folded as $symbol => $memberships) {
            if ($memberships === []) {
                continue;
            }

            $groupId = $groupIds[$symbol] ?? null;

            if ($groupId === null) {
                $this->run->warn('group_member', "The committee \"{$symbol}\" was not imported, so its ".count($memberships).' memberships are not.');

                continue;
            }

            foreach ($memberships as $memberId => $membership) {
                $this->put($symbol, (string) $memberId, $groupId, $memberId, $membership);
            }
        }
    }

    /**
     * One committee's roster, folded to one membership per Member.
     *
     * @return array<int, array{status: MembershipStatus, loa_start: ?string, loa_end: ?string, positions: list<string>, position_orders: list<?int>, roles: list<Role>}> by Legacy MemberID
     */
    private function roster(string $symbol, string $link): array
    {
        $positions = [];
        $orders = [];
        $rank = 0;

        // Legacy's Executive list sorts by DisplayOrder alone, and nearly every row holds 20, so
        // its order is the table's own row order (#1238). Reading it the same way, with no
        // tie-break, keeps that order for the Leadership card.
        foreach ($this->run->legacy->rows($this->run->legacy->table("{$symbol}Exec")->orderBy('DisplayOrder')) as $exec) {
            $parts = self::positionParts((string) $exec->Position);
            $rosterId = (int) $exec->{$link};

            if ($parts !== [] && $rosterId > 0) {
                // Every part of one Executive row keeps that row's place.
                foreach ($parts as $part) {
                    $positions[$rosterId][] = $part;
                    $orders[$rosterId][] = $rank;
                }

                $rank++;
            }
        }

        $rows = [];
        $orphans = [];

        foreach ($this->run->legacy->rows($this->run->legacy->table($symbol)->orderBy('ID')) as $row) {
            $row->positions = $positions[(int) $row->ID] ?? [];
            $row->position_orders = $orders[(int) $row->ID] ?? [];
            unset($positions[(int) $row->ID]);

            $this->collect($symbol, $row, $rows, $orphans);
        }

        $this->run->missingMembers('group_member', $symbol, $orphans);

        $dangling = array_sum(array_map(count(...), $positions));

        if ($dangling > 0) {
            $this->run->warn('group_member', "{$dangling} {$symbol}Exec ".($dangling === 1 ? 'position points' : 'positions point')." at {$symbol} rows Legacy does not have: left out.");
        }

        return array_map(self::fold(...), $rows);
    }

    /** `subCommitteeMember`: the sub-committees' memberships, one table for all of them. */
    private function subCommittees(): void
    {
        $groupIds = [];
        $rows = [];
        $orphans = [];
        $missingGroups = [];

        foreach ($this->run->legacy->rows($this->run->legacy->table(self::SUB_COMMITTEE_MEMBER)->orderBy('ID')) as $row) {
            $subCommitteeId = (int) $row->subCommitteeID;
            $groupIds[$subCommitteeId] ??= $this->run->idOf(Group::class, GroupImporter::SUB_COMMITTEE, $subCommitteeId);

            if ($groupIds[$subCommitteeId] === null) {
                $missingGroups[] = $subCommitteeId;

                continue;
            }

            $row->positions = self::positionParts((string) $row->Position);
            $row->position_orders = array_fill(0, count($row->positions), null);
            $rows[$subCommitteeId] ??= [];

            $this->collect(self::SUB_COMMITTEE_MEMBER, $row, $rows[$subCommitteeId], $orphans);
        }

        $this->run->missingMembers('group_member', self::SUB_COMMITTEE_MEMBER, $orphans);

        if ($missingGroups !== []) {
            $ids = array_unique($missingGroups);
            sort($ids);
            $this->run->warn('group_member', count($missingGroups).' subCommitteeMember rows point at sub-committees v2 did not import (IDs '.implode(', ', $ids).'): not imported.');
        }

        foreach ($rows as $subCommitteeId => $members) {
            foreach ($members as $memberId => $memberRows) {
                $this->put(self::SUB_COMMITTEE_MEMBER, "{$subCommitteeId}:{$memberId}", $groupIds[$subCommitteeId], $memberId, self::fold($memberRows));
            }
        }
    }

    /**
     * The parts of a Legacy position that name a post, in order (feedback #124, #1253). Legacy
     * types "Member" in `subCommitteeMember` for an ordinary member, often before a real post
     * ("Member; Webmaster"); in v2 any Position puts its holder on the Leadership card, so a
     * part that only says the person is a member is dropped. Only the whole word is dropped:
     * "Membership Chair" and "Member at large" are posts.
     *
     * @return list<string>
     */
    private static function positionParts(string $position): array
    {
        $parts = [];

        foreach (explode(';', $position) as $part) {
            $part = trim($part);

            if ($part !== '' && preg_match(self::PLACEHOLDER_POSITION, $part) !== 1) {
                $parts[] = $part;
            }
        }

        return $parts;
    }

    /**
     * Read one Legacy membership row into `$rows`, by Legacy MemberID. A row for nobody
     * (MemberID 0, a vacant seat) is skipped, and so is an Admin access row
     * ({@see MembershipMap::ADMIN}); a row for a Member Legacy no longer has is an
     * orphan; a status Legacy does not have is a warning.
     *
     * @param  array<int, list<array{id: int, status: MembershipStatus, loa_start: ?string, loa_end: ?string, positions: list<string>, position_orders: list<?int>, roles: list<Role>, seat: bool}>>  $rows
     * @param  list<int>  $orphans
     */
    private function collect(string $table, object $row, array &$rows, array &$orphans): void
    {
        $legacyMemberId = (int) $row->MemberID;

        if ($legacyMemberId === 0 || (int) $row->StatusID === MembershipMap::ADMIN) {
            return;
        }

        // A position account's seat is its officeholder's (#1224).
        $seat = $this->run->isPositionAccount($legacyMemberId);
        $legacyMemberId = $this->run->holderOf($legacyMemberId);

        if ($legacyMemberId === null) {
            return;
        }

        if (MemberImporter::memberId($this->run, $legacyMemberId) === null) {
            $orphans[] = $legacyMemberId;

            return;
        }

        $status = MembershipMap::status((int) $row->StatusID);

        if ($status === null) {
            $this->run->warn('group_member', "{$table} row {$row->ID} (Member {$legacyMemberId}) has the status {$row->StatusID} \"".trim((string) $row->Status).'", which is not known: not imported.');

            return;
        }

        $roles = [];

        foreach (MembershipMap::ROLE_BITS as $bit => $role) {
            if ((int) ($row->{$bit} ?? 0) > 0) {
                $roles[$role->value] = $role;
            }
        }

        $rows[$legacyMemberId][] = [
            'id' => (int) $row->ID,
            'status' => $status,
            'loa_start' => DateText::date((string) $row->LOA),
            'loa_end' => DateText::date((string) $row->LOAend),
            'positions' => $row->positions,
            'position_orders' => $row->position_orders,
            'roles' => array_values($roles),
            'seat' => $seat,
        ];
    }

    /**
     * One Member's rows in one Group, as one membership. The present rows win over the departed
     * ones; of those, the newest gives the standing and the leave dates, and all give their
     * positions and roles.
     *
     * @param  list<array{id: int, status: MembershipStatus, loa_start: ?string, loa_end: ?string, positions: list<string>, position_orders: list<?int>, roles: list<Role>, seat: bool}>  $rows
     * @return array{status: MembershipStatus, loa_start: ?string, loa_end: ?string, positions: list<string>, position_orders: list<?int>, roles: list<Role>}
     */
    private static function fold(array $rows): array
    {
        $present = array_filter($rows, fn (array $row) => ! $row['status']->hasDeparted());
        $rows = $present === [] ? $rows : $present;
        usort($rows, fn (array $a, array $b) => $a['id'] <=> $b['id']);
        // The officeholder's own rows give the standing over a position account's seat (#1224).
        $own = array_filter($rows, fn (array $row) => ! $row['seat']);
        $newest = end($own) ?: end($rows);

        $roles = [];

        foreach ($rows as $row) {
            foreach ($row['roles'] as $role) {
                $roles[$role->value] = $role;
            }
        }

        // Each position keeps its own place in the Legacy list; a repeated one keeps its first.
        $positions = [];
        $orders = [];

        foreach ($rows as $row) {
            foreach ($row['positions'] as $index => $position) {
                if (! in_array($position, $positions, true)) {
                    $positions[] = $position;
                    $orders[] = $row['position_orders'][$index] ?? null;
                }
            }
        }

        return [
            'status' => $newest['status'],
            'loa_start' => $newest['loa_start'],
            'loa_end' => $newest['loa_end'],
            'positions' => $positions,
            'position_orders' => $orders,
            'roles' => array_values($roles),
        ];
    }

    /**
     * Les Amis' memberships with Guides du ROM's standing laid over them. Legacy's GDR roster
     * writes each change into Les Amis' too (a Resigned GDR member becomes a Resigned friend),
     * and Les Amis' own Secretary only adds Donors. So a GDR Member's Les Amis standing is their
     * GDR one, the Les Amis row's own positions and roles kept, and a Donor stays a Donor.
     *
     * @param  array<int, array{status: MembershipStatus, loa_start: ?string, loa_end: ?string, positions: list<string>, position_orders: list<?int>, roles: list<Role>}>  $follower
     * @param  array<int, array{status: MembershipStatus, loa_start: ?string, loa_end: ?string, positions: list<string>, position_orders: list<?int>, roles: list<Role>}>  $leader
     * @return array<int, array{status: MembershipStatus, loa_start: ?string, loa_end: ?string, positions: list<string>, position_orders: list<?int>, roles: list<Role>}>
     */
    private static function follow(array $follower, array $leader): array
    {
        foreach ($leader as $memberId => $membership) {
            $own = $follower[$memberId] ?? ['positions' => [], 'position_orders' => [], 'roles' => []];

            if (($own['status'] ?? null) === MembershipStatus::Donor) {
                continue;
            }

            $follower[$memberId] = [
                'status' => $membership['status'],
                'loa_start' => $membership['loa_start'],
                'loa_end' => $membership['loa_end'],
                'positions' => $own['positions'],
                'position_orders' => $own['position_orders'],
                'roles' => $own['roles'],
            ];
        }

        ksort($follower);

        return $follower;
    }

    /**
     * Write one membership and its roles.
     *
     * @param  array{status: MembershipStatus, loa_start: ?string, loa_end: ?string, positions: list<string>, position_orders: list<?int>, roles: list<Role>}  $membership
     */
    private function put(string $source, string $key, int $groupId, int $legacyMemberId, array $membership): void
    {
        $memberId = (int) MemberImporter::memberId($this->run, $legacyMemberId);
        $onLeave = $membership['status'] === MembershipStatus::Loa;

        $owned = [
            'group_id' => $groupId,
            'member_id' => $memberId,
            'status' => $membership['status'],
            'position' => $this->position($source, $key, $membership['positions']),
            'position_orders' => array_filter($membership['position_orders'], fn (?int $order) => $order !== null) === [] ? null : $membership['position_orders'],
            'loa_start' => $onLeave ? $membership['loa_start'] : null,
            'loa_end' => $onLeave ? $membership['loa_end'] : null,
        ];

        // v2 allows one membership per Member and Group, so one made in v2 is taken over.
        $existing = $this->existingMemberships["{$groupId}:{$memberId}"] ?? null;

        $id = $existing !== null && ! $this->memberships->has($source, $key) && ! $this->memberships->isKeyed($existing)
            ? $this->memberships->adopt($source, $key, $existing, $owned)
            : $this->memberships->put($source, $key, $owned);

        // A departed membership holds no role (ADR-0011 §1).
        if ($membership['status']->hasDeparted()) {
            return;
        }

        foreach ($membership['roles'] as $role) {
            $capability = $role->requiredCapability();

            if ($capability !== null && ! $this->groups[$groupId]->{$capability}) {
                $this->withoutCapability["{$groupId}|{$role->value}"] = ($this->withoutCapability["{$groupId}|{$role->value}"] ?? 0) + 1;

                continue;
            }

            $roleKey = "{$source}:{$key}:{$role->value}";
            $roleOwned = ['group_member_id' => $id, 'role' => $role];
            $existingRole = $this->existingRoles["{$id}:{$role->value}"] ?? null;

            if ($existingRole !== null && ! $this->roles->has(self::ROLE, $roleKey) && ! $this->roles->isKeyed($existingRole)) {
                $this->roles->adopt(self::ROLE, $roleKey, $existingRole, $roleOwned);
            } else {
                $this->roles->put(self::ROLE, $roleKey, $roleOwned);
            }
        }
    }

    /**
     * The positions as one text, or null for none. v2 holds 100 characters: a longer text is
     * cut, with a warning.
     *
     * @param  list<string>  $positions
     */
    private function position(string $source, string $key, array $positions): ?string
    {
        $position = implode('; ', $positions);

        if (mb_strlen($position) > self::POSITION_LENGTH) {
            $this->run->warn('group_member', "{$source} {$key}: the position \"{$position}\" is longer than ".self::POSITION_LENGTH.' characters: cut.');
            $position = rtrim(mb_substr($position, 0, self::POSITION_LENGTH));
        }

        return $position === '' ? null : $position;
    }

    /** One warning per Group and role whose capability the Group does not have. */
    private function reportMissingCapabilities(): void
    {
        foreach ($this->withoutCapability as $groupRole => $members) {
            [$groupId, $value] = explode('|', $groupRole);
            $role = Role::from($value);
            $group = $this->groups[(int) $groupId];

            $this->run->warn('group_member_role', "{$members} ".($members === 1 ? 'Member holds' : 'Members hold')." the {$role->name} role in \"{$group->name}\" in Legacy, but the Group does not have the {$role->requiredCapability()} capability: not imported.");
        }
    }
}
