<?php

namespace App\Models;

use App\Enums\PostAudience;
use App\Policies\FlashMessagePolicy;
use App\Support\Mail\HtmlSanitizer;
use App\Support\OrgTime;
use Database\Factories\FlashMessageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A **Flash Message** (ADR-0043 §3–§5, spec #1158): a notice that pops up on the first page of a
 * visit for its Audience, All Members or one Group's Whole Group (the same two as a Post), until
 * its end date passes, it is ended, or the reader hides it. `body` is as-authored rich text,
 * stored sanitised ({@see HtmlSanitizer}, which drops images).
 *
 * Who may write, edit and end one lives in {@see FlashMessagePolicy}.
 */
class FlashMessage extends Model
{
    /** @use HasFactory<FlashMessageFactory> */
    use HasFactory;

    /**
     * The author, Audience and Group are set by the controller from the gated request and are
     * not edited afterwards.
     *
     * @var list<string>
     */
    protected $fillable = [
        'author_id',
        'audience',
        'group_id',
        'body',
        'ends_on',
        'ended_at',
        'legacy_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'audience' => PostAudience::class,
            'ends_on' => 'date',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * The Member who wrote it; null only for an imported Legacy message (#1136).
     *
     * @return BelongsTo<Member, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Member::class, 'author_id');
    }

    /**
     * The Group a Group message goes to; null for All Members.
     *
     * @return BelongsTo<Group, $this>
     */
    public function group(): BelongsTo
    {
        return $this->belongsTo(Group::class);
    }

    /**
     * The Members who chose Don't show again. An edit leaves these rows alone (ADR-0043 §5).
     *
     * @return BelongsToMany<Member, $this>
     */
    public function hiddenBy(): BelongsToMany
    {
        return $this->belongsToMany(Member::class, 'flash_message_hidden')->withPivot('created_at');
    }

    /**
     * Live: not ended, and its end date is today or later on the org clock.
     *
     * @param  Builder<FlashMessage>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('ended_at')->whereDate('ends_on', '>=', OrgTime::today()->toDateString());
    }

    /**
     * Those that pop up for a reader: All Members ones, and those to a Group where the reader's
     * membership has not departed (the Post read rule, {@see Post::readableGroupIds()}), less
     * those the reader hid. Liveness is {@see self::scopeLive()}.
     *
     * @param  Builder<FlashMessage>  $query
     */
    public function scopeShownTo(Builder $query, Member $reader): void
    {
        $query
            ->where(fn (Builder $query) => $query
                ->where('audience', PostAudience::AllMembers)
                ->orWhere(fn (Builder $query) => $query
                    ->where('audience', PostAudience::Group)
                    ->whereIn('group_id', Post::readableGroupIds($reader))))
            ->whereDoesntHave('hiddenBy', fn (Builder $query) => $query->whereKey($reader->id));
    }
}
