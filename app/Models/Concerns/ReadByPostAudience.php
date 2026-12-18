<?php

namespace App\Models\Concerns;

use App\Enums\MembershipStatus;
use App\Enums\PostAudience;
use App\Models\GroupMember;
use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;

/**
 * The read rule of a model addressed to a Post Audience (`audience` + `group_id`, ADR-0040): a
 * News Post and a Flash Message (ADR-0043 §5). Every All Members row, and the rows to each Group
 * where the reader's membership has not departed (on leave and inactive included,
 * {@see MembershipStatus::readsGroupPosts()}).
 */
trait ReadByPostAudience
{
    /**
     * Limit the query to the rows a Member reads.
     *
     * @param  Builder<static>  $query
     */
    public function scopeReadableBy(Builder $query, Member $viewer): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('audience', PostAudience::AllMembers)
            ->orWhere(fn (Builder $query) => $query
                ->where('audience', PostAudience::Group)
                ->whereIn('group_id', self::readableGroupIds($viewer))));
    }

    /**
     * The ids of the Groups whose rows a Member reads. A subquery for `whereIn`.
     *
     * @return Builder<GroupMember>
     */
    public static function readableGroupIds(Member $viewer): Builder
    {
        return GroupMember::query()
            ->select('group_id')
            ->where('member_id', $viewer->getKey())
            ->whereIn('status', MembershipStatus::groupPostReaderValues());
    }
}
