<?php

namespace App\Models;

use App\Actions\TriageFeedbackItem;
use App\Enums\FeedbackStatus;
use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * One row of the Feedback token audit log (#1034, ADR-0041 §11): a comment or a status
 * change made through a Feedback token. It lives on the `feedback` connection and links into
 * nothing: the token's id and name and the owner's name are plain values (ADR-0029 §2).
 * A comment row has `feedback_comment_id`; a status row has `old_status` and `new_status`.
 * Written once by {@see TriageFeedbackItem}, never updated, shown on no page.
 */
class FeedbackAuditEntry extends Model
{
    public const UPDATED_AT = null;

    protected $connection = 'feedback';

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'token_id',
        'token_name',
        'owner_name',
        'feedback_item_number',
        'feedback_comment_id',
        'old_status',
        'new_status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'old_status' => FeedbackStatus::class,
            'new_status' => FeedbackStatus::class,
        ];
    }

    /**
     * Record one action on `$item` made through `$token`. Pass `feedback_comment_id` for a
     * comment, or `old_status` and `new_status` for a status change. The owner's name is read
     * from the token's own owner, a Member (Feedback tokens are only issued to Members).
     *
     * @param  array{feedback_comment_id?: int, old_status?: FeedbackStatus, new_status?: FeedbackStatus}  $change
     */
    public static function record(PersonalAccessToken $token, FeedbackItem $item, array $change): self
    {
        /** @var Member $owner */
        $owner = $token->tokenable;

        return self::create([
            'token_id' => $token->id,
            'token_name' => $token->name,
            'owner_name' => $owner->fullName(),
            'feedback_item_number' => $item->id,
            ...$change,
        ]);
    }
}
