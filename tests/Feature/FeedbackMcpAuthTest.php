<?php

use App\Models\FeedbackItem;
use App\Models\Member;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

/*
 * The feedback MCP endpoint's door (#1032, ADR-0041). Every request needs a Feedback
 * token: a Sanctum token with the `feedback` ability whose owner passes
 * `isSupportOperator()`, read directly and never through a Gate (ADR-0017 §5). The route
 * exists only in local and staging (and the test environment), and answers 404 in
 * production even when feedback is on there for Beta.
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

// --- Production hard-off (two-layer environment boundary) -------------------

it('does not register the endpoint in production (route layer)', function () {
    $this->app->detectEnvironment(fn () => 'production');

    $router = $this->app['router'];
    $router->setRoutes(new RouteCollection);
    Route::group([], base_path('routes/ai.php'));
    // Route::has reads the name lookup, which a fresh collection builds only on refresh.
    $router->getRoutes()->refreshNameLookups();

    expect(Route::has('mcp.flags'))->toBeTrue()
        ->and(Route::has('mcp.feedback'))->toBeFalse();
});

it('returns 404 from the endpoint in production, even with feedback on (middleware layer)', function () {
    $token = Member::factory()->operator()->create()->createToken('Roy Tanaka', ['feedback'])->plainTextToken;
    $this->app->detectEnvironment(fn () => 'production');

    listToolsOnFeedbackMcp($this, $token)->assertNotFound();
});
