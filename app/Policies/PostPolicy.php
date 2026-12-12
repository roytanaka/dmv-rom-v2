<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Group;
use App\Models\Member;
use App\Models\Post;
use App\Support\Posts\PostAudiences;

/**
 * Authorization for News Posts (ADR-0040, spec #980). Who may post follows the people who
 * already speak for each Audience: an **org-wide sender** for All Members
 * ({@see Member::isOrgWideSender()}), and an **Officer** of a Group — any role there — for that
 * Group ({@see Member::isOfficerOf()}).
 *
 * The super-tier short-circuit lives in the single `Gate::before` (AppServiceProvider), and the
 * read-only rule for an archived or expired Group runs there too, ahead of it, for every write
 * on a Group Post. Neither is re-checked here.
 */
class PostPolicy
{
    /**
     * Who may read a Post: anyone for an All Members Post; for a Group Post, every member of the
     * Group whose membership has not departed (on leave and inactive included). Its author has
     * no exception: one who has left the Group no longer reads it. The policy twin of
     * {@see Post::scopeReadableBy()}.
     */
    public function view(Member $actor, Post $post): bool
    {
        if ($post->isForAllMembers()) {
            return true;
        }

        return (bool) $actor->membershipIn($post->group)?->status->readsGroupPosts();
    }

    /**
     * Who may post to an Audience: `null` is All Members, a Group is that Group's Whole Group.
     * Only a Group that has a Whole Group to speak to takes Posts — never the root or a
     * Container ({@see PostAudiences::takesPosts()}).
     */
    public function create(Member $actor, ?Group $group = null): bool
    {
        if ($group === null) {
            return $actor->isOrgWideSender();
        }

        return PostAudiences::takesPosts($group) && $actor->isOfficerOf($group);
    }

    /**
     * Who may edit a Post: its author while they may still post to its Audience, and the Group's
     * Chair for a Group Post.
     */
    public function update(Member $actor, Post $post): bool
    {
        return $this->manages($actor, $post);
    }

    /** Who may delete a Post: the same as edit. */
    public function delete(Member $actor, Post $post): bool
    {
        return $this->manages($actor, $post);
    }

    /**
     * Who may pin or unpin a Post: anyone who may post to its Audience (spec #980, #985). Each
     * Audience keeps at most one Pinned Post ({@see Post::pin()}).
     */
    public function pin(Member $actor, Post $post): bool
    {
        return $this->create($actor, $post->group);
    }

    private function manages(Member $actor, Post $post): bool
    {
        if ($actor->getKey() === $post->author_id && $this->create($actor, $post->group)) {
            return true;
        }

        return $post->group !== null && $actor->holdsRole(Role::Chair, $post->group);
    }
}
