<?php

use App\Models\FeedbackItem;
use App\Models\Member;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

/*
 * The feedback MCP endpoint's door (#1032, ADR-0041). Every request needs a Feedback
 * token: a Sanctum token with the `feedback` ability whose owner passes
 * `isSupportOperator()`, read directly and never through a Gate (ADR-0017 §5). The endpoint
 * runs in every environment, and the same door holds in production (Beta), where the items
 * hold real Member data.
 *
 * Asserted from outside: plain HTTP requests carrying a JSON-RPC `tools/list` body.
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
});

function listToolsOnFeedbackMcp($test, ?string $token = null)
{
    $headers = ['Accept' => 'application/json, text/event-stream'];

    if ($token !== null) {
        $headers['Authorization'] = "Bearer {$token}";
    }

    return $test->postJson('/mcp/feedback', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/list',
    ], $headers);
}

it('lets the Support-operator in with a Feedback token', function () {
    $token = Member::factory()->operator()->create()->createToken('Roy Tanaka', ['feedback'])->plainTextToken;

    listToolsOnFeedbackMcp($this, $token)
        ->assertOk()
        ->assertJsonPath('result.tools.0.name', 'get_feedback');
});

it('opens a Feedback item through the endpoint with a Feedback token', function () {
    $item = FeedbackItem::factory()->create(['message' => 'Opened over HTTP']);
    $token = Member::factory()->operator()->create()->createToken('Roy Tanaka', ['feedback'])->plainTextToken;

    $this->postJson('/mcp/feedback', [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'tools/call',
        'params' => ['name' => 'get_feedback', 'arguments' => ['number' => $item->id]],
    ], ['Accept' => 'application/json, text/event-stream', 'Authorization' => "Bearer {$token}"])
        ->assertOk()
        ->assertJsonPath('result.isError', false)
        ->assertJsonPath('result.structuredContent.item.message', 'Opened over HTTP');
});

it('refuses a request with no token', function () {
    listToolsOnFeedbackMcp($this)->assertUnauthorized();
});

it('refuses a token that is not a real token', function () {
    listToolsOnFeedbackMcp($this, '1|not-a-real-token')->assertUnauthorized();
});

it('refuses a revoked token', function () {
    $member = Member::factory()->operator()->create();
    $token = $member->createToken('Roy Tanaka', ['feedback']);
    $token->accessToken->delete();

    listToolsOnFeedbackMcp($this, $token->plainTextToken)->assertUnauthorized();
});

it('refuses a token without the feedback ability', function () {
    $token = Member::factory()->operator()->create()->createToken('Other', ['something-else'])->plainTextToken;

    listToolsOnFeedbackMcp($this, $token)->assertForbidden();
});

it('refuses a token whose owner lost the Support-operator marker', function () {
    $member = Member::factory()->operator()->create();
    $token = $member->createToken('Roy Tanaka', ['feedback'])->plainTextToken;

    $member->support_operator = false;
    $member->save();

    listToolsOnFeedbackMcp($this, $token)->assertForbidden();
});

it('refuses a super-tier Member who is not the Support-operator', function () {
    $token = Member::factory()->superTier()->create()->createToken('Exec', ['feedback'])->plainTextToken;

    listToolsOnFeedbackMcp($this, $token)->assertForbidden();
});

it('ignores a signed-in session: only a token opens the endpoint', function () {
    $this->actingAs(Member::factory()->operator()->create());

    listToolsOnFeedbackMcp($this)->assertUnauthorized();
});

// --- Production (Beta): the same door ---------------------------------------

/** Run as production, with the routes routes/ai.php registers there. */
function feedbackMcpInProduction(): void
{
    app()->detectEnvironment(fn () => 'production');

    app('router')->setRoutes(new RouteCollection);
    Route::group([], base_path('routes/ai.php'));
    app('router')->getRoutes()->refreshNameLookups();
}

it('lets the Support-operator in with a Feedback token in production', function () {
    $token = Member::factory()->operator()->create()->createToken('Roy Tanaka', ['feedback'])->plainTextToken;
    feedbackMcpInProduction();

    listToolsOnFeedbackMcp($this, $token)
        ->assertOk()
        ->assertJsonPath('result.tools.0.name', 'get_feedback');
});

it('refuses a request with no token in production', function () {
    feedbackMcpInProduction();

    listToolsOnFeedbackMcp($this)->assertUnauthorized();
});

it('refuses a super-tier Member who is not the Support-operator in production', function () {
    $token = Member::factory()->superTier()->create()->createToken('Exec', ['feedback'])->plainTextToken;
    feedbackMcpInProduction();

    listToolsOnFeedbackMcp($this, $token)->assertForbidden();
});
