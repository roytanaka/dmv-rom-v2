<?php

use App\Models\Member;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Route;

/*
 * The Feature flag MCP endpoint's door (#1088, ADR-0042 §11). Every request needs a Flags
 * token: a Sanctum token with the `flags` ability whose owner passes `isSupportOperator()`
 * on the request, read directly and never through a Gate (as ADR-0041 §3). The endpoint is
 * its own server, apart from the feedback server, and both run in production.
 *
 * Asserted from outside: plain HTTP requests carrying a JSON-RPC `tools/list` body.
 */

function listToolsOnFlagsMcp($test, ?string $token = null, string $path = '/mcp/flags')
{
    $headers = ['Accept' => 'application/json, text/event-stream'];

    if ($token !== null) {
        $headers['Authorization'] = "Bearer {$token}";
    }

    return $test->postJson($path, ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], $headers);
}

/** Rebuild the routes from routes/ai.php as they would be in this environment. */
function reloadAiRoutesIn(string $environment): void
{
    app()->detectEnvironment(fn () => $environment);

    app('router')->setRoutes(new RouteCollection);
    Route::group([], base_path('routes/ai.php'));
    app('router')->getRoutes()->refreshNameLookups();
}

it('lets the Support-operator in with a Flags token', function () {
    $token = Member::factory()->operator()->create()->createToken('Roy Tanaka', ['flags'])->plainTextToken;

    listToolsOnFlagsMcp($this, $token)
        ->assertOk()
        ->assertJsonPath('result.tools.0.name', 'list_flags')
        ->assertJsonPath('result.tools.1.name', 'switch_flag');
});

it('refuses a request with no token', function () {
    listToolsOnFlagsMcp($this)->assertUnauthorized();
});

it('refuses a revoked token', function () {
    $token = Member::factory()->operator()->create()->createToken('Roy Tanaka', ['flags']);
    $token->accessToken->delete();

    listToolsOnFlagsMcp($this, $token->plainTextToken)->assertUnauthorized();
});

it('refuses a token without the flags ability, a Feedback token included', function () {
    $token = Member::factory()->operator()->create()->createToken('Roy Tanaka', ['feedback'])->plainTextToken;

    listToolsOnFlagsMcp($this, $token)->assertForbidden();
});

it('refuses a token whose owner lost the Support-operator marker', function () {
    $member = Member::factory()->operator()->create();
    $token = $member->createToken('Roy Tanaka', ['flags'])->plainTextToken;

    $member->support_operator = false;
    $member->save();

    listToolsOnFlagsMcp($this, $token)->assertForbidden();
});

it('refuses a super-tier Member who is not the Support-operator', function () {
    $token = Member::factory()->superTier()->create()->createToken('Exec', ['flags'])->plainTextToken;

    listToolsOnFlagsMcp($this, $token)->assertForbidden();
});

it('does not let a Flags token into the feedback endpoint', function () {
    $this->migrateFeedbackDatabase();
    $token = Member::factory()->operator()->create()->createToken('Roy Tanaka', ['flags'])->plainTextToken;

    listToolsOnFlagsMcp($this, $token, '/mcp/feedback')->assertForbidden();
});

// --- Production ---------------------------------------------------------------

it('registers the flags and feedback endpoints in production', function () {
    reloadAiRoutesIn('production');

    expect(Route::has('mcp.flags'))->toBeTrue()
        ->and(Route::has('mcp.feedback'))->toBeTrue();
});

it('serves the flag tools in production, and keeps each token to its own endpoint', function () {
    $this->migrateFeedbackDatabase();
    $member = Member::factory()->operator()->create();
    $flags = $member->createToken('Roy Tanaka', ['flags'])->plainTextToken;
    $feedback = $member->createToken('Roy Tanaka', ['feedback'])->plainTextToken;

    reloadAiRoutesIn('production');

    listToolsOnFlagsMcp($this, $flags)->assertOk()->assertJsonPath('result.tools.0.name', 'list_flags');
    app('auth')->forgetGuards();
    listToolsOnFlagsMcp($this, $feedback)->assertForbidden();
    app('auth')->forgetGuards();
    listToolsOnFlagsMcp($this, $flags, '/mcp/feedback')->assertForbidden();
});
