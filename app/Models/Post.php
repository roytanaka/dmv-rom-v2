<?php

namespace App\Models;

use App\Enums\MembershipStatus;
use App\Enums\PostAudience;
use App\Policies\PostPolicy;
use App\Support\Mail\HtmlSanitizer;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * A News **Post** (ADR-0040, spec #980): a message a Member publishes for one Audience, All
 * Members or one Group's Whole Group. Signed by its author, and by its Group too when it goes
 * to a Group. `title` / `body` are as-authored content (ADR-0004); `body` is HTML stored
 * sanitised like a Broadcast body ({@see HtmlSanitizer}).
 *
 * Who may post, edit, delete and read lives in {@see PostPolicy}; the feed's read query is
 * {@see scopeReadableBy()}, which mirrors the policy's `view`.
 */
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory;

    /**
     * Authority is never client-asserted: the author, Audience and Group are set by the
     * controller from the gated request and are not edited afterwards.
     *
     * @var list<string>
     */
    protected $fillable = [
        'author_id',
        'audience',
        'group_id',
        'title',
        'body',
        'pinned',
        'edited_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => PostAudience::class,
            'pinned' => 'boolean',
            'edited_at' => 'datetime',
        ];
    }

    /**
     * The Member who wrote the Post; null for a Legacy News item that named nobody (#1128), which
     * is signed as the DMV.
     *
     * @return BelongsTo<Member, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'author_id');
    }

    /**
     * The Group a Group Post goes to; null for an All Members Post.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /** Whether this Post goes to All Members. */
    public function isForAllMembers(): bool
    {
        return $this->audience === PostAudience::AllMembers;
    }

    /**
     * Make this the Audience's one **Pinned Post**: the previous pin in the same Audience (All
     * Members, or this Post's Group) is unpinned. Pins in other Audiences are untouched.
     */
    public function pin(): void
    {
        DB::transaction(function () {
            self::query()
                ->where('pinned', true)
                ->whereKeyNot($this->getKey())
                ->where('audience', $this->audience)
                ->when(! $this->isForAllMembers(), fn (Builder $query) => $query->where('group_id', $this->group_id))
                ->update(['pinned' => false]);

            $this->update(['pinned' => true]);
        });
    }

    /**
     * Limit the query to the Posts a Member reads on News: every All Members Post and the Posts
     * to each Group where the Member's membership has not departed ({@see self::readableGroupIds()}).
     * The query twin of {@see PostPolicy::view()}.
     *
     * @param  Builder<Post>  $query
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
     * The ids of the Groups whose Posts a Member reads: those where their membership has not
     * departed (on leave and inactive included, {@see MembershipStatus::readsGroupPosts()}). A
     * subquery for `whereIn`.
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
