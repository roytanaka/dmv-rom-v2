<?php

use App\Models\FeedbackItem;
use App\Models\Member;
use Database\Seeders\FeedbackTokenSeeder;
use Laravel\Sanctum\PersonalAccessToken;

/*
 * The staging Feedback token survives reseeds (#1037, ADR-0041 §6). Staging wipes the main
 * database on every deploy, so the seeder recreates the seeded Support-operator's token from
 * FEEDBACK_MCP_TOKEN (stored only as its hash), signed with FEEDBACK_MCP_NAME. Empty means
 * no token. Asserted from outside: seed, then call a tool over HTTP with the secret.
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
});

function getFeedbackWithSecret($test, string $secret, int $number)
{
    app('auth')->forgetGuards();

    return $test->postJson('/mcp/feedback', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'get_feedback', 'arguments' => ['number' => $number]],
    ], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$secret}"]);
}

it('recreates a working token from the env secret on every reseed', function () {
    $operator = Member::factory()->operator()->create();
    $item = FeedbackItem::factory()->create(['message' => 'Seen with the staging secret']);
    config([
        'services.feedback_mcp.token' => 'placeholder-staging-secret',
        'services.feedback_mcp.name' => 'Signing Name',
    ]);

    $this->seed(FeedbackTokenSeeder::class);
    $this->seed(FeedbackTokenSeeder::class);

    getFeedbackWithSecret($this, 'placeholder-staging-secret', $item->id)
        ->assertOk()
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.item.message', 'Seen with the staging secret');

    app('auth')->forgetGuards();
    $this->postJson('/mcp/feedback', [
        'jsonrpc' => '2.0',
        'id' => 2,
        'method' => 'tools/call',
        'params' => ['name' => 'comment_on_feedback', 'arguments' => ['number' => $item->id, 'body' => 'Looking into it']],
    ], ['Accept' => 'application/json, text/event-stream', 'Authorization' => 'Bearer placeholder-staging-secret'])
        ->assertOk()
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.comment.tester_name', 'Signing Name');

    $tokens = PersonalAccessToken::all();
    expect($tokens)->toHaveCount(1)
        ->and($tokens->first()->tokenable_id)->toBe($operator->id)
        ->and($tokens->first()->token)->not->toContain('placeholder-staging-secret');
});

it('signs with the operator\'s full name when no name is configured', function () {
    $operator = Member::factory()->operator()->create();
    config(['services.feedback_mcp.token' => 'placeholder-staging-secret', 'services.feedback_mcp.name' => '']);

    $this->seed(FeedbackTokenSeeder::class);

    expect(PersonalAccessToken::sole()->name)->toBe($operator->fullName());
});

it('creates no token when the secret is empty', function () {
    Member::factory()->operator()->create();
    $item = FeedbackItem::factory()->create();
    config(['services.feedback_mcp.token' => '', 'services.feedback_mcp.name' => 'Signing Name']);

    $this->seed(FeedbackTokenSeeder::class);

    expect(PersonalAccessToken::count())->toBe(0);
    getFeedbackWithSecret($this, 'placeholder-staging-secret', $item->id)->assertUnauthorized();
});

it('creates no token when there is no Support-operator', function () {
    Member::factory()->create();
    config(['services.feedback_mcp.token' => 'placeholder-staging-secret']);

    $this->seed(FeedbackTokenSeeder::class);

    expect(PersonalAccessToken::count())->toBe(0);
});
