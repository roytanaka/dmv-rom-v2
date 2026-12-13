<?php

use App\Enums\FeedbackStatus;
use App\Enums\FeedbackType;
use App\Mcp\Servers\FeedbackServer;
use App\Mcp\Tools\ListFeedback;
use App\Models\FeedbackComment;
use App\Models\FeedbackCommentImage;
use App\Models\FeedbackItem;
use App\Models\FeedbackScreenshot;
use App\Models\Member;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
 * The `list_feedback` MCP tool (#1033, ADR-0041): Feedback items with any activity since a
 * date, newest activity first, filtered by status (one status, `open` or `closed`) and type,
 * and paged. Last activity is set on create, on every new comment and on every status change.
 *
 * Driven through laravel/mcp's testing helpers, acting as the Support-operator. Comments and
 * status changes come in through the website, the other caller of the shared action.
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
    Storage::fake('local');
    $this->operator = Member::factory()->operator()->create();
});

afterEach(function () {
    Carbon::setTestNow();
});

it('lists items newest activity first, with their summary fields', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $older = FeedbackItem::factory()->create([
        'tester_name' => 'Ada Tester',
        'type' => FeedbackType::Bug,
        'message' => 'The Save button does nothing.',
    ]);
    FeedbackScreenshot::factory()->for($older)->create();
    $comment = FeedbackComment::factory()->for($older)->create();
    FeedbackCommentImage::factory()->for($comment)->create();

    Carbon::setTestNow('2026-12-02 09:00:00');
    $newer = FeedbackItem::factory()->create();

    FeedbackServer::actingAs($this->operator)
        ->tool(ListFeedback::class, [])
        ->assertOk()
        ->assertHasNoErrors()
        ->assertStructuredContentCount(2, 'items')
        ->assertStructuredContentPaths([
            'items.0.number' => $newer->id,
            'items.1.number' => $older->id,
            'items.1.tester_name' => 'Ada Tester',
            'items.1.type' => 'bug',
            'items.1.status' => 'new',
            'items.1.preview' => 'The Save button does nothing.',
            'items.1.created_at' => '2026-12-01T09:00:00+00:00',
            'items.1.last_activity_at' => '2026-12-01T09:00:00+00:00',
            'items.1.comment_count' => 1,
            'items.1.image_count' => 2,
        ]);
});

it('lists an item with a new comment since the date, whatever its status, and leaves out quiet items', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $fixed = FeedbackItem::factory()->create();
    $fixed->update(['status' => FeedbackStatus::Fixed]);
    $quiet = FeedbackItem::factory()->create();

    Carbon::setTestNow('2026-12-08 15:30:00');
    $this->actingAs(Member::factory()->create())
        ->post("/feedback/{$fixed->id}/comments", ['tester_name' => 'Ada Tester', 'body' => 'Still broken for me.'])
        ->assertSessionHasNoErrors();

    FeedbackServer::actingAs($this->operator)
        ->tool(ListFeedback::class, ['since' => '2026-12-08'])
        ->assertOk()
        ->assertStructuredContentCount(1, 'items')
        ->assertStructuredContentPaths([
            'items.0.number' => $fixed->id,
            'items.0.status' => 'fixed',
            'items.0.last_activity_at' => '2026-12-08T15:30:00+00:00',
        ]);

    expect($quiet->fresh()->last_activity_at->toIso8601String())->toBe('2026-12-01T09:00:00+00:00');
});

it('lists an item whose status changed since the date', function () {
    Carbon::setTestNow('2026-12-01 09:00:00');
    $item = FeedbackItem::factory()->create();
    FeedbackItem::factory()->create();

    Carbon::setTestNow('2026-12-08 15:30:00');
    $this->actingAs($this->operator)
        ->patch("/feedback/{$item->id}/status", ['status' => 'confirmed'])
        ->assertSessionHasNoErrors();

    FeedbackServer::actingAs($this->operator)
        ->tool(ListFeedback::class, ['since' => '2026-12-08T15:00:00Z'])
        ->assertOk()
        ->assertStructuredContentCount(1, 'items')
        ->assertStructuredContentPaths([
            'items.0.number' => $item->id,
            'items.0.status' => 'confirmed',
            'items.0.last_activity_at' => '2026-12-08T15:30:00+00:00',
        ]);
});

