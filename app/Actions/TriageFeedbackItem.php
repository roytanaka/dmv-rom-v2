<?php

namespace App\Actions;

use App\Enums\FeedbackStatus;
use App\Models\FeedbackAuditEntry;
use App\Models\FeedbackComment;
use App\Models\FeedbackFollower;
use App\Models\FeedbackItem;
use App\Support\FeedbackFollowerMail;
use App\Support\FeedbackScreenshotStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The one code path for what happens to an existing Feedback item (spec #1023, ADR-0029):
 * a comment with its images and its Follower email (§8, §15), and a status change (§7).
 * The website's Feedback controllers and the MCP tools both call it, so the two can't drift.
 * Callers authorize and validate first.
 */
class TriageFeedbackItem
{
    public function __construct(private FeedbackScreenshotStorage $images) {}

    /**
     * Save a comment and its images in one transaction on the feedback connection, and follow
     * the item with `$followerEmail` when one is given (§15). After the commit: the receipt if
     * the follow is new, then an email to every Follower except `$authorEmail` (normalized,
     * or null to skip nobody). Mail failures are reported, never thrown. With a Feedback
     * `$token` (the MCP tools), one audit row is written in the same transaction (ADR-0041 §11).
     *
     * @param  array{tester_name: string, body: ?string}  $attributes
     * @param  list<UploadedFile>  $images
     * @return array{0: FeedbackComment, 1: ?FeedbackFollower}
     */
    public function comment(FeedbackItem $item, array $attributes, array $images = [], ?string $authorEmail = null, ?string $followerEmail = null, ?PersonalAccessToken $token = null): array
    {
        [$comment, $follower] = DB::connection('feedback')->transaction(function () use ($item, $attributes, $images, $followerEmail, $token) {
            $comment = $item->comments()->create($attributes);
            $item->forceFill(['last_activity_at' => $comment->created_at])->save();

            $this->images->store($comment->images(), $images);

            if ($token !== null) {
                FeedbackAuditEntry::record($token, $item, ['feedback_comment_id' => $comment->id]);
            }

            return [$comment, $followerEmail === null ? null : $item->follow($followerEmail, app()->getLocale())];
        });

        if ($follower !== null) {
            FeedbackFollowerMail::receipt($follower);
        }

        FeedbackFollowerMail::commentPosted($comment, $authorEmail);

        return [$comment, $follower];
    }

    /**
     * Set the item's status. A status change alone sends no email (§15). It counts as
     * activity, as a comment does (#1033).
     */
    public function setStatus(FeedbackItem $item, FeedbackStatus $status): void
    {
        $item->forceFill(['status' => $status, 'last_activity_at' => $item->freshTimestamp()])->save();
    }
}
