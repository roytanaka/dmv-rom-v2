<?php

namespace App\Support\Posts;

use App\Enums\MembershipStatus;
use App\Enums\PostAudience;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;

/**
 * The News feed query (spec #980, ticket #984): the Posts a Member reads, optionally narrowed
 * to All Members Posts or one Group's Posts, newest first, author and Group eager-loaded. The
 * read rule itself is {@see Post::scopeReadableBy()}, so a filter only ever narrows it.
 */
final class PostFeed
{
    /**
     * The viewer's readable Posts, newest first. `$group` narrows to that Group's Posts;
     * otherwise `$allMembersOnly` narrows to All Members Posts.
     *
     * @return Builder<Post>
     */
    public static function query(Member $viewer, ?Group $group = null, bool $allMembersOnly = false): Builder
    {
        return Post::query()
            ->readableBy($viewer)
            ->when($group, fn (Builder $query, Group $group) => $query
                ->where('audience', PostAudience::Group)
                ->where('group_id', $group->id))
            ->when($group === null && $allMembersOnly, fn (Builder $query) => $query
                ->where('audience', PostAudience::AllMembers))
            ->with(['author', 'group'])
            ->latest()
            ->latest('id');
    }

    /**
     * The viewer's readable Pinned Posts under the same filter as {@see self::query()}: the All
     * Members pin first, then the pins of the viewer's Groups by Group name (ticket #985).
     *
     * @return list<Post>
     */
    public static function pinned(Member $viewer, ?Group $group = null, bool $allMembersOnly = false): array
    {
        return self::query($viewer, $group, $allMembersOnly)
            ->where('pinned', true)
            ->get()
            ->sortBy([
                fn (Post $a, Post $b) => $b->isForAllMembers() <=> $a->isForAllMembers(),
                fn (Post $a, Post $b) => strcasecmp($a->group->name ?? '', $b->group->name ?? ''),
            ])
            ->values()
            ->all();
    }

    /**
     * The Groups offered as feed filters: those where the viewer's membership reads Group Posts
     * ({@see MembershipStatus::readsGroupPosts()}) and that have at least one Post, by name.
     *
     * @return list<Group>
     */
    public static function filterGroups(Member $viewer): array
    {
        return Group::query()
            ->whereIn('id', GroupMember::query()
                ->select('group_id')
                ->where('member_id', $viewer->getKey())
                ->whereIn('status', MembershipStatus::groupPostReaderValues()))
            ->whereHas('posts')
            ->orderBy('name')
            ->get()
            ->all();
    }
}
