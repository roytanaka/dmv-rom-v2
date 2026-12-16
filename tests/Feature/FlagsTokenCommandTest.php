<?php

use App\Models\Member;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\PersonalAccessToken;

/*
 * The Flags token commands (#1088, ADR-0042 §11), mirroring the Feedback token commands.
 * `flags:token` creates a Flags token for a Support-operator by email, named for their full
 * name by default, prints it once and stores only its hash. `flags:tokens` lists Flags
 * tokens and revokes one.
 *
 * Asserted from outside: the command's exit code and output, and whether the printed token
 * opens the flag MCP endpoint.
 */

function callFlagsMcp($test, string $token)
{
    // Each real request boots fresh; the test app keeps guards, which remember the user.
    app('auth')->forgetGuards();

    return $test->postJson('/mcp/flags', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'], [
        'Accept' => 'application/json, text/event-stream',
        'Authorization' => "Bearer {$token}",
    ]);
}

/** Run `flags:token` and return the printed token (the output's last line). */
function createFlagsToken(array $arguments): string
{
    expect(Artisan::call('flags:token', $arguments))->toBe(0);

    return trim(collect(explode("\n", trim(Artisan::output())))->last());
}

it('creates a Flags token that opens the endpoint, named for the full name by default', function () {
    Member::factory()->operator()->create(['email' => 'op@example.test', 'first_name' => 'Support', 'last_name' => 'Operator']);

    $plain = createFlagsToken(['email' => 'op@example.test']);

    callFlagsMcp($this, $plain)->assertOk();

    $stored = PersonalAccessToken::sole();
    expect($stored->name)->toBe('Support Operator')
        ->and($stored->abilities)->toBe(['flags'])
        ->and($stored->expires_at)->toBeNull()
        ->and($plain)->not->toContain($stored->token);
});

it('takes a name', function () {
    Member::factory()->operator()->create(['email' => 'op@example.test']);

    createFlagsToken(['email' => 'op@example.test', '--name' => 'Roy Tanaka']);

    expect(PersonalAccessToken::sole()->name)->toBe('Roy Tanaka');
});

it('refuses a Member without the Support-operator marker', function () {
    Member::factory()->superTier()->create(['email' => 'exec@example.test']);

    $this->artisan('flags:token', ['email' => 'exec@example.test'])
        ->expectsOutputToContain('not a Support-operator')
        ->assertFailed();

    expect(PersonalAccessToken::count())->toBe(0);
});

it('refuses an unknown email', function () {
    $this->artisan('flags:token', ['email' => 'nobody@example.test'])
        ->expectsOutputToContain('No Member')
        ->assertFailed();
});

it('lists Flags tokens without showing them, and leaves out Feedback tokens', function () {
    $member = Member::factory()->operator()->create(['email' => 'op@example.test']);
    $member->createToken('Feedback signer', ['feedback']);
    $plain = createFlagsToken(['email' => 'op@example.test', '--name' => 'Roy Tanaka']);

    $this->artisan('flags:tokens')
        ->expectsOutputToContain('Roy Tanaka | op@example.test')
        ->doesntExpectOutputToContain('Feedback signer')
        ->doesntExpectOutputToContain(explode('|', $plain)[1])
        ->assertSuccessful();
});

it('revokes a token, which stops it at once', function () {
    Member::factory()->operator()->create(['email' => 'op@example.test']);
    $plain = createFlagsToken(['email' => 'op@example.test']);
    callFlagsMcp($this, $plain)->assertOk();

    $this->artisan('flags:tokens', ['--revoke' => PersonalAccessToken::sole()->id])
        ->assertSuccessful();

    expect(PersonalAccessToken::count())->toBe(0);
    callFlagsMcp($this, $plain)->assertUnauthorized();
});

it('says so when revoking a token that does not exist, or a Feedback token', function () {
    $feedback = Member::factory()->operator()->create()->createToken('Feedback signer', ['feedback']);

    $this->artisan('flags:tokens', ['--revoke' => 999])
        ->expectsOutputToContain('No Flags token')
        ->assertFailed();
    $this->artisan('flags:tokens', ['--revoke' => $feedback->accessToken->id])
        ->expectsOutputToContain('No Flags token')
        ->assertFailed();

    expect(PersonalAccessToken::count())->toBe(1);
});
