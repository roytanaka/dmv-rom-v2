<?php

namespace App\Models;

use App\Models\Scopes\FeedbackEnvironmentScope;
use Database\Factories\FeedbackCommentFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A comment on a Feedback item (#677, ADR-0029 §8). It lives on the `feedback`
 * connection beside its item. The Tester is a typed, plain-text name (§5). It carries
 * text, images (#778), or both, so the body may be null.
 *
 * `by_support_operator` marks a comment that came through a Feedback token or from a
 * signed-in Support-operator on the website (#1036). It clears the item's flag, and no page
 * shows it, so a Tester sees nothing that sets such a reply apart.
 */
#[ScopedBy(FeedbackEnvironmentScope::class)]
class FeedbackComment extends Model
{
    /** @use HasFactory<FeedbackCommentFactory> */
    use HasFactory;

    protected $connection = 'feedback';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'tester_name',
        'body',
        'by_support_operator',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'by_support_operator' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<FeedbackItem, $this>
     */
    public function feedbackItem(): BelongsTo
    {
        return $this->belongsTo(FeedbackItem::class);
    }

    /**
     * The images on this comment, at most 3 (#778, §9).
     *
     * @return HasMany<FeedbackCommentImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(FeedbackCommentImage::class);
    }
}
