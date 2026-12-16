<?php

namespace App\Support\Objects;

use App\Models\Favourite;
use App\Models\Group;
use App\Models\Member;

/**
 * The Objects tab's Favourites view (#1062, ADR-0039 §3, §8): every Favourite in the Group in one
 * table, sorted by Object as legacy's Favourites page was, with the viewer's like and edit state.
 * Built by the Group page past the tab's members-only gate. Favourites on Archived Objects are
 * left out (they come back on Restore); those on Unavailable Objects stay.
 */
class FavouritePayloads
{
    /**
     * The view switch (`?view=favourites`) and the table.
     *
     * @return array{view: 'objects'|'favourites', list: list<array{id: int, objectId: int, object: string, why: string, poster: string, likes: int, mine: bool, liked: bool, canRemove: bool}>}
     */
    public static function tab(Group $group, Member $viewer, ?string $view): array
    {
        $favourites = Favourite::query()
            ->whereHas('object', fn ($query) => $query->where('group_id', $group->id)->listed())
            ->with(['object:id,name', 'member:id,first_name,last_name'])
            ->withCount('likers')
            ->withExists(['likers as liked_by_viewer' => fn ($query) => $query->whereKey($viewer->id)])
            ->get()
            // The policy reads each Favourite's Group; it is this one, already in hand.
            ->each(fn (Favourite $favourite) => $favourite->object->setRelation('group', $group))
            ->sortBy(fn (Favourite $favourite): array => [mb_strtolower($favourite->object->name), $favourite->id])
            ->values();

        return [
            'view' => $view === 'favourites' ? 'favourites' : 'objects',
            'list' => $favourites->map(fn (Favourite $favourite): array => [
                'id' => $favourite->id,
                'objectId' => $favourite->object_id,
                'object' => $favourite->object->name,
                'why' => $favourite->why,
                'poster' => $favourite->member->fullName(),
                'likes' => $favourite->likers_count,
                'mine' => $favourite->member_id === $viewer->id,
                'liked' => (bool) $favourite->liked_by_viewer,
                // A UI hint, answered by the policy the removal itself is checked against.
                'canRemove' => $viewer->can('delete', $favourite),
            ])->all(),
        ];
    }

    /**
     * The payload on every other section, and behind the join notice.
     *
     * @return array{view: 'objects', list: list<never>}
     */
    public static function empty(): array
    {
        return ['view' => 'objects', 'list' => []];
    }
}
