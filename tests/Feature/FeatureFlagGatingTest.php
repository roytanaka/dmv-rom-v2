<?php

use App\Actions\SwitchFlag;
use App\Enums\FlagSwitchChannel;
use App\Enums\MembershipStatus;
use App\Features\FlagStatusPage;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Support\Flags\FlagTarget;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Feature flags gate a screen (#1086, ADR-0042 §10). The example flag, `flag-status-page`,
 * hides the super-tier Flag status page. Asserted from outside: the route's status and the
 * `flags` shared prop. Switching goes through the one switch action the command and the
 * MCP tool share.
 */

function switchFlag(bool $on, ?FlagTarget $target = null): void
{
    app(SwitchFlag::class)->handle('flag-status-page', $on, $target ?? FlagTarget::everyone(), actor: 'test', channel: FlagSwitchChannel::Command);
}

function flaggedGroupMember(Group $group, MembershipStatus $status = MembershipStatus::Full): Member
{
    $member = Member::factory()->superTier()->create();
    GroupMember::factory()->status($status)->create(['group_id' => $group->id, 'member_id' => $member->id]);

    return $member;
}

it('answers 404 and leaves the flag out of props when it is off for the Member', function () {
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/flag-status')->assertNotFound();
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('flags', []));
});

it('opens the page and lists the flag when it is on for that Member', function () {
    $member = Member::factory()->superTier()->create(['email' => 'pres@example.test']);
    $other = Member::factory()->superTier()->create();
    switchFlag(true, FlagTarget::members(['pres@example.test']));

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
    switchFlag(true, FlagTarget::members(['pres@example.test']));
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
        ->assertInertia(fn (Assert $page) => $page->where('flags', ['communications', 'flag-status-page']));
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
        // Sorted by name: the communications flag (#1160) comes first.
        ->has('rows', 2)
        ->where('rows.1.name', 'flag-status-page')
        ->where('rows.1.cleanupIssue', FlagStatusPage::CLEANUP_ISSUE)
        ->where('rows.1.everyone', true)
        ->where('issuesUrl', config('app.issues_url')));
});

it('opens the page for the Members of a Group it is on for, and no one else', function () {
    $officers = Group::factory()->create(['name' => 'Officers']);
    $other = Group::factory()->create(['name' => 'Wayfinders']);
    $officer = flaggedGroupMember($officers);
    $outsider = flaggedGroupMember($other);
    switchFlag(true, FlagTarget::groups(['Officers']));

    $this->actingAs($officer);
    $this->get('/flag-status')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('flags', ['flag-status-page']));

    $this->actingAs($outsider);
    $this->get('/flag-status')->assertNotFound();
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('flags', []));
});

it('is on for a Member of any one of the listed Groups', function () {
    Group::factory()->create(['name' => 'Officers']);
    $wayfinders = Group::factory()->create(['name' => 'Wayfinders']);
    switchFlag(true, FlagTarget::groups(['Officers', 'Wayfinders']));

    $this->actingAs(flaggedGroupMember($wayfinders));
    $this->get('/flag-status')->assertOk();
});

it('follows the Group membership rules: on leave is in, departed is out', function (MembershipStatus $status, bool $on) {
    $officers = Group::factory()->create(['name' => 'Officers']);
    switchFlag(true, FlagTarget::groups(['Officers']));

    $this->actingAs(flaggedGroupMember($officers, $status));
    $on ? $this->get('/flag-status')->assertOk() : $this->get('/flag-status')->assertNotFound();
})->with([
    'full' => [MembershipStatus::Full, true],
    'on leave' => [MembershipStatus::Loa, true],
    'resigned' => [MembershipStatus::Resigned, false],
    'deceased' => [MembershipStatus::Deceased, false],
]);

it('turns off for a Group when switched off for it, and for all when off for everyone', function () {
    $officers = Group::factory()->create(['name' => 'Officers']);
    $officer = flaggedGroupMember($officers);

    switchFlag(true, FlagTarget::groups(['Officers']));
    switchFlag(false, FlagTarget::groups(['Officers']));
    $this->actingAs($officer);
    $this->get('/flag-status')->assertNotFound();

    switchFlag(true, FlagTarget::groups(['Officers']));
    switchFlag(false);
    $this->get('/flag-status')->assertNotFound();
});

it('lists the Groups a flag is on for on the page', function () {
    $officers = Group::factory()->create(['name' => 'Officers']);
    switchFlag(true, FlagTarget::groups(['Officers']));
    $this->actingAs(flaggedGroupMember($officers));

    $this->get('/flag-status')->assertInertia(fn (Assert $page) => $page
        ->where('rows.1.everyone', false)
        ->where('rows.1.groups', ['Officers']));
});
