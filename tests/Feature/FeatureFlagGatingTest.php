<?php

use App\Actions\SwitchFlag;
use App\Enums\FlagSwitchChannel;
use App\Enums\MembershipStatus;
use App\Features\FlagStatusPage;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Support\Flags\FlagTarget;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Feature flags gate a screen (#1086, ADR-0042 §10). The example flag, `flag-status-page`,
 * hides the super-tier Flag status page, the Site status row's Flags tab (#1171). Asserted
 * from outside: the route's status, the `flags` shared prop and the tabs the page is sent.
 * Switching goes through the one switch action the command and the MCP tool share.
 */

const FLAGS_TAB = '/officer/site-status/flags';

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

    $this->get(FLAGS_TAB)->assertNotFound();
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('flags', []));
});

it('opens the page and lists the flag when it is on for that Member', function () {
    $member = Member::factory()->superTier()->create(['email' => 'pres@example.test']);
    $other = Member::factory()->superTier()->create();
    switchFlag(true, FlagTarget::members(['pres@example.test']));

    $this->actingAs($member);
    $this->get(FLAGS_TAB)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('FlagStatus')->where('flags', ['flag-status-page']));

    $this->actingAs($other);
    $this->get(FLAGS_TAB)->assertNotFound();
});

it('opens the page for every Member when it is on for everyone', function () {
    switchFlag(true);
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get(FLAGS_TAB)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('flags', ['flag-status-page']));
});

it('hides it again when switched off for everyone', function () {
    Member::factory()->create(['email' => 'pres@example.test']);
    switchFlag(true);
    switchFlag(true, FlagTarget::members(['pres@example.test']));
    switchFlag(false);

    $this->actingAs(Member::where('email', 'pres@example.test')->sole());
    $this->get(FLAGS_TAB)->assertNotFound();
});

it('never grants authorization: a Member without the role still gets 403', function () {
    switchFlag(true);
    $this->actingAs(Member::factory()->create());

    $this->get(FLAGS_TAB)->assertForbidden();
});

it('resolves every flag on by default on staging', function () {
    app()->detectEnvironment(fn () => 'staging');
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get(FLAGS_TAB)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('flags', ['communications', 'flag-status-page', 'meetings', 'people-records']));
});

it('lets a switch on staging turn a flag off', function () {
    app()->detectEnvironment(fn () => 'staging');
    switchFlag(false);
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get(FLAGS_TAB)->assertNotFound();
});

it('shares no flags with a guest', function () {
    switchFlag(true);

    $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('flags', []));
});

it('lists the flags with their state on the page', function () {
    switchFlag(true);
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get(FLAGS_TAB)->assertInertia(fn (Assert $page) => $page
        // Sorted by name: the communications flag (#1160) comes first.
        ->has('rows', 4)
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
    $this->get(FLAGS_TAB)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('flags', ['flag-status-page']));

    $this->actingAs($outsider);
    $this->get(FLAGS_TAB)->assertNotFound();
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('flags', []));
});

it('is on for a Member of any one of the listed Groups', function () {
    Group::factory()->create(['name' => 'Officers']);
    $wayfinders = Group::factory()->create(['name' => 'Wayfinders']);
    switchFlag(true, FlagTarget::groups(['Officers', 'Wayfinders']));

    $this->actingAs(flaggedGroupMember($wayfinders));
    $this->get(FLAGS_TAB)->assertOk();
});

it('follows the Group membership rules: on leave is in, departed is out', function (MembershipStatus $status, bool $on) {
    $officers = Group::factory()->create(['name' => 'Officers']);
    switchFlag(true, FlagTarget::groups(['Officers']));

    $this->actingAs(flaggedGroupMember($officers, $status));
    $on ? $this->get(FLAGS_TAB)->assertOk() : $this->get(FLAGS_TAB)->assertNotFound();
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
    $this->get(FLAGS_TAB)->assertNotFound();

    switchFlag(true, FlagTarget::groups(['Officers']));
    switchFlag(false);
    $this->get(FLAGS_TAB)->assertNotFound();
});

it('lists the Groups a flag is on for on the page', function () {
    $officers = Group::factory()->create(['name' => 'Officers']);
    switchFlag(true, FlagTarget::groups(['Officers']));
    $this->actingAs(flaggedGroupMember($officers));

    $this->get(FLAGS_TAB)->assertInertia(fn (Assert $page) => $page
        ->where('rows.1.everyone', false)
        ->where('rows.1.groups', ['Officers']));
});

it('is the last Site status tab while the flag is on', function () {
    switchFlag(true);
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get(FLAGS_TAB)->assertInertia(fn (Assert $page) => $page
        ->component('FlagStatus')
        ->where('siteStatusTabs', [
            ['href' => '/officer/site-status', 'labelKey' => 'site_status.tab.mail'],
            ['href' => '/officer/site-status/help', 'labelKey' => 'site_status.tab.help'],
            ['href' => '/officer/site-status/downloads', 'labelKey' => 'site_status.tab.downloads'],
            ['href' => '/officer/site-status/flags', 'labelKey' => 'site_status.tab.flags'],
        ]));
});

it('is not sent as a Site status tab while the flag is off', function () {
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/officer/site-status')->assertInertia(fn (Assert $page) => $page
        ->where('siteStatusTabs', [
            ['href' => '/officer/site-status', 'labelKey' => 'site_status.tab.mail'],
            ['href' => '/officer/site-status/help', 'labelKey' => 'site_status.tab.help'],
            ['href' => '/officer/site-status/downloads', 'labelKey' => 'site_status.tab.downloads'],
        ]));
});

it('answers at the French address with French tab hrefs', function () {
    switchFlag(true);
    $member = Member::factory()->superTier()->create();

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->actingAs($member)
            ->get('/fr/officier/etat-du-site/indicateurs')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('FlagStatus')
                ->where('siteStatusTabs', fn ($tabs) => collect($tabs)->last()['href'] === '/fr/officier/etat-du-site/indicateurs'));
    });
});

it('refuses an ordinary Member at the French address too', function () {
    switchFlag(true);
    $member = Member::factory()->create();

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->actingAs($member)->get('/fr/officier/etat-du-site/indicateurs')->assertForbidden();
    });
});

it('has left its old address, with no redirect', function () {
    switchFlag(true);
    $this->actingAs(Member::factory()->superTier()->create());

    $this->get('/flag-status')->assertNotFound();
});

it('counts toward Site status only while the flag is on', function () {
    // A viewer granted only the Flags tab's ability: the bare address lands them on Flags while
    // the flag is on, and refuses them while it is off.
    Gate::define('view-flag-status', fn () => true);
    $this->actingAs(Member::factory()->create());

    $this->get('/officer/site-status')->assertForbidden();

    switchFlag(true);
    $this->get('/officer/site-status')->assertRedirect(FLAGS_TAB);
});
