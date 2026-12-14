<?php

use App\Enums\FeedbackStatus;
use App\Mcp\Servers\FeedbackServer;
use App\Mcp\Tools\CommentOnFeedback;
use App\Mcp\Tools\GetFeedback;
use App\Mcp\Tools\ListFeedback;
use App\Mcp\Tools\SetFeedbackStatus;
use App\Models\FeedbackComment;
use App\Models\FeedbackItem;
use App\Models\Member;
use Illuminate\Support\Facades\Mail;

/*
 * The flag (#1036, ADR-0041): a Tester's comment on a Fixed, Won't fix or Duplicate item
 * flags it and leaves its status alone. A later status change, or a comment by the
 * Support-operator (through a Feedback token or on the website), clears it. Open items are
 * never flagged. `list_feedback` and `get_feedback` show it; the website doesn't.
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
    Mail::fake();
    $this->operator = Member::factory()->operator()->create(['first_name' => 'Support', 'last_name' => 'Operator', 'email' => 'op@example.com']);
    $this->token = $this->operator->createToken('Roy Tanaka', ['feedback']);
    $this->operator->withAccessToken($this->token->accessToken);
    $this->tester = Member::factory()->create();
});

function testerComments(FeedbackItem $item, string $body = 'Still broken for me.'): void
{
    test()->actingAs(test()->tester)
        ->post("/feedback/{$item->id}/comments", ['tester_name' => 'Pat Tester', 'body' => $body])
        ->assertSessionHasNoErrors();
}

/** Both tools show the same flag for the item. */
function expectFlag(FeedbackItem $item, bool $flagged): void
{
    FeedbackServer::actingAs(test()->operator)
        ->tool(GetFeedback::class, ['number' => $item->id])
        ->assertOk()
        ->assertStructuredContentPath('item.flagged', $flagged);

    FeedbackServer::actingAs(test()->operator)
        ->tool(ListFeedback::class, [])
        ->assertOk()
        ->assertStructuredContentPath('items', fn (array $items) => collect($items)->firstWhere('number', $item->id)['flagged'] === $flagged);
}

it('flags a Fixed item when a Tester comments, and leaves it Fixed', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::Fixed]);

    expectFlag($item, false);

    testerComments($item);

    expectFlag($item, true);
    expect($item->fresh()->status)->toBe(FeedbackStatus::Fixed);
});

it('flags Won\'t fix and Duplicate items too', function (FeedbackStatus $status) {
    $item = FeedbackItem::factory()->create(['status' => $status]);

    testerComments($item);

    expectFlag($item, true);
})->with([FeedbackStatus::WontFix, FeedbackStatus::Duplicate]);

it('never flags an open item', function (FeedbackStatus $status) {
    $item = FeedbackItem::factory()->create(['status' => $status]);

    testerComments($item);

    expectFlag($item, false);
})->with([FeedbackStatus::New, FeedbackStatus::Confirmed]);

it('does not flag a comment from before the item was closed', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::Confirmed]);
    testerComments($item);

    $this->travel(1)->minutes();
    FeedbackServer::actingAs($this->operator)
        ->tool(SetFeedbackStatus::class, ['number' => $item->id, 'status' => 'fixed'])
        ->assertHasNoErrors();

    expectFlag($item, false);
});

it('clears the flag on a status change through a token, even to the same status', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::Fixed]);
    testerComments($item);

    $this->travel(1)->minutes();
    FeedbackServer::actingAs($this->operator)
        ->tool(SetFeedbackStatus::class, ['number' => $item->id, 'status' => 'fixed'])
        ->assertHasNoErrors();

    expectFlag($item, false);
});

it('clears the flag on a status change on the website', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::Fixed]);
    testerComments($item);

    $this->travel(1)->minutes();
    $this->actingAs($this->operator)
        ->patch("/feedback/{$item->id}/status", ['status' => 'duplicate'])
        ->assertSessionHasNoErrors();

    expectFlag($item, false);
});

it('clears the flag on a comment through a token, and leaves the status alone', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::Fixed]);
    testerComments($item);

    $this->travel(1)->minutes();
    FeedbackServer::actingAs($this->operator)
        ->tool(CommentOnFeedback::class, ['number' => $item->id, 'body' => 'Fixed in the next release.'])
        ->assertHasNoErrors();

    expectFlag($item, false);
    expect($item->fresh()->status)->toBe(FeedbackStatus::Fixed);
});

it('clears the flag on a comment by the Support-operator on the website', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::Fixed]);
    testerComments($item);

    $this->travel(1)->minutes();
    $this->actingAs($this->operator)
        ->post("/feedback/{$item->id}/comments", ['tester_name' => 'Roy', 'body' => 'Looking into it.'])
        ->assertSessionHasNoErrors();

    expectFlag($item, false);
});

it('keeps the flag on a website comment by anyone else', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::Fixed]);
    testerComments($item);

    $this->travel(1)->minutes();
    $this->actingAs(Member::factory()->superTier()->create())
        ->post("/feedback/{$item->id}/comments", ['tester_name' => 'Chair', 'body' => 'Me too.'])
        ->assertSessionHasNoErrors();

    expectFlag($item, true);
});

it('flags the item again when a Tester comments after the Support-operator replied', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::Fixed]);
    testerComments($item);

    $this->travel(1)->minutes();
    FeedbackServer::actingAs($this->operator)
        ->tool(CommentOnFeedback::class, ['number' => $item->id, 'body' => 'Can you send a screenshot?'])
        ->assertHasNoErrors();

    $this->travel(1)->minutes();
    testerComments($item, 'Here it is.');

    expectFlag($item, true);
});

it('flags an existing closed item whose comments came after its last update, and no other', function () {
    $migration = ['--database' => 'feedback', '--path' => 'database/migrations/feedback/2026_12_13_000002_add_flag_columns_to_feedback_tables.php'];
    $this->artisan('migrate:rollback', $migration)->assertSuccessful();

    // Closed before the columns existed: its updated_at is the last status change.
    $followedUp = FeedbackItem::factory()->create(['status' => FeedbackStatus::Fixed, 'updated_at' => '2026-11-02 09:00:00']);
    FeedbackComment::factory()->for($followedUp)->create(['created_at' => '2026-11-03 09:00:00']);
    $answered = FeedbackItem::factory()->create(['status' => FeedbackStatus::Fixed, 'updated_at' => '2026-11-02 09:00:00']);
    FeedbackComment::factory()->for($answered)->create(['created_at' => '2026-11-01 09:00:00']);

    $this->artisan('migrate', $migration)->assertSuccessful();

    expectFlag($followedUp, true);
    expectFlag($answered, false);
});
