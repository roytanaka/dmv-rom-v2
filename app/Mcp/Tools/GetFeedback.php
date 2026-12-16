<?php

namespace App\Mcp\Tools;

use App\Http\Controllers\FeedbackController;
use App\Mcp\Tools\Concerns\ReadsFeedbackItems;
use App\Models\FeedbackComment;
use App\Models\FeedbackCommentImage;
use App\Models\FeedbackItem;
use App\Models\FeedbackScreenshot;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * Open one Feedback item (ADR-0041): its message, the context captured with it (ADR-0029
 * §10), its status and flag (#1036), every comment oldest first (§8), and every image from its screenshots
 * and its comments (§9) as MCP image content, as stored. The same reads as the item page
 * ({@see FeedbackController::show()}).
 */
#[Name('get_feedback')]
#[Description('Open one Feedback item by number: its message, captured context (page, page name, language, browser, screen size, logged-in Member, impersonator, app version, feature flags on for that Member), status, flagged (a Tester commented after it was closed), every comment oldest first, and every image from its screenshots and comments.')]
#[IsReadOnly]
class GetFeedback extends Tool
{
    use ReadsFeedbackItems;

    public function handle(Request $request): Response|ResponseFactory
    {
        $number = (int) $request->validate(['number' => ['required', 'integer', 'min:1']])['number'];

        $item = $this->viewableItem($request, $number, FeedbackItem::withFlag());

        if ($item === null) {
            return $this->itemNotFound($number);
        }

        $screenshots = $item->screenshots()->orderBy('id')->get();
        $comments = $item->comments()
            ->with(['images' => fn ($query) => $query->orderBy('id')])
            ->oldest()
            ->orderBy('id')
            ->get();

        /** @var Collection<int, FeedbackScreenshot|FeedbackCommentImage> $images */
        $images = $screenshots->toBase()->concat($comments->flatMap->images);

        $data = [
            'item' => [
                'number' => $item->id,
                'tester_name' => $item->tester_name,
                'type' => $item->type->value,
                'status' => $item->status->value,
                'flagged' => $item->flagged,
                'message' => $item->message,
                'page_url' => $item->page_url,
                'page_name' => $item->route_name,
                'language' => $item->locale,
                'browser' => $item->user_agent,
                'screen_width' => $item->viewport_width,
                'screen_height' => $item->viewport_height,
                'member_name' => $item->member_name,
                'member_email' => $item->member_email,
                'impersonator_name' => $item->impersonator_name,
                'app_version' => $item->app_version,
                'feature_flags' => $item->feature_flags,
                'created_at' => $item->created_at->toIso8601String(),
            ],
            'comments' => $comments->map(fn (FeedbackComment $comment) => [
                'id' => $comment->id,
                'tester_name' => $comment->tester_name,
                'body' => $comment->body,
                'created_at' => $comment->created_at->toIso8601String(),
                'image_count' => $comment->images->count(),
            ])->all(),
            'images' => $images->map(fn (FeedbackScreenshot|FeedbackCommentImage $image) => [
                'source' => $image instanceof FeedbackScreenshot ? 'screenshot' : 'comment',
                'comment_id' => $image instanceof FeedbackCommentImage ? $image->feedback_comment_id : null,
                'filename' => $image->original_filename,
                'mime_type' => $image->mime_type,
            ])->values()->all(),
        ];

        return Response::make([
            $this->jsonText($data),
            ...$images
                ->filter(fn ($image) => Storage::disk('local')->exists($image->storage_path))
                ->map(fn ($image) => Response::image(Storage::disk('local')->get($image->storage_path), $image->mime_type))
                ->values()
                ->all(),
        ])->withStructuredContent($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'number' => $schema->integer()->description('The Feedback item number, as shown on the Feedback page (#123).')->required(),
        ];
    }
}
