<?php

namespace App\Support\Posts;

use App\Enums\MembershipStatus;
use App\Enums\PostAudience;
use App\Models\Group;
use App\Models\Member;
use App\Models\Post;
use Illuminate\Database\Eloquent\Builder;

/**
 * The News feed query (spec #980, ticket #984): the Posts a Member reads, optionally narrowed
 * by a filter, newest first, author and Group eager-loaded. The read rule itself is
 * {@see Post::scopeReadableBy()}, so a filter only ever narrows it; the one exception is
 * super-tier on a single Group, to moderate it ({@see self::query()}).
 *
 * A filter is null (everything the viewer reads), {@see PostAudience::AllMembers} (All Members
 * Posts only) or a Group (that Group's Posts only), as on the feed's chips
 * ({@see FeedFilterOptions}).
 */
final class PostFeed
{
    /**
     * The viewer's readable Posts under the filter, newest first.
     *
     * Super-tier filtered to one Group reads all of that Group's Posts, member or not, so they
     * can moderate it from the Group's page (#1021, ADR-0040). `PostPolicy::view` agrees through
     * the super-tier `Gate::before`. Unfiltered, or filtered to All Members, super-tier reads by
     * membership like everyone else, so another Group's News never lands in their feed.
     *
     * @return Builder<Post>
     */
    public static function query(Member $viewer, Group|PostAudience|null $filter = null): Builder
    {
        $readsWholeGroup = $filter instanceof Group && $viewer->isAllDmv();

        return Post::query()
            ->unless($readsWholeGroup, fn (Builder $query) => $query->readableBy($viewer))
            ->when($filter instanceof Group, fn (Builder $query) => $query
                ->where('audience', PostAudience::Group)
                ->where('group_id', $filter->id))
            ->when($filter instanceof PostAudience, fn (Builder $query) => $query
                ->where('audience', $filter))
            ->with(['author', 'group.parent'])
            ->latest()
            ->latest('id');
    }

    /**
     * The viewer's readable Pinned Posts under the same filter as {@see self::query()}: the All
     * Members pin first, then the pins of the viewer's Groups by Group name (ticket #985).
     *
     * @return list<Post>
     */
    public static function pinned(Member $viewer, Group|PostAudience|null $filter = null): array
    {
        return self::query($viewer, $filter)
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
     * ({@see MembershipStatus::readsGroupPosts()}) and that have at least one Post, by label ({@see PostAudienceOption::groupLabel()}).
     *
     * @return list<Group>
     */
    public static function filterGroups(Member $viewer): array
    {
        return Group::query()
            ->whereIn('id', Post::readableGroupIds($viewer))
            ->whereHas('posts')
            ->with('parent')
            ->get()
            ->sortBy(fn (Group $group): string => PostAudienceOption::groupLabel($group), SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
