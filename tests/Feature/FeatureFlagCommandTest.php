<?php

use App\Models\FlagSwitch;
use App\Models\Group;
use App\Models\Member;
use Illuminate\Support\Facades\Artisan;

/*
 * The Feature flag commands (#1086, ADR-0042 §11). `flags:list` prints every flag with its
 * cleanup issue and who it is on for; `flags:switch` switches one on or off for everyone or
 * for Member emails, and logs the switch with channel = command.
 *
 * Asserted from outside: exit code, output, the list's state, and the switch-log row.
 */

function listFlags(): string
{
    Artisan::call('flags:list');

    return Artisan::output();
}

it('lists every flag as off for everyone by default', function () {
    $output = listFlags();

    expect($output)->toContain('flag-status-page')
        ->toContain('#1118')
        ->toContain('No one');
});

it('switches a flag on for everyone and logs it', function () {
    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'on', '--everyone' => true])
        ->expectsOutputToContain('flag-status-page is now on for everyone')
        ->assertSuccessful();

    expect(listFlags())->toContain('Everyone');

    $switch = FlagSwitch::sole();
    expect($switch->flag)->toBe('flag-status-page')
        ->and($switch->scope)->toBe('everyone')
        ->and($switch->on)->toBeTrue()
        ->and($switch->before)->toBe(['everyone' => false, 'members' => [], 'groups' => []])
        ->and($switch->after)->toBe(['everyone' => true, 'members' => [], 'groups' => []])
        ->and($switch->channel->value)->toBe('command')
        ->and($switch->actor)->not->toBe('')
        ->and($switch->created_at)->not->toBeNull();
});

it('switches a flag on and off for named Members', function () {
    $a = Member::factory()->create(['email' => 'a@example.test']);
    $b = Member::factory()->create(['email' => 'b@example.test']);

    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'on', 'emails' => ['a@example.test', 'b@example.test']])
        ->assertSuccessful();
    expect(listFlags())->toContain('a@example.test, b@example.test');

    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'off', 'emails' => ['a@example.test']])
        ->assertSuccessful();
    expect(listFlags())->toContain('b@example.test')->not->toContain('a@example.test');

    $last = FlagSwitch::latest('id')->first();
    expect($last->scope)->toBe('members')
        ->and($last->emails)->toBe(['a@example.test'])
        ->and($last->on)->toBeFalse()
        ->and($last->before)->toBe(['everyone' => false, 'members' => [$a->id, $b->id], 'groups' => []])
        ->and($last->after)->toBe(['everyone' => false, 'members' => [$b->id], 'groups' => []])
        ->and(FlagSwitch::count())->toBe(2);
});

it('refuses an unknown flag', function () {
    $this->artisan('flags:switch', ['flag' => 'no-such-flag', 'state' => 'on', '--everyone' => true])
        ->expectsOutputToContain('No flag named "no-such-flag"')
        ->assertFailed();

    expect(FlagSwitch::count())->toBe(0);
});

it('refuses an unknown email and switches no one', function () {
    Member::factory()->create(['email' => 'a@example.test']);

    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'on', 'emails' => ['a@example.test', 'ghost@example.test']])
        ->expectsOutputToContain('No Member with email "ghost@example.test"')
        ->assertFailed();

    expect(FlagSwitch::count())->toBe(0)
        ->and(listFlags())->not->toContain('a@example.test');
});

it('refuses a state other than on or off', function () {
    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'maybe', '--everyone' => true])
        ->assertFailed();
});

it('needs exactly one of --everyone, emails or --group', function () {
    Member::factory()->create(['email' => 'a@example.test']);
    Group::factory()->create(['name' => 'Officers']);

    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'on'])->assertFailed();
    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'on', '--everyone' => true, 'emails' => ['a@example.test']])->assertFailed();
    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'on', '--everyone' => true, '--group' => ['Officers']])->assertFailed();
    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'on', 'emails' => ['a@example.test'], '--group' => ['Officers']])->assertFailed();

    expect(FlagSwitch::count())->toBe(0);
});

it('switches a flag on and off for named Groups and logs the Group scope', function () {
    $officers = Group::factory()->create(['name' => 'Officers']);
    $wayfinders = Group::factory()->create(['name' => 'Visitor Wayfinders']);

    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'on', '--group' => ['Officers', 'Visitor Wayfinders']])
        ->expectsOutputToContain('flag-status-page is now on for the Groups Officers, Visitor Wayfinders')
        ->assertSuccessful();
    expect(listFlags())->toContain('Group: Officers')->toContain('Group: Visitor Wayfinders');

    $first = FlagSwitch::sole();
    expect($first->scope)->toBe('groups')
        ->and($first->groups)->toBe(['Officers', 'Visitor Wayfinders'])
        ->and($first->emails)->toBeNull()
        ->and($first->after)->toBe(['everyone' => false, 'members' => [], 'groups' => [$officers->id, $wayfinders->id]]);

    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'off', '--group' => ['Officers']])
        ->assertSuccessful();
    expect(listFlags())->toContain('Group: Visitor Wayfinders')->not->toContain('Group: Officers');

    $last = FlagSwitch::latest('id')->first();
    expect($last->scope)->toBe('groups')
        ->and($last->groups)->toBe(['Officers'])
        ->and($last->on)->toBeFalse()
        ->and($last->after)->toBe(['everyone' => false, 'members' => [], 'groups' => [$wayfinders->id]]);
});

it('refuses an unknown Group name and switches no one', function () {
    Group::factory()->create(['name' => 'Officers']);

    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'on', '--group' => ['Officers', 'Ghosts']])
        ->expectsOutputToContain('No Group named "Ghosts"')
        ->assertFailed();

    expect(FlagSwitch::count())->toBe(0)
        ->and(listFlags())->toContain('No one');
});

it('refuses a Group name more than one Group shares', function () {
    Group::factory()->count(2)->create(['name' => 'Officers']);

    $this->artisan('flags:switch', ['flag' => 'flag-status-page', 'state' => 'on', '--group' => ['Officers']])
        ->expectsOutputToContain('More than one Group is named "Officers"')
        ->assertFailed();

    expect(FlagSwitch::count())->toBe(0);
});
