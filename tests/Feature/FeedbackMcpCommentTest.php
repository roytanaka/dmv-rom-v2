<?php

use App\Mail\FeedbackCommentPosted;
use App\Mcp\Servers\FeedbackServer;
use App\Mcp\Tools\CommentOnFeedback;
use App\Models\FeedbackAuditEntry;
use App\Models\FeedbackItem;
use App\Models\Member;
use Illuminate\Support\Facades\Mail;

/*
 * The `comment_on_feedback` MCP tool (#1034, ADR-0041 §7, §11): a text comment on one
 * Feedback item, signed with the Feedback token's name, with the usual Follower email
 * (ADR-0029 §15), and one audit row per token comment.
 *
 * Driven through laravel/mcp's testing helpers, acting as the Support-operator with a
 * Feedback token (the endpoint's door is covered in FeedbackMcpAuthTest).
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
    Mail::fake();
    $this->operator = Member::factory()->operator()->create(['first_name' => 'Support', 'last_name' => 'Operator', 'email' => 'op@example.com']);
    $this->token = $this->operator->createToken('Roy Tanaka', ['feedback']);
    $this->operator->withAccessToken($this->token->accessToken);
});

it('saves the comment signed with the token’s name, like any other comment', function () {
    $item = FeedbackItem::factory()->create();

    FeedbackServer::actingAs($this->operator)
        ->tool(CommentOnFeedback::class, ['number' => $item->id, 'body' => 'Fixed in today’s deploy.'])
        ->assertOk()
        ->assertHasNoErrors()
        ->assertStructuredContentPaths([
            'comment.tester_name' => 'Roy Tanaka',
            'comment.body' => 'Fixed in today’s deploy.',
        ]);

    $this->actingAs(Member::factory()->create())
        ->get("/feedback/{$item->id}")
        ->assertInertia(fn ($page) => $page
            ->where('comments.0.testerName', 'Roy Tanaka')
            ->where('comments.0.body', 'Fixed in today’s deploy.'));
});

it('emails the item’s Followers through the smtp mailer, but not the token owner', function () {
    $item = FeedbackItem::factory()->create();
    $item->follow('pat@example.com', 'en');
    $item->follow('op@example.com', 'en');

    FeedbackServer::actingAs($this->operator)
        ->tool(CommentOnFeedback::class, ['number' => $item->id, 'body' => 'Please try again.'])
        ->assertOk();

    Mail::assertSentCount(1);
    Mail::assertSent(FeedbackCommentPosted::class, function (FeedbackCommentPosted $mail) {
        $mail->assertSeeInHtml('Roy Tanaka');
        $mail->assertSeeInHtml('Please try again.');

        return $mail->hasTo('pat@example.com') && $mail->mailer === 'smtp';
    });
});

it('writes one audit row per token comment, with plain-text names', function () {
    $item = FeedbackItem::factory()->create();

    $response = FeedbackServer::actingAs($this->operator)
        ->tool(CommentOnFeedback::class, ['number' => $item->id, 'body' => 'Looking into it.'])
        ->assertOk();

    $entries = FeedbackAuditEntry::all();
    expect($entries)->toHaveCount(1);
    expect($entries->first())
        ->token_id->toBe($this->token->accessToken->id)
        ->token_name->toBe('Roy Tanaka')
        ->owner_name->toBe('Support Operator')
        ->feedback_item_number->toBe($item->id)
        ->feedback_comment_id->toBe($item->comments()->sole()->id)
        ->old_status->toBeNull()
        ->new_status->toBeNull()
        ->created_at->not->toBeNull();
});

it('writes no audit row for a comment posted on the website', function () {
    $item = FeedbackItem::factory()->create();

    $this->actingAs($this->operator)
        ->post("/feedback/{$item->id}/comments", ['tester_name' => 'Sam', 'body' => 'From the site.'])
        ->assertSessionHasNoErrors();

    expect($item->comments()->count())->toBe(1);
    expect(FeedbackAuditEntry::count())->toBe(0);
});

it('refuses an item that doesn’t exist, and saves nothing', function () {
    FeedbackServer::actingAs($this->operator)
        ->tool(CommentOnFeedback::class, ['number' => 999, 'body' => 'Hello?'])
        ->assertHasErrors(['No Feedback item #999.']);

    expect(FeedbackAuditEntry::count())->toBe(0);
    Mail::assertNothingSent();
});

it('refuses an empty comment', function () {
    $item = FeedbackItem::factory()->create();

    FeedbackServer::actingAs($this->operator)
        ->tool(CommentOnFeedback::class, ['number' => $item->id, 'body' => ''])
        ->assertHasErrors();

    expect($item->comments()->count())->toBe(0);
});

it('posts a comment through the endpoint with a Feedback token, signed and audited', function () {
    $item = FeedbackItem::factory()->create();
    $item->follow('pat@example.com', 'en');
    $plain = $this->operator->createToken('Roy Tanaka (laptop)', ['feedback'])->plainTextToken;

    $this->postJson('/mcp/feedback', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'comment_on_feedback', 'arguments' => ['number' => $item->id, 'body' => 'Over HTTP.']],
    ], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$plain}"])
        ->assertOk()
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.comment.tester_name', 'Roy Tanaka (laptop)');

    expect(FeedbackAuditEntry::sole())
        ->token_name->toBe('Roy Tanaka (laptop)')
        ->owner_name->toBe('Support Operator');
    Mail::assertSent(FeedbackCommentPosted::class, fn (FeedbackCommentPosted $mail) => $mail->hasTo('pat@example.com'));
});