it('filters by one status, by open or closed, and by type', function (array $arguments, array $expected) {
    $items = collect([
        'new bug' => [FeedbackStatus::New, FeedbackType::Bug],
        'confirmed translation' => [FeedbackStatus::Confirmed, FeedbackType::Translation],
        'fixed bug' => [FeedbackStatus::Fixed, FeedbackType::Bug],
        'duplicate translation' => [FeedbackStatus::Duplicate, FeedbackType::Translation],
    ])->map(function (array $state, string $label) {
        $item = FeedbackItem::factory()->create(['type' => $state[1], 'message' => $label]);
        $item->update(['status' => $state[0]]);

        return $item;
    });

    $listed = FeedbackServer::actingAs($this->operator)
        ->tool(ListFeedback::class, $arguments)
        ->assertOk()
        ->assertStructuredContentCount(count($expected), 'items');

    foreach ($expected as $label) {
        $listed->assertSee('"number":'.$items[$label]->id.',');
    }
})->with([
    'one status' => [['status' => 'fixed'], ['fixed bug']],
    'open' => [['status' => 'open'], ['new bug', 'confirmed translation']],
    'closed' => [['status' => 'closed'], ['fixed bug', 'duplicate translation']],
    'type' => [['type' => 'translation'], ['confirmed translation', 'duplicate translation']],
    'closed bugs' => [['status' => 'closed', 'type' => 'bug'], ['fixed bug']],
]);

it('pages the list, 25 items a page', function () {
    foreach (range(1, 27) as $minute) {
        Carbon::setTestNow(Carbon::parse('2026-12-01 09:00:00')->addMinutes($minute));
        FeedbackItem::factory()->create();
    }
    $oldest = FeedbackItem::query()->orderBy('id')->first();

    FeedbackServer::actingAs($this->operator)
        ->tool(ListFeedback::class, [])
        ->assertStructuredContentCount(25, 'items')
        ->assertStructuredContentPaths(['page' => 1, 'total' => 27, 'has_more' => true]);

    FeedbackServer::actingAs($this->operator)
        ->tool(ListFeedback::class, ['page' => 2])
        ->assertStructuredContentCount(2, 'items')
        ->assertStructuredContentPaths(['page' => 2, 'has_more' => false, 'items.1.number' => $oldest->id]);
});

it('refuses an unknown status', function () {
    FeedbackServer::actingAs($this->operator)
        ->tool(ListFeedback::class, ['status' => 'reopened'])
        ->assertHasErrors();
});

it('fills existing items from their newest comment, or their creation when they have none', function () {
    $migration = ['--database' => 'feedback', '--path' => 'database/migrations/feedback/2026_12_13_000000_add_last_activity_at_to_feedback_items_table.php'];
    $this->artisan('migrate:rollback', $migration)->assertSuccessful();

    // Items saved before the column existed: no creating hook to fill it.
    [$commented, $silent] = FeedbackItem::withoutEvents(fn () => [
        FeedbackItem::factory()->create(['created_at' => '2026-11-01 09:00:00']),
        FeedbackItem::factory()->create(['created_at' => '2026-11-02 09:00:00']),
    ]);
    FeedbackComment::factory()->for($commented)->create(['created_at' => '2026-11-05 10:00:00']);
    FeedbackComment::factory()->for($commented)->create(['created_at' => '2026-11-03 10:00:00']);

    $this->artisan('migrate', $migration)->assertSuccessful();

    FeedbackServer::actingAs($this->operator)
        ->tool(ListFeedback::class, [])
        ->assertStructuredContentPaths([
            'items.0.number' => $commented->id,
            'items.0.last_activity_at' => '2026-11-05T10:00:00+00:00',
            'items.1.number' => $silent->id,
            'items.1.last_activity_at' => '2026-11-02T09:00:00+00:00',
        ]);
});
