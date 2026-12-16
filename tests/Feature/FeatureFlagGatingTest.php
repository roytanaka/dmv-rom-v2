<?php

use App\Actions\SwitchFlag;
use App\Enums\FlagSwitchChannel;
use App\Features\FlagStatusPage;
use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Feature flags gate a screen (#1086, ADR-0042 §10). The example flag, `flag-status-page`,
 * hides the super-tier Flag status page. Asserted from outside: the route's status and the
 * `flags` shared prop. Switching goes through the one switch action the command and the
 * MCP tool share.
 */

function switchFlag(bool $on, array $emails = []): void
{
    app(SwitchFlag::class)->handle('flag-status-page', $on, $emails, actor: 'test', channel: FlagSwitchChannel::Command);
}

it('answers 404 and leaves the flag out of props when it is off for the Member', function () {
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/flag-status')->assertNotFound();
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('flags', []));
});

it('opens the page and lists the flag when it is on for that Member', function () {
    $member = Member::factory()->superTier()->create(['email' => 'pres@example.test']);
    $other = Member::factory()->superTier()->create();
    switchFlag(true, ['pres@example.test']);

    $this->actingAs($member);
    $this->get('/flag-status')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('FlagStatus')->where('flags', ['flag-status-page']));

    $this->actingAs($other);
    $this->get('/flag-status')->assertNotFound();
});

it('opens the page for every Member when it is on for everyone', function () {
    switchFlag(true);
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/flag-status')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('flags', ['flag-status-page']));
});

it('hides it again when switched off for everyone', function () {
    Member::factory()->create(['email' => 'pres@example.test']);
    switchFlag(true);
    switchFlag(true, ['pres@example.test']);
    switchFlag(false);

    $this->actingAs(Member::where('email', 'pres@example.test')->sole());
    $this->get('/flag-status')->assertNotFound();
});

it('never grants authorization: a Member without the role still gets 403', function () {
    switchFlag(true);
    $this->actingAs(Member::factory()->create());

    $this->get('/flag-status')->assertForbidden();
});

it('resolves every flag on by default on staging', function () {
    app()->detectEnvironment(fn () => 'staging');
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/flag-status')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('flags', ['flag-status-page']));
});

it('lets a switch on staging turn a flag off', function () {
    app()->detectEnvironment(fn () => 'staging');
    switchFlag(false);
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/flag-status')->assertNotFound();
});

it('shares no flags with a guest', function () {
    switchFlag(true);

    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('flags', []));
});

it('lists the flags with their state on the page', function () {
    switchFlag(true);
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/flag-status')->assertInertia(fn (Assert $page) => $page
        ->has('rows', 1)
        ->where('rows.0.name', 'flag-status-page')
        ->where('rows.0.cleanupIssue', FlagStatusPage::CLEANUP_ISSUE)
        ->where('rows.0.everyone', true));
});
