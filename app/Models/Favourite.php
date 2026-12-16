<?php

namespace App\Models;

use App\Enums\ObjectStatus;
use Database\Factories\FavouriteFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A Favourite (#1062, ADR-0039 §8) — one Member's note on one Object: why they like it, up to 255
 * characters. Group-scoped through its {@see HandlingObject}. One per Member per Object. Members
 * like it once, and the poster's own like is added on post; there is no unlike. The note is
 * Member-authored content, shown as authored (ADR-0004).
 */
class Favourite extends Model
{
    /** @use HasFactory<FavouriteFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'object_id',
        'member_id',
        'why',
    ];

    /**
     * The Object the note is about.
     *
     * @return BelongsTo<HandlingObject, $this>
     */
    public function object(): BelongsTo
    {
        return $this->belongsTo(HandlingObject::class, 'object_id');
    }

    /**
     * The poster.
     *
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * The Members who like it, the poster included.
     *
     * @return BelongsToMany<Member, $this>
     */
    public function likers(): BelongsToMany
    {
        return $this->belongsToMany(Member::class, 'favourite_likes')->withTimestamps();
    }

    /**
     * Whether the Favourite shows on its Group's tab: the Group keeps Objects and the Object is not
     * Archived (its Favourites come back on Restore). Liking and changing one that is hidden 404.
     */
    public function isShown(): bool
    {
        return $this->object->group->has_objects
            && $this->object->status !== ObjectStatus::Archived;
    }
}
