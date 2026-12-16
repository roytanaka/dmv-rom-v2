<?php

use App\Mcp\Servers\FlagsServer;
use App\Mcp\Tools\ListFeatureFlags;
use App\Mcp\Tools\SwitchFeatureFlag;
use App\Models\FlagSwitch;
use App\Models\Group;
use App\Models\Member;

/*
 * The flag MCP tools (#1088, ADR-0042 §11). `list_flags` returns each flag and who it is on
 * for; `switch_flag` switches one for everyone, Member emails or Group names through the same
 * action as `flags:switch`, logging the switch with channel = mcp and the token owner as the
 * actor.
 */

beforeEach(function () {
    $this->operator = Member::factory()->operator()->create(['email' => 'op@example.test']);
    $this->operator->withAccessToken($this->operator->createToken('Roy Tanaka', ['flags'])->accessToken);
});

/** The flag-status-page entry from list_flags, as the assistant sees it. */
function listedStatusPageFlag(): array
{
    $flags = null;

    FlagsServer::actingAs(test()->operator)
        ->tool(ListFeatureFlags::class)
        ->assertOk()
        ->assertStructuredContent(function ($json) use (&$flags) {
            $flags = $json->toArray()['flags'];
            $json->etc();
        });

    return collect($flags)->firstWhere('name', 'flag-status-page');
}

it('lists each flag and who it is on for', function () {
    expect(listedStatusPageFlag())->toBe([
        'name' => 'flag-status-page',
        'cleanup_issue' => 1118,
        'everyone' => false,
        'members' => [],
        'groups' => [],
    ]);
});

it('switches a flag on for everyone and logs it with channel mcp', function () {
    FlagsServer::actingAs($this->operator)
        ->tool(SwitchFeatureFlag::class, ['flag' => 'flag-status-page', 'state' => 'on', 'everyone' => true])
        ->assertOk()
        ->assertHasNoErrors()
        ->assertSee('flag-status-page is now on for everyone.');

    expect(listedStatusPageFlag()['everyone'])->toBeTrue();

    $switch = FlagSwitch::sole();
    expect($switch->flag)->toBe('flag-status-page')
        ->and($switch->scope)->toBe('everyone')
        ->and($switch->on)->toBeTrue()
        ->and($switch->channel->value)->toBe('mcp')
        ->and($switch->actor)->toBe('op@example.test');
});

it('switches a flag on and off for Members by email', function () {
    Member::factory()->create(['email' => 'a@example.test']);
    Member::factory()->create(['email' => 'b@example.test']);

    FlagsServer::actingAs($this->operator)
        ->tool(SwitchFeatureFlag::class, ['flag' => 'flag-status-page', 'state' => 'on', 'members' => ['a@example.test', 'b@example.test']])
        ->assertHasNoErrors();
    FlagsServer::actingAs($this->operator)
        ->tool(SwitchFeatureFlag::class, ['flag' => 'flag-status-page', 'state' => 'off', 'members' => ['a@example.test']])
        ->assertHasNoErrors();

    expect(listedStatusPageFlag()['members'])->toBe(['b@example.test']);

    $last = FlagSwitch::latest('id')->first();
    expect($last->scope)->toBe('members')
        ->and($last->emails)->toBe(['a@example.test'])
        ->and($last->on)->toBeFalse()
        ->and($last->channel->value)->toBe('mcp')
        ->and(FlagSwitch::count())->toBe(2);
});

it('switches a flag on for Groups by name', function () {
    Group::factory()->create(['name' => 'Officers']);

    FlagsServer::actingAs($this->operator)
        ->tool(SwitchFeatureFlag::class, ['flag' => 'flag-status-page', 'state' => 'on', 'groups' => ['Officers']])
        ->assertHasNoErrors()
        ->assertSee('flag-status-page is now on for the Groups Officers.');

    expect(listedStatusPageFlag()['groups'])->toBe(['Officers']);
    expect(FlagSwitch::sole())
        ->scope->toBe('groups')
        ->groups->toBe(['Officers'])
        ->channel->value->toBe('mcp');
});

it('refuses an unknown flag, an unknown email or an unknown Group, and switches nothing', function (array $arguments, string $message) {
    FlagsServer::actingAs($this->operator)
        ->tool(SwitchFeatureFlag::class, $arguments)
        ->assertHasErrors([$message]);

    expect(FlagSwitch::count())->toBe(0);
})->with([
    'unknown flag' => [['flag' => 'no-such-flag', 'state' => 'on', 'everyone' => true], 'No flag named "no-such-flag".'],
    'unknown email' => [['flag' => 'flag-status-page', 'state' => 'on', 'members' => ['nobody@example.test']], 'No Member with email "nobody@example.test".'],
    'unknown Group' => [['flag' => 'flag-status-page', 'state' => 'on', 'groups' => ['Nobody']], 'No Group named "Nobody".'],
]);

it('needs exactly one target, so a forgotten list never switches everyone', function (array $target) {
    FlagsServer::actingAs($this->operator)
        ->tool(SwitchFeatureFlag::class, ['flag' => 'flag-status-page', 'state' => 'on', ...$target])
        ->assertHasErrors(['Give exactly one of everyone']);

    expect(FlagSwitch::count())->toBe(0);
})->with([
    'none' => [[]],
    'everyone and members' => [['everyone' => true, 'members' => ['op@example.test']]],
    'members and groups' => [['members' => ['op@example.test'], 'groups' => ['Officers']]],
]);
