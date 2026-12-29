<?php

use App\Enums\FeedbackStatus;
use App\Mcp\Servers\FeedbackServer;
use App\Mcp\Tools\CommentOnFeedback;
use App\Mcp\Tools\GetFeedback;
use App\Mcp\Tools\ListFeedback;
use App\Mcp\Tools\SetFeedbackStatus;
use App\Models\FeedbackAuditEntry;
use App\Models\FeedbackComment;
use App\Models\FeedbackItem;
use App\Models\Member;
use Illuminate\Support\Facades\Mail;

/*
 * The feedback MCP tools on each side of the shared feedback database (ADR-0041 §2, #1186).
 * Staging and Beta (production) write to the same database, and Beta items hold real Member
 * data: in production the tools reach only production items, and everywhere else they never
 * reach one.
 *
 * Driven through laravel/mcp's testing helpers, acting as the Support-operator with a
 * Feedback token (the endpoint's door is covered in FeedbackMcpAuthTest).
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
    Mail::fake();
    $this->operator = Member::factory()->operator()->create(['first_name' => 'Support', 'last_name' => 'Operator']);
    $this->token = $this->operator->createToken('Roy Tanaka', ['feedback']);
    $this->operator->withAccessToken($this->token->accessToken);
    $this->items = [
        'production' => FeedbackItem::factory()->create(['environment' => 'production', 'message' => 'Sent from Beta.']),
        'staging' => FeedbackItem::factory()->create(['environment' => 'staging', 'message' => 'Sent from staging.']),
    ];
});

dataset('sides', [
    'production' => ['production', 'staging'],
    'staging' => ['staging', 'production'],
]);

it('lists only the items of its own side', function (string $own, string $other) {
    app()->detectEnvironment(fn () => $own);

    FeedbackServer::actingAs($this->operator)
        ->tool(ListFeedback::class, [])
        ->assertOk()
        ->assertHasNoErrors()
        ->assertStructuredContentCount(1, 'items')
        ->assertStructuredContentPaths(['items.0.number' => $this->items[$own]->id, 'total' => 1])
        ->assertDontSee($this->items[$other]->message);
})->with('sides');

it('opens an item of its own side, and not one of the other', function (string $own, string $other) {
    app()->detectEnvironment(fn () => $own);

    FeedbackServer::actingAs($this->operator)
        ->tool(GetFeedback::class, ['number' => $this->items[$own]->id])
        ->assertOk()
        ->assertHasNoErrors()
        ->assertStructuredContentPaths(['item.message' => $this->items[$own]->message]);

    FeedbackServer::actingAs($this->operator)
        ->tool(GetFeedback::class, ['number' => $this->items[$other]->id])
        ->assertHasErrors(["No Feedback item #{$this->items[$other]->id}."])
        ->assertDontSee($this->items[$other]->message);
})->with('sides');

it('comments on a production item in production, and audits it', function () {
    app()->detectEnvironment(fn () => 'production');
    $item = $this->items['production'];

    FeedbackServer::actingAs($this->operator)
        ->tool(CommentOnFeedback::class, ['number' => $item->id, 'body' => 'Looking into it.'])
        ->assertOk()
        ->assertHasNoErrors();

    $comment = $item->comments()->sole();
    expect($comment)->tester_name->toBe('Roy Tanaka')->body->toBe('Looking into it.');
    expect(FeedbackAuditEntry::sole())
        ->token_id->toBe($this->token->accessToken->id)
        ->token_name->toBe('Roy Tanaka')
        ->owner_name->toBe('Support Operator')
        ->feedback_item_number->toBe($item->id)
        ->feedback_comment_id->toBe($comment->id);
});

it('sets the status of a production item in production, and audits it', function () {
    app()->detectEnvironment(fn () => 'production');
    $item = $this->items['production'];

    FeedbackServer::actingAs($this->operator)
        ->tool(SetFeedbackStatus::class, ['number' => $item->id, 'status' => 'fixed'])
        ->assertOk()
        ->assertHasNoErrors();

    expect($item->fresh()->status)->toBe(FeedbackStatus::Fixed);
    expect(FeedbackAuditEntry::sole())
        ->token_name->toBe('Roy Tanaka')
        ->feedback_item_number->toBe($item->id)
        ->old_status->toBe(FeedbackStatus::New)
        ->new_status->toBe(FeedbackStatus::Fixed);
});

it('changes nothing on an item of the other side', function (string $own, string $other) {
    app()->detectEnvironment(fn () => $own);
    $number = $this->items[$other]->id;

    FeedbackServer::actingAs($this->operator)
        ->tool(CommentOnFeedback::class, ['number' => $number, 'body' => 'Hello?'])
        ->assertHasErrors(["No Feedback item #{$number}."]);
    FeedbackServer::actingAs($this->operator)
        ->tool(SetFeedbackStatus::class, ['number' => $number, 'status' => 'fixed'])
        ->assertHasErrors(["No Feedback item #{$number}."]);

    expect(FeedbackItem::withoutGlobalScopes()->find($number)->status)->toBe(FeedbackStatus::New)
        ->and(FeedbackComment::withoutGlobalScopes()->count())->toBe(0)
        ->and(FeedbackAuditEntry::count())->toBe(0);
})->with('sides');
