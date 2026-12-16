<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Group;
use App\Models\HandlingObject;
use App\Models\Member;

/**
 * Authorization for a Group's Objects (#1059, ADR-0039 §1, §3) — the spec's ObjectPolicy, named
 * after {@see HandlingObject} so Laravel discovers it. Reached on a Group, so callers pass the class
 * name: `can('view', [HandlingObject::class, $group])`. The capability guard matters: the Chair
 * implies the Scheduler, and without it would get Object powers on a Group that keeps no Objects.
 * The super-tier short-circuit lives in `Gate::before` and is never re-checked here.
 */
class HandlingObjectPolicy
{
    /**
     * Read the Group's Objects tab: current Members of the Group only (a standing that counts as
     * belonging, the Tours page's test). A non-member gets the join notice (ADR-0037 §2).
     */
    public function view(Member $actor, Group $group): bool
    {
        return $group->has_objects
            && ($actor->membershipIn($group)?->status->countsAsBelonging() ?? false);
    }

    /**
     * Add, rename, comment on and change the status of the Group's Objects: its Scheduler or
     * Chair (Chair-implication folded in by {@see Member::canActAs()}).
     */
    public function manage(Member $actor, Group $group): bool
    {
        return $group->has_objects
            && $actor->canActAs(Role::Scheduler, $group);
    }
}
