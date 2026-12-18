<?php

namespace App\Policies;

use App\Enums\PostAudience;
use App\Models\FlashMessage;
use App\Models\Group;
use App\Models\Member;
use App\Models\Post;
use App\Support\Posts\PostAudiences;

/**
 * Authorization for writing Flash Messages (ADR-0043 §3–§4). All Members needs an **org-wide
 * sender** ({@see Member::isOrgWideSender()}); a Group needs an **Officer** of that Group who is
 * also an org-wide sender, so a Secretary or Scheduler with no org-wide sending cannot write one,
 * as in the Legacy app. Anyone who may send to a message's Audience may edit or end it.
 *
 * The super-tier short-circuit and the read-only rule for an inactive Group run in the single
 * `Gate::before` (AppServiceProvider).
 */
class FlashMessagePolicy
{
    /** Who may send to an Audience: `null` is All Members, a Group is its Whole Group. */
    public function create(Member $actor, ?Group $group = null): bool
    {
        if (! $actor->isOrgWideSender()) {
            return false;
        }

        return $group === null || (PostAudiences::takesPosts($group) && $actor->isOfficerOf($group));
    }

    /** Who may edit a message: anyone who may send to its Audience. */
    public function update(Member $actor, FlashMessage $message): bool
    {
        return $this->create($actor, $message->group);
    }

    /**
     * Who may hide a message for themselves (Don't show again, #1162): its readers. All Members is
     * any Current Member; a Group is its members who have not departed (the Post read rule).
     */
    public function hide(Member $actor, FlashMessage $message): bool
    {
        if (! $actor->isCurrent()) {
            return false;
        }

        return $message->audience === PostAudience::AllMembers
            || Post::readableGroupIds($actor)->where('group_id', $message->group_id)->exists();
    }

    /** Who may end a message now: the same as edit. */
    public function end(Member $actor, FlashMessage $message): bool
    {
        return $this->create($actor, $message->group);
    }
}
