<?php

namespace App\Support\Posts;

use App\Enums\Kind;
use App\Enums\PostAudience;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Post;
use App\Policies\PostPolicy;

/**
 * The Audiences a Member may post to on News (ADR-0040): the options for the composer's
 * Audience picker. All Members first when the Member may post there, then each Group by name.
 * Every option is re-asked of {@see PostPolicy::create()} (super-tier and the read-only rule
 * through `Gate::before`), so the list never offers an Audience the store would refuse.
 *
 * Each option: `key` (stable picker value: `all_members` or `group:<id>`), `audience`
 * ({@see PostAudience} value), `group_id` (null for All Members), `label`.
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
            $options[] = [
                'key' => PostAudience::AllMembers->value,
                'audience' => PostAudience::AllMembers->value,
                'group_id' => null,
                'label' => (string) __('audience.all_members'),
            ];
        }

        foreach (self::candidateGroups($member) as $group) {
            if ($member->can('create', [Post::class, $group])) {
                $options[] = [
                    'key' => 'group:'.$group->id,
                    'audience' => PostAudience::Group->value,
                    'group_id' => $group->id,
                    'label' => $group->name,
                ];
            }
        }

        return $options;
    }

    /**
     * The Groups worth asking about, by name: every active Group for the super-tier, otherwise
     * the active Groups where the Member holds a role.
     *
     * @return iterable<Group>
     */
    private static function candidateGroups(Member $member): iterable
    {
        if ($member->isAllDmv()) {
            return Group::query()->active()
                ->where('slug', '!=', Group::ROOT_SLUG)
                ->where('kind', '!=', Kind::Container->value)
                ->orderBy('name')
                ->get();
        }

        $member->loadMissing(['memberships.roles', 'memberships.group']);

        return $member->memberships
            ->filter(fn (GroupMember $membership): bool => $membership->roles->isNotEmpty() && $membership->group->isActive())
            ->map(fn (GroupMember $membership): Group => $membership->group)
            ->sortBy('name')
            ->values();
    }
}
