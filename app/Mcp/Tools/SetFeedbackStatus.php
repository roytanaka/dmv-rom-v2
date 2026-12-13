<?php

namespace App\Mcp\Tools;

use App\Actions\TriageFeedbackItem;
use App\Enums\FeedbackStatus;
use App\Mcp\Tools\Concerns\ReadsFeedbackItems;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

/**
 * Set one Feedback item's status (ADR-0041 §7, ADR-0029 §7), with an optional comment that
 * explains it, saved in the same transaction through {@see TriageFeedbackItem::setStatus()},
 * as on the website. The status change alone sends no email; the comment is signed with the
 * Feedback token's name and emails Followers except the token owner (ADR-0029 §15). The
 * action audits the status change, and the comment when there is one (§11).
 */
#[Name('set_feedback_status')]
#[Description('Set one Feedback item’s status by number: new, confirmed, fixed, wont-fix or duplicate. Optionally post a comment explaining it, saved together with the status (both or neither). A status change alone sends no email; the comment emails the item’s Followers as usual.')]
class SetFeedbackStatus extends Tool
{
    use ReadsFeedbackItems;

    public function handle(Request $request, TriageFeedbackItem $triage): Response|ResponseFactory
    {
        $validated = $request->validate([
            'number' => ['required', 'integer', 'min:1'],
            'status' => ['required', 'string', Rule::enum(FeedbackStatus::class)],
            'comment' => ['nullable', 'string', 'max:5000'],
        ]);

        $number = (int) $validated['number'];
        $item = $this->viewableItem($request, $number);

        if ($item === null) {
            return $this->itemNotFound($number);
        }

        $member = $request->user();
        $token = $member->currentAccessToken();
        $status = FeedbackStatus::from($validated['status']);
        $body = $validated['comment'] ?? null;

        $comment = $triage->setStatus(
            $item,
            $status,
            $body === null ? null : ['tester_name' => $token->name, 'body' => $body],
            authorEmail: $this->authorEmail($member),
            token: $token,
        );

        $data = [
            'item' => ['number' => $item->id, 'status' => $item->status->value],
            'comment' => $comment === null ? null : $this->commentPayload($comment),
        ];

        $text = "Feedback item #{$item->id} is now {$status->value}.";

        if ($comment !== null) {
            $text .= " Comment posted, signed {$comment->tester_name}.";
        }

        return Response::make([Response::text($text)])->withStructuredContent($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'number' => $schema->integer()->description('The Feedback item number, as shown on the Feedback page (#123).')->required(),
            'status' => $schema->string()->enum(array_column(FeedbackStatus::cases(), 'value'))->description('The new status.')->required(),
            'comment' => $schema->string()->description('Optional comment explaining the change, at most 5000 characters. Saved with the status: both or neither.'),
        ];
    }
}
