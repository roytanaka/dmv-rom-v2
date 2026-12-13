<?php

use App\Enums\FeedbackStatus;
use App\Mail\FeedbackCommentPosted;
use App\Mcp\Servers\FeedbackServer;
use App\Mcp\Tools\SetFeedbackStatus;
use App\Models\FeedbackAuditEntry;
use App\Models\FeedbackComment;
use App\Models\FeedbackItem;
use App\Models\Member;
use Illuminate\Support\Facades\Mail;

/*
 * The `set_feedback_status` MCP tool (#1035, ADR-0041): set one Feedback item's status, with
 * an optional comment saved in the same transaction. A status change alone sends no email
 * (ADR-0029 §15); its comment emails Followers as usual. One audit row for the status
 * change, plus one for the comment.
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
    Mail::fake();
    $this->operator = Member::factory()->operator()->create(['first_name' => 'Support', 'last_name' => 'Operator', 'email' => 'op@example.com']);
    $this->token = $this->operator->createToken('Roy Tanaka', ['feedback']);
    $this->operator->withAccessToken($this->token->accessToken);
});

it('sets the status alone, sends no email, and audits the old and new status', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::New]);
    $item->follow('pat@example.com', 'en');

    FeedbackServer::actingAs($this->operator)
        ->tool(SetFeedbackStatus::class, ['number' => $item->id, 'status' => 'fixed'])
        ->assertOk()
        ->assertHasNoErrors()
        ->assertStructuredContentPaths(['item.number' => $item->id, 'item.status' => 'fixed', 'comment' => null]);

    expect($item->fresh()->status)->toBe(FeedbackStatus::Fixed);
    expect($item->comments()->count())->toBe(0);
    Mail::assertNothingSent();
    expect(FeedbackAuditEntry::sole())
        ->token_name->toBe('Roy Tanaka')
        ->owner_name->toBe('Support Operator')
        ->feedback_item_number->toBe($item->id)
        ->feedback_comment_id->toBeNull()
        ->old_status->toBe(FeedbackStatus::New)
        ->new_status->toBe(FeedbackStatus::Fixed);
});

it('sets the status with a comment that emails Followers, but not the token owner, and audits both', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::Confirmed]);
    $item->follow('pat@example.com', 'en');
    $item->follow('op@example.com', 'en');

    FeedbackServer::actingAs($this->operator)
        ->tool(SetFeedbackStatus::class, ['number' => $item->id, 'status' => 'wont-fix', 'comment' => 'Working as designed.'])
        ->assertOk()
        ->assertHasNoErrors()
        ->assertStructuredContentPaths([
            'item.status' => 'wont-fix',
            'comment.tester_name' => 'Roy Tanaka',
            'comment.body' => 'Working as designed.',
        ]);

    expect($item->fresh()->status)->toBe(FeedbackStatus::WontFix);
    $comment = $item->comments()->sole();
    expect($comment)->tester_name->toBe('Roy Tanaka')->body->toBe('Working as designed.');

    Mail::assertSentCount(1);
    Mail::assertSent(FeedbackCommentPosted::class, fn (FeedbackCommentPosted $mail) => $mail->hasTo('pat@example.com'));

    $entries = FeedbackAuditEntry::orderBy('id')->get();
    expect($entries)->toHaveCount(2);
    expect($entries[0])
        ->old_status->toBe(FeedbackStatus::Confirmed)
        ->new_status->toBe(FeedbackStatus::WontFix)
        ->feedback_comment_id->toBeNull();
    expect($entries[1])
        ->feedback_comment_id->toBe($comment->id)
        ->old_status->toBeNull()
        ->new_status->toBeNull();
});

it('saves neither the status nor the comment when the comment fails', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::New]);
    $item->follow('pat@example.com', 'en');
    FeedbackComment::creating(fn () => throw new RuntimeException('disk full'));

    try {
        FeedbackServer::actingAs($this->operator)
            ->tool(SetFeedbackStatus::class, ['number' => $item->id, 'status' => 'fixed', 'comment' => 'Fixed.']);
    } catch (RuntimeException) {
        // The tool may surface the failure as an exception or as an error result.
    }

    expect($item->fresh()->status)->toBe(FeedbackStatus::New);
    expect($item->comments()->count())->toBe(0);
    expect(FeedbackAuditEntry::count())->toBe(0);
    Mail::assertNothingSent();
});

it('refuses an item that doesn’t exist, and saves nothing', function () {
    FeedbackServer::actingAs($this->operator)
        ->tool(SetFeedbackStatus::class, ['number' => 999, 'status' => 'fixed'])
        ->assertHasErrors(['No Feedback item #999.']);

    expect(FeedbackAuditEntry::count())->toBe(0);
});

it('refuses a status that isn’t one of the five', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::New]);

    FeedbackServer::actingAs($this->operator)
        ->tool(SetFeedbackStatus::class, ['number' => $item->id, 'status' => 'closed'])
        ->assertHasErrors();

    expect($item->fresh()->status)->toBe(FeedbackStatus::New);
    expect(FeedbackAuditEntry::count())->toBe(0);
});

it('writes no audit row for a status change on the website', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::New]);

    $this->actingAs($this->operator)
        ->patch("/feedback/{$item->id}/status", ['status' => 'confirmed'])
        ->assertSessionHasNoErrors();

    expect($item->fresh()->status)->toBe(FeedbackStatus::Confirmed);
    expect(FeedbackAuditEntry::count())->toBe(0);
});

it('sets a status with a comment through the endpoint with a Feedback token', function () {
    $item = FeedbackItem::factory()->create(['status' => FeedbackStatus::New]);
    $item->follow('pat@example.com', 'en');
    $plain = $this->operator->createToken('Roy Tanaka (laptop)', ['feedback'])->plainTextToken;

    $this->postJson('/mcp/feedback', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'set_feedback_status', 'arguments' => ['number' => $item->id, 'status' => 'duplicate', 'comment' => 'Same as #1.']],
    ], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$plain}"])
        ->assertOk()
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.item.status', 'duplicate')
        ->assertJsonPath('result.structuredContent.comment.tester_name', 'Roy Tanaka (laptop)');

    expect($item->fresh()->status)->toBe(FeedbackStatus::Duplicate);
    expect(FeedbackAuditEntry::pluck('token_name')->all())->toBe(['Roy Tanaka (laptop)', 'Roy Tanaka (laptop)']);
    Mail::assertSent(FeedbackCommentPosted::class, fn (FeedbackCommentPosted $mail) => $mail->hasTo('pat@example.com'));
});
