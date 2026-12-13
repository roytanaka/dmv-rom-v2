<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\FeedbackComment;
use App\Models\FeedbackFollower;
use App\Models\FeedbackItem;
use App\Models\Member;
use App\Policies\FeedbackItemPolicy;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/**
 * What the Feedback MCP tools share (ADR-0041): finding the item a tool was asked for, the
 * token owner's address, the comment payload, and JSON text content.
 *
 * Every tool runs the item policy ({@see FeedbackItemPolicy::view()}) per item, even though
 * only the Support-operator reaches the endpoint and they view every item: defence in depth,
 * so a later change to who holds a token cannot widen what they read.
 */
trait ReadsFeedbackItems
{
    /**
     * Item `$number` when the token owner may view it, or null.
     *
     * @param  Builder<FeedbackItem>|null  $query
     */
    protected function viewableItem(Request $request, int $number, ?Builder $query = null): ?FeedbackItem
    {
        $item = ($query ?? FeedbackItem::query())->find($number);

        return $item !== null && $request->user()->can('view', $item) ? $item : null;
    }

    protected function itemNotFound(int $number): Response
    {
        return Response::error("No Feedback item #{$number}.");
    }

    /**
     * The token owner's address, normalized as the website normalizes a commenter's, so
     * Followers skip their own address (ADR-0029 §15).
     */
    protected function authorEmail(Member $member): string
    {
        return FeedbackFollower::normalizeEmail($member->email);
    }

    /**
     * @return array{id: int, tester_name: string, body: ?string, created_at: string}
     */
    protected function commentPayload(FeedbackComment $comment): array
    {
        return [
            'id' => $comment->id,
            'tester_name' => $comment->tester_name,
            'body' => $comment->body,
            'created_at' => $comment->created_at->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function jsonText(array $data): Response
    {
        return Response::text(json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
