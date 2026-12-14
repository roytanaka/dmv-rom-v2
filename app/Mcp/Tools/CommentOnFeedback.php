<?php

namespace App\Mcp\Tools;

use App\Actions\TriageFeedbackItem;
use App\Mcp\Tools\Concerns\ReadsFeedbackItems;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

/**
 * Post a text comment on one Feedback item (ADR-0041 §7). It is saved through
 * {@see TriageFeedbackItem::comment()}, as on the website, signed with the Feedback token's
 * name (§4), and emails the item's Followers except the token owner's own address
 * (ADR-0029 §15). The action writes one audit row for it (§11). Text only: no images.
 */
#[Name('comment_on_feedback')]
#[Description('Post a text comment on one Feedback item by number, signed with this token’s name. The item’s Followers get the usual email. Testers see it as an ordinary comment.')]
class CommentOnFeedback extends Tool
{
    use ReadsFeedbackItems;

    public function handle(Request $request, TriageFeedbackItem $triage): Response|ResponseFactory
    {
        $validated = $request->validate([
            'number' => ['required', 'integer', 'min:1'],
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $number = (int) $validated['number'];
        $item = $this->viewableItem($request, $number);

        if ($item === null) {
            return $this->itemNotFound($number);
        }

        $member = $request->user();
        $token = $member->currentAccessToken();

        [$comment] = $triage->comment(
            $item,
            ['tester_name' => $token->name, 'body' => $validated['body']],
            authorEmail: $this->authorEmail($member),
            token: $token,
        );

        $data = [
            'item' => ['number' => $item->id, 'status' => $item->status->value],
            'comment' => $this->commentPayload($comment),
        ];

        return Response::make([
            Response::text("Comment posted on Feedback item #{$item->id}, signed {$comment->tester_name}."),
        ])->withStructuredContent($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'number' => $schema->integer()->description('The Feedback item number, as shown on the Feedback page (#123).')->required(),
            'body' => $schema->string()->description('The comment text, at most 5000 characters.')->required(),
        ];
    }
}
