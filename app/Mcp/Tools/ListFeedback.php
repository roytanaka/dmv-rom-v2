<?php

namespace App\Mcp\Tools;

use App\Enums\FeedbackStatus;
use App\Enums\FeedbackType;
use App\Http\Controllers\FeedbackController;
use App\Mcp\Tools\Concerns\ReadsFeedbackItems;
use App\Models\FeedbackItem;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

/**
 * List Feedback items with any activity since a date (ADR-0041, #1033), newest activity
 * first, filtered by status and type as the Feedback page does
 * ({@see FeedbackController::index()}), and paged. Activity is a new comment or a status
 * change, whatever the item's status, so a reply on a Fixed item shows up, and flagged
 * (#1036) when it came from a Tester. Paged in the query; each page then runs the item policy
 * per item, like every Feedback tool ({@see ReadsFeedbackItems}).
 */
#[Name('list_feedback')]
#[Description('List Feedback items, newest activity first (a new comment or status change counts as activity). Each entry has flagged: a Tester commented after the item was closed, waiting for a status change or reply. Optional filters: since (date or date-time, items with activity at or after it), status (new, confirmed, fixed, wont-fix, duplicate, or the groups open / closed), type, and page.')]
#[IsReadOnly]
class ListFeedback extends Tool
{
    use ReadsFeedbackItems;

    public const PER_PAGE = 25;

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'since' => ['nullable', 'date'],
            'status' => ['nullable', Rule::in(self::statusFilters())],
            'type' => ['nullable', Rule::enum(FeedbackType::class)],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $statusFilter = $validated['status'] ?? null;
        $status = FeedbackStatus::tryFrom((string) $statusFilter);
        $open = match ($statusFilter) {
            'open' => true,
            'closed' => false,
            default => null,
        };
        $since = isset($validated['since']) ? Carbon::parse($validated['since']) : null;
        $type = isset($validated['type']) ? FeedbackType::from($validated['type']) : null;

        $page = FeedbackItem::query()
            ->when($since, fn ($query) => $query->where('last_activity_at', '>=', $since))
            ->when($type, fn ($query) => $query->where('type', $type))
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($open !== null, fn ($query) => $query->whereIn('status', FeedbackStatus::grouped($open)))
            ->withCount(['comments', 'screenshots', 'commentImages'])
            ->withFlag()
            ->orderByDesc('last_activity_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', (int) ($validated['page'] ?? 1));

        $data = [
            'items' => collect($page->items())
                ->filter(fn (FeedbackItem $item) => $request->user()->can('view', $item))
                ->values()
                ->map(fn (FeedbackItem $item) => [
                    'number' => $item->id,
                    'tester_name' => $item->tester_name,
                    'type' => $item->type->value,
                    'status' => $item->status->value,
                    'preview' => Str::limit(Str::squish($item->message), 160),
                    'created_at' => $item->created_at->toIso8601String(),
                    'last_activity_at' => $item->last_activity_at->toIso8601String(),
                    'comment_count' => $item->comments_count,
                    'image_count' => $item->screenshots_count + $item->comment_images_count,
                    'flagged' => $item->flagged,
                ])->all(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'has_more' => $page->hasMorePages(),
        ];

        return Response::make([
            $this->jsonText($data),
        ])->withStructuredContent($data);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'since' => $schema->string()->description('Only items with activity at or after this date or date-time (UTC unless an offset is given), e.g. 2026-12-08 or 2026-12-08T14:00:00Z.'),
            'status' => $schema->string()->enum(self::statusFilters())->description('One status, or open (new, confirmed) / closed (fixed, wont-fix, duplicate).'),
            'type' => $schema->string()->enum(array_column(FeedbackType::cases(), 'value'))->description('Only items of this type.'),
            'page' => $schema->integer()->min(1)->description('Page number, 25 items a page. Starts at 1.'),
        ];
    }

    /**
     * What the status filter accepts: one status, or the groups open and closed.
     *
     * @return list<string>
     */
    private static function statusFilters(): array
    {
        return [...array_column(FeedbackStatus::cases(), 'value'), 'open', 'closed'];
    }
}
