<?php

namespace App\Support\Posts;

use App\Enums\Kind;
use App\Enums\PostAudience;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Post;
use App\Policies\PostPolicy;
use App\Support\Communications\FlashMessageSection;

/**
 * The Audiences a Member may post to on News (ADR-0040): the options for the composer's
 * Audience picker. All Members first when the Member may post there, then each Group by name.
 * Every option is re-asked of {@see PostPolicy::create()} (super-tier and the read-only rule
 * through `Gate::before`), so the list never offers an Audience the store would refuse.
 *
 * Each option is a {@see PostAudienceOption}.
 */
final class PostAudiences
{
    /**
     * Whether a Group has a Whole Group to post to: every Group but the root (its roster is
     * derived, never stored) and a Container (a grouping, not a Group with members).
     */
    public static function takesPosts(Group $group): bool
    {
        return ! $group->isRoot() && $group->kind !== Kind::Container;
    }

    /**
     * @return list<array{key: string, audience: string, group_id: int|null, label: string}>
     */
    public static function postableBy(Member $member): array
    {
        $options = [];

        if ($member->can('create', [Post::class, null])) {
            $options[] = PostAudienceOption::of(PostAudience::AllMembers);
        }

        foreach (self::candidateGroups($member) as $group) {
            if ($member->can('create', [Post::class, $group])) {
                $options[] = PostAudienceOption::of($group);
            }
        }

        return $options;
    }

    /**
     * The Groups worth asking about, by label (so a sub-team sits under its program): every active Group that takes Posts for the
     * super-tier (whom `Gate::before` grants everything), otherwise the active Groups where the
     * Member holds a role. Flash Messages ask the same Groups ({@see FlashMessageSection}).
     *
     * @return iterable<Group>
     */
    public static function candidateGroups(Member $member): iterable
    {
        if ($member->isAllDmv()) {
            return Group::query()->active()
                ->with('parent')
                ->get()
                ->filter(fn (Group $group): bool => self::takesPosts($group))
                ->sortBy(fn (Group $group): string => PostAudienceOption::groupLabel($group), SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
        }

        $member->loadMissing(['memberships.roles', 'memberships.group.parent']);

        return $member->memberships
            ->filter(fn (GroupMember $membership): bool => $membership->roles->isNotEmpty() && $membership->group->isActive())
            ->map(fn (GroupMember $membership): Group => $membership->group)
            ->sortBy(fn (Group $group): string => PostAudienceOption::groupLabel($group), SORT_NATURAL | SORT_FLAG_CASE)
            ->values();
    }
}
