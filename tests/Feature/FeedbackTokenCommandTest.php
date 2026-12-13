<?php

use App\Models\Member;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\PersonalAccessToken;

/*
 * The Feedback token commands (#1032, ADR-0041). `feedback:token` creates a Feedback token
 * for a Support-operator by email, signed with a name that defaults to their full name,
 * prints it once and stores only its hash. `feedback:tokens` lists tokens and revokes one.
 *
 * Asserted from outside: the command's exit code and output, and whether the printed token
 * opens the MCP endpoint.
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
});

function callFeedbackMcp($test, string $token)
{
    // Each real request boots fresh; the test app keeps guards, which remember the user.
    app('auth')->forgetGuards();

    return $test->postJson('/mcp/feedback', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], [
        'Accept' => 'application/json, text/event-stream',
        'Authorization' => "Bearer {$token}",
    ]);
}

/** Run `feedback:token` and return the printed token (the output's last line). */
function createFeedbackToken(array $arguments): string
{
    expect(Artisan::call('feedback:token', $arguments))->toBe(0);

    return trim(collect(explode("\n", trim(Artisan::output())))->last());
}

it('creates a Feedback token that opens the endpoint, signed with the full name by default', function () {
    Member::factory()->operator()->create(['email' => 'op@example.test', 'first_name' => 'Support', 'last_name' => 'Operator']);

    $plain = createFeedbackToken(['email' => 'op@example.test']);

    callFeedbackMcp($this, $plain)->assertOk();

    $stored = PersonalAccessToken::sole();
    expect($stored->name)->toBe('Support Operator')
        ->and($stored->abilities)->toBe(['feedback'])
        ->and($stored->expires_at)->toBeNull()
        ->and($stored->token)->not->toBe($plain)
        ->and($plain)->not->toContain($stored->token);
});

it('takes a signing name', function () {
    Member::factory()->operator()->create(['email' => 'op@example.test']);

    createFeedbackToken(['email' => 'op@example.test', '--name' => 'Roy Tanaka']);

    expect(PersonalAccessToken::sole()->name)->toBe('Roy Tanaka');
});

it('refuses a Member without the Support-operator marker', function () {
    Member::factory()->superTier()->create(['email' => 'exec@example.test']);

    $this->artisan('feedback:token', ['email' => 'exec@example.test'])
        ->expectsOutputToContain('not a Support-operator')
        ->assertFailed();

    expect(PersonalAccessToken::count())->toBe(0);
});

it('refuses an unknown email', function () {
    $this->artisan('feedback:token', ['email' => 'nobody@example.test'])
        ->expectsOutputToContain('No Member')
        ->assertFailed();
});

it('lists Feedback tokens without showing them', function () {
    Member::factory()->operator()->create(['email' => 'op@example.test']);
    $plain = createFeedbackToken(['email' => 'op@example.test', '--name' => 'Roy Tanaka']);

    $this->artisan('feedback:tokens')
        ->expectsOutputToContain('Roy Tanaka | op@example.test')
        ->doesntExpectOutputToContain(explode('|', $plain)[1])
        ->assertSuccessful();
});

it('revokes a token, which stops it at once', function () {
    Member::factory()->operator()->create(['email' => 'op@example.test']);
    $plain = createFeedbackToken(['email' => 'op@example.test']);
    callFeedbackMcp($this, $plain)->assertOk();

    $this->artisan('feedback:tokens', ['--revoke' => PersonalAccessToken::sole()->id])
        ->assertSuccessful();

    expect(PersonalAccessToken::count())->toBe(0);
    callFeedbackMcp($this, $plain)->assertUnauthorized();
});

it('says so when revoking a token that does not exist', function () {
    $this->artisan('feedback:tokens', ['--revoke' => 999])
        ->expectsOutputToContain('No Feedback token')
        ->assertFailed();
});
