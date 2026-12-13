<?php

namespace App\Personas;

use App\Models\GroupMember;
use App\Models\Member;
use Illuminate\Support\Collection;

/**
 * How a Persona's live memberships have moved away from its catalogue placements since the
 * last reseed (dev switcher only). The catalogue descriptor ("Chair · Docents") is fixed, but
 * testers change the seeded data between deploys: resigning the Docents Chair left the
 * switcher still calling him "Chair · Docents". This reads each catalogued placement back
 * from the database and names what changed, so the picker says
 * "Chair · Docents (now: Resigned in Docents)".
 *
 * Only catalogued placements are compared: a Group a tester added the Persona to is not
 * drift from what the label claims. Wording is dev-only English, like the picker headings.
 */
final class PersonaDrift
{
    /**
     * The descriptor for each Persona, with what changed since the reseed appended, keyed by
     * email. One query for every Persona's catalogued memberships.
     *
     * @param  list<Persona>  $personas
     * @return array<string, string>
     */
    public static function descriptors(array $personas): array
    {
        $memberships = self::memberships($personas);

        $descriptors = [];
        foreach ($personas as $persona) {
            $changes = self::changes($persona, $memberships->get($persona->email, collect()));
            $descriptors[$persona->email] = $changes === []
                ? $persona->descriptor
                : trim($persona->descriptor.' (now: '.implode('; ', $changes).')');
        }

        return $descriptors;
    }

    /**
     * What changed for one Persona, one phrase per placement that moved.
     *
     * @param  Collection<string, GroupMember>  $byGroupSlug
     * @return list<string>
     */
    private static function changes(Persona $persona, Collection $byGroupSlug): array
    {
        $changes = [];
        foreach ($persona->placements as $placement) {
            $membership = $byGroupSlug->get($placement->groupSlug);
            if ($membership === null) {
                // Missing outright: removed, or the Persona was never seeded here.
                $changes[] = 'not in '.self::groupName($placement->groupSlug, null);

                continue;
            }

            $group = self::groupName($placement->groupSlug, $membership);
            if ($membership->status !== $placement->status) {
                $changes[] = __('group.standing.'.$membership->status->value, [], 'en').' in '.$group;

                continue;
            }

            $live = $membership->roles->map(fn ($row) => $row->role)->all();
            foreach ($placement->roles as $role) {
                if (! in_array($role, $live, true)) {
                    $changes[] = 'no '.__('group.role.'.$role->value, [], 'en').' role in '.$group;
                }
            }
        }

        return $changes;
    }

    /**
     * Every catalogued Persona's memberships in its catalogued Groups, by email then slug.
     *
     * @param  list<Persona>  $personas
     * @return Collection<string, Collection<string, GroupMember>>
     */
    private static function memberships(array $personas): Collection
    {
        $slugs = collect($personas)
            ->flatMap(fn (Persona $persona) => array_map(fn (PersonaPlacement $p) => $p->groupSlug, $persona->placements))
            ->unique()
            ->values()
            ->all();

        $members = Member::query()
            ->whereIn('email', array_map(fn (Persona $persona) => $persona->email, $personas))
            ->pluck('email', 'id');

        return GroupMember::query()
            ->whereIn('member_id', $members->keys())
            ->whereHas('group', fn ($query) => $query->whereIn('slug', $slugs))
            ->with(['group:id,slug,name', 'roles'])
            ->get()
            ->groupBy(fn (GroupMember $membership) => $members[$membership->member_id])
            ->map(fn (Collection $rows) => $rows->keyBy(fn (GroupMember $membership) => $membership->group->slug));
    }

    private static function groupName(string $slug, ?GroupMember $membership): string
    {
        return $membership?->group->name ?? $slug;
    }
}
