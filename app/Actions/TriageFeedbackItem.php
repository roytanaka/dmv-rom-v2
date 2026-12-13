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
            $comment = $this->saveComment($item, $attributes, $images, $token);

            return [$comment, $followerEmail === null ? null : $item->follow($followerEmail, app()->getLocale())];
        });

        if ($follower !== null) {
            FeedbackFollowerMail::receipt($follower);
        }

        FeedbackFollowerMail::commentPosted($comment, $authorEmail);

        return [$comment, $follower];
    }

    /**
     * Set the item's status, and save the comment that explains it when `$commentAttributes`
     * are given: both in one transaction on the feedback connection, so both save or neither
     * does (§15). Both count as activity (#1033). A status change alone sends no email; after
     * the commit, the comment emails every Follower except `$authorEmail`, as {@see comment()}
     * does. With a Feedback `$token` (the MCP tools), one audit row records the old and new
     * status, plus one for the comment.
     *
     * @param  array{tester_name: string, body: ?string}|null  $commentAttributes
     */
    public function setStatus(FeedbackItem $item, FeedbackStatus $status, ?array $commentAttributes = null, ?string $authorEmail = null, ?PersonalAccessToken $token = null): ?FeedbackComment
    {
        $comment = DB::connection('feedback')->transaction(function () use ($item, $status, $commentAttributes, $token) {
            $oldStatus = $item->status;

            $item->forceFill(['status' => $status, 'last_activity_at' => $item->freshTimestamp()])->save();

            if ($token !== null) {
                FeedbackAuditEntry::record($token, $item, ['old_status' => $oldStatus, 'new_status' => $status]);
            }

            return $commentAttributes === null ? null : $this->saveComment($item, $commentAttributes, [], $token);
        });

        if ($comment !== null) {
            FeedbackFollowerMail::commentPosted($comment, $authorEmail);
        }

        return $comment;
    }

    /**
     * Inside the caller's transaction: create the comment, store its images, and write its
     * audit row when a Feedback token posted it.
     *
     * @param  array{tester_name: string, body: ?string}  $attributes
     * @param  list<UploadedFile>  $images
     */
    private function saveComment(FeedbackItem $item, array $attributes, array $images, ?PersonalAccessToken $token): FeedbackComment
    {
        $comment = $item->comments()->create($attributes);
        $item->forceFill(['last_activity_at' => $comment->created_at])->save();

        $this->images->store($comment->images(), $images);

        if ($token !== null) {
            FeedbackAuditEntry::record($token, $item, ['feedback_comment_id' => $comment->id]);
        }

        return $comment;
    }
}
