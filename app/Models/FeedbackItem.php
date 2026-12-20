<?php

namespace App\Models;

use App\Actions\TriageFeedbackItem;
use App\Enums\FeedbackStatus;
use App\Enums\FeedbackType;
use App\Models\Scopes\FeedbackEnvironmentScope;
use App\Support\LocalizedUrl;
use Database\Factories\FeedbackItemFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Str;

/**
 * A Feedback item (ADR-0029): one thing a Tester sends from staging, local, or Beta
 * (ADR-0035 §8). It lives on the `feedback` connection, a second database that deploys never
 * reset, so it survives staging's `migrate:fresh --seed`. Beta shares that database with
 * staging: each item stores the environment that sent it, and
 * {@see FeedbackEnvironmentScope} keeps each app to its own side (#1186).
 *
 * It holds no ids into the main database (§2). The Tester, the logged-in Member, and the
 * impersonator are plain-text names, because a reseed gives every Member a new id.
 */
#[ScopedBy(FeedbackEnvironmentScope::class)]
class FeedbackItem extends Model
{
    /** @use HasFactory<FeedbackItemFactory> */
    use HasFactory;

    protected $connection = 'feedback';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tester_name',
        'type',
        'status',
        'message',
        'page_url',
        'user_agent',
        'viewport_width',
        'viewport_height',
        'route_name',
        'locale',
        'member_name',
        'member_email',
        'impersonator_name',
        'app_version',
        'feature_flags',
    ];

    /**
     * New items start as New (§7), whether or not the caller names a status.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => FeedbackStatus::New->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => FeedbackType::class,
            'status' => FeedbackStatus::class,
            'viewport_width' => 'integer',
            'viewport_height' => 'integer',
            'feature_flags' => 'array',
            'last_activity_at' => 'datetime',
            'status_changed_at' => 'datetime',
        ];
    }

    /**
     * A new item's last activity is its creation (#1033). Comments and status changes move
     * it on, in {@see TriageFeedbackItem}. It records the environment that sent it (#1186),
     * which the request cannot set: `environment` is not fillable.
     */
    protected static function booted(): void
    {
        static::creating(function (FeedbackItem $item) {
            $item->environment ??= app()->environment();
            $item->last_activity_at ??= $item->freshTimestamp();
        });
    }

    /**
     * Add a boolean `flagged` (#1036, ADR-0041): the item is Fixed, Won't fix or Duplicate,
     * and it has a comment with no Support-operator mark that is newer than its last status
     * change and has no Support-operator comment after it. So a Tester's follow-up on a closed
     * item shows without reopening it, and a status change or a Support-operator reply clears
     * it. Open items are never flagged.
     *
     * @param  Builder<self>  $query
     */
    public function scopeWithFlag(Builder $query): void
    {
        $query->withExists(['comments as flagged' => fn (Builder $comments) => $comments
            ->whereIn('feedback_items.status', array_column(FeedbackStatus::grouped(false), 'value'))
            ->where('feedback_comments.by_support_operator', false)
            ->where(fn (Builder $newer) => $newer
                ->whereNull('feedback_items.status_changed_at')
                ->orWhereColumn('feedback_comments.created_at', '>', 'feedback_items.status_changed_at'))
            ->whereNotExists(fn ($reply) => $reply
                ->from('feedback_comments as replies')
                ->whereColumn('replies.feedback_item_id', 'feedback_comments.feedback_item_id')
                ->whereColumn('replies.id', '>', 'feedback_comments.id')
                ->where('replies.by_support_operator', true)),
        ]);
    }

    /**
     * The page URL as a link, or null. The client sent it, so it is linked only when it
     * is a path inside the app: one leading slash, then no second slash or backslash
     * (which a browser reads as another host), and no whitespace or control characters
     * (which a browser strips, so they could hide either). Anything else shows as text.
     */
    public function pageHref(): ?string
    {
        if ($this->page_url === null || preg_match('#^/(?![/\\\\])[^\\s\\x00-\\x1f\\x7f]*$#', $this->page_url) !== 1) {
            return null;
        }

        return $this->page_url;
    }

    /**
     * The flat comment list under this item (§8).
     *
     * @return HasMany<FeedbackComment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(FeedbackComment::class);
    }

    /**
     * The screenshots sent with this item, at most 3 (§9).
     *
     * @return HasMany<FeedbackScreenshot, $this>
     */
    public function screenshots(): HasMany
    {
        return $this->hasMany(FeedbackScreenshot::class);
    }

    /**
     * The addresses that get an email for each new comment (#857, §15). Never shown on a page.
     *
     * @return HasMany<FeedbackFollower, $this>
     */
    public function followers(): HasMany
    {
        return $this->hasMany(FeedbackFollower::class);
    }

    /**
     * Follow this item with an address: insert or keep (§15). The address comes normalized
     * from the request, so a second follow with the same address keeps the first Follower and
     * its locale. `wasRecentlyCreated` on the result says whether this follow made a new
     * Follower, the only case that earns a receipt.
     */
    public function follow(string $email, string $locale): FeedbackFollower
    {
        return $this->followers()->firstOrCreate(['email' => $email], ['locale' => $locale]);
    }

    /**
     * How an email names this item, in the current locale: items have no title, so the
     * number, the type, and the start of the message (§15). The subject and the body use it.
     */
    public function label(): string
    {
        return __('feedback.follow.item_label', [
            'id' => $this->id,
            'type' => __($this->type->labelKey()),
            'excerpt' => Str::limit(Str::squish($this->message), 50),
        ]);
    }

    /**
     * The absolute link to this item's page in a locale (ADR-0008), for emails.
     */
    public function urlFor(string $locale): string
    {
        return LocalizedUrl::to($locale, 'feedback.show', ['feedbackItem' => $this->id]);
    }

    /**
     * Every image on this item's comments (#778), through the comments. Countable with
     * `withCount('commentImages')`.
     *
     * @return HasManyThrough<FeedbackCommentImage, FeedbackComment, $this>
     */
    public function commentImages(): HasManyThrough
    {
        return $this->hasManyThrough(FeedbackCommentImage::class, FeedbackComment::class);
    }
}
