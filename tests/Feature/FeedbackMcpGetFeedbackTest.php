<?php

use App\Enums\FeedbackStatus;
use App\Enums\FeedbackType;
use App\Mcp\Servers\FeedbackServer;
use App\Mcp\Tools\GetFeedback;
use App\Models\FeedbackComment;
use App\Models\FeedbackCommentImage;
use App\Models\FeedbackItem;
use App\Models\FeedbackScreenshot;
use App\Models\Member;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
 * The `get_feedback` MCP tool (#1032, ADR-0041): one Feedback item by number, with its
 * message, captured context, status, every comment oldest first, and every image from its
 * screenshots and its comments as MCP image content, as stored.
 *
 * Driven through laravel/mcp's testing helpers, acting as the Support-operator (the
 * endpoint's door is covered in FeedbackMcpAuthTest).
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
    Storage::fake('local');
    $this->operator = Member::factory()->operator()->create();
});

it('returns the item with its message, status and captured context', function () {
    $item = FeedbackItem::factory()->create([
        'tester_name' => 'Ada Tester',
        'type' => FeedbackType::Bug,
        'message' => 'The Save button does nothing.',
        'page_url' => '/volunteers/12',
        'route_name' => 'volunteers.show',
        'locale' => 'fr',
        'user_agent' => 'Mozilla/5.0 Firefox',
        'viewport_width' => 1280,
        'viewport_height' => 800,
        'member_name' => 'Pat Persona',
        'member_email' => 'pat@example.test',
        'impersonator_name' => 'Op Erator',
        'app_version' => '0.4.1+a2b699e',
        'feature_flags' => ['flag-status-page'],
    ]);
    $item->status = FeedbackStatus::Confirmed;
    $item->save();

    FeedbackServer::actingAs($this->operator)
        ->tool(GetFeedback::class, ['number' => $item->id])
        ->assertOk()
        ->assertHasNoErrors()
        ->assertSee('The Save button does nothing.')
        ->assertStructuredContentPaths([
            'item.number' => $item->id,
            'item.tester_name' => 'Ada Tester',
            'item.type' => 'bug',
            'item.status' => 'confirmed',
            'item.message' => 'The Save button does nothing.',
            'item.page_url' => '/volunteers/12',
            'item.page_name' => 'volunteers.show',
            'item.language' => 'fr',
            'item.browser' => 'Mozilla/5.0 Firefox',
            'item.screen_width' => 1280,
            'item.screen_height' => 800,
            'item.member_name' => 'Pat Persona',
            'item.member_email' => 'pat@example.test',
            'item.impersonator_name' => 'Op Erator',
            'item.app_version' => '0.4.1+a2b699e',
            'item.feature_flags' => ['flag-status-page'],
        ]);
});

it('returns every comment, oldest first', function () {
    $item = FeedbackItem::factory()->create();
    FeedbackComment::factory()->for($item)->create(['tester_name' => 'Second', 'body' => 'Later reply', 'created_at' => Carbon::parse('2026-12-02 10:00')]);
    FeedbackComment::factory()->for($item)->create(['tester_name' => 'First', 'body' => 'Earlier reply', 'created_at' => Carbon::parse('2026-12-01 10:00')]);
    FeedbackComment::factory()->create(['body' => 'On another item']);

    FeedbackServer::actingAs($this->operator)
        ->tool(GetFeedback::class, ['number' => $item->id])
        ->assertOk()
        ->assertStructuredContentCount(2, 'comments')
        ->assertStructuredContentPaths([
            'comments.0.tester_name' => 'First',
            'comments.0.body' => 'Earlier reply',
            'comments.1.tester_name' => 'Second',
            'comments.1.body' => 'Later reply',
        ])
        ->assertDontSee('On another item');
});

it('returns every image from the screenshots and the comments, as stored', function () {
    $item = FeedbackItem::factory()->create();
    $screenshot = FeedbackScreenshot::factory()->for($item)->create(['mime_type' => 'image/png']);
    Storage::disk('local')->put($screenshot->storage_path, 'screenshot-bytes');

    $comment = FeedbackComment::factory()->for($item)->create();
    $image = FeedbackCommentImage::factory()->for($comment)->create(['mime_type' => 'image/jpeg']);
    Storage::disk('local')->put($image->storage_path, 'comment-image-bytes');

    $other = FeedbackScreenshot::factory()->create();
    Storage::disk('local')->put($other->storage_path, 'other-item-bytes');

    FeedbackServer::actingAs($this->operator)
        ->tool(GetFeedback::class, ['number' => $item->id])
        ->assertOk()
        ->assertSee([base64_encode('screenshot-bytes'), base64_encode('comment-image-bytes')])
        ->assertDontSee(base64_encode('other-item-bytes'))
        ->assertStructuredContentCount(2, 'images')
        ->assertStructuredContentPaths([
            'images.0.source' => 'screenshot',
            'images.0.mime_type' => 'image/png',
            'images.1.source' => 'comment',
            'images.1.comment_id' => $comment->id,
            'images.1.mime_type' => 'image/jpeg',
        ]);
});

it('says so when there is no item with that number', function () {
    FeedbackServer::actingAs($this->operator)
        ->tool(GetFeedback::class, ['number' => 999])
        ->assertHasErrors(['No Feedback item #999.']);
});
