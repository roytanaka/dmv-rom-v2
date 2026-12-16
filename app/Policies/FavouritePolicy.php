<?php

namespace App\Policies;

use App\Models\Favourite;
use App\Models\Group;
use App\Models\HandlingObject;
use App\Models\Member;

/**
 * Authorization for Favourites (#1062, ADR-0039 §8, §11). Legacy only hid the buttons; v2 checks
 * on the server. Posting and liking ride on reading the Objects tab ({@see HandlingObjectPolicy::view()}).
 * The poster changes or removes their own Favourite; an Object manager removes any. The super-tier
 * short-circuit lives in `Gate::before` and is never re-checked here.
 */
class FavouritePolicy
{
    /**
     * Post a Favourite on one of the Group's Objects: any Member who reads the Objects tab.
     */
    public function create(Member $actor, Group $group): bool
    {
        return $actor->can('view', [HandlingObject::class, $group]);
    }

    /**
     * Like a Favourite: a Member of its Group, and not the poster (whose like came with posting).
     * A second like is refused by the request's validation, not here.
     */
    public function like(Member $actor, Favourite $favourite): bool
    {
        return $favourite->member_id !== $actor->id
            && $actor->can('view', [HandlingObject::class, $favourite->object->group]);
    }

    /**
     * Change the note: the poster, while still a Member of the Group.
     */
    public function update(Member $actor, Favourite $favourite): bool
    {
        return $favourite->member_id === $actor->id
            && $actor->can('view', [HandlingObject::class, $favourite->object->group]);
    }

    /**
     * Remove it: the poster, or a manager of the Group's Objects (the moderator, ADR-0039 §11).
     */
    public function delete(Member $actor, Favourite $favourite): bool
    {
        return $this->update($actor, $favourite)
            || $actor->can('manage', [HandlingObject::class, $favourite->object->group]);
    }
}
