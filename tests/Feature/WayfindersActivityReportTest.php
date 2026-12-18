<?php

use App\Enums\Role;
use App\Enums\StewardshipFunction;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\SignUp;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Wayfinders activity (#1152, spec #1147) — the org report that replaces Legacy's Project
 * Activity Report. For one month, each Member beside each Visitor Wayfinders Schedule they held
 * a Sign-up on, whatever the Schedule's state. Gated by viewOrgReports like the other org
 * reports. Exercised at the HTTP seam: status, Inertia props and the CSV body.
 *
 * Frozen on 15 January 2026, so the default month (last month, org clock) is December 2025.
 */
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-01-15 12:00:00', config('app.org_timezone')));
    $this->root = Group::factory()->create(['slug' => Group::ROOT_SLUG, 'name' => 'DMV']);
    $this->wayfinders = Group::factory()->create([
        'slug' => Group::WAYFINDERS_SLUG,
        'name' => 'Visitor Wayfinders',
        'parent_id' => $this->root->id,
        'has_scheduling' => true,
    ]);
});

/** A Member holding a Sign-up on a Shift of the Schedule, starting on the given org-clock day. */
function wayfindersSignUp(Member $member, Schedule $schedule, string $startsOn): SignUp
{
    $startsAt = CarbonImmutable::parse("$startsOn 10:00:00", config('app.org_timezone'));
    $shift = Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addHours(3),
    ]);

    return SignUp::factory()->create(['shift_id' => $shift->id, 'member_id' => $member->id]);
}

/** A Wayfinders Schedule with a fixed name. */
function wayfindersEvent(Group $group, string $name): Schedule
{
    return Schedule::factory()->create(['group_id' => $group->id, 'name' => $name]);
}

/** A Member of the given Group holding the given role. */
function wayfindersOfficer(Group $group, Role $role): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);

    return $member;
}

/** A Member of the Group that stewards member administration (Records). */
function wayfindersRecordsSteward(): Member
{
    $records = Group::factory()->create(['slug' => 'records-group']);
    $records->stewardships()->create(['function' => StewardshipFunction::MemberAdmin]);

    $member = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $records->id, 'member_id' => $member->id]);

    return $member;
}

function wayfindersReader(): Member
{
    return Member::factory()->superTier()->create();
}

it('lists a Member once per Schedule however many Shifts they held on it', function () {
    $ada = Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace']);
    $gala = wayfindersEvent($this->wayfinders, 'Winter Gala');
    wayfindersSignUp($ada, $gala, '2025-12-05');
    wayfindersSignUp($ada, $gala, '2025-12-06');

    $this->actingAs(wayfindersReader())
        ->get(route('hours.wayfinders-activity', ['month' => '2025-12']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('hours/WayfindersActivity')
            ->where('rows', [['member' => 'Lovelace, Ada', 'schedule' => 'Winter Gala']]));
});

it('counts a draft or closed Schedule, never another Group\'s, and only Shifts starting in the month', function () {
    $ada = Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace']);
    $draft = Schedule::factory()->draft()->create(['group_id' => $this->wayfinders->id, 'name' => 'Draft Night']);
    $closed = Schedule::factory()->past()->create(['group_id' => $this->wayfinders->id, 'name' => 'Closed Fair']);
    $elsewhere = wayfindersEvent(Group::factory()->create(['has_scheduling' => true]), 'Other Group December');
    $nextMonth = wayfindersEvent($this->wayfinders, 'New Year Open House');
    wayfindersSignUp($ada, $draft, '2025-12-10');
    wayfindersSignUp($ada, $closed, '2025-12-01');
    wayfindersSignUp($ada, $elsewhere, '2025-12-10');
    wayfindersSignUp($ada, $nextMonth, '2026-01-01');

    $this->actingAs(wayfindersReader())
        ->get(route('hours.wayfinders-activity', ['month' => '2025-12']))
        ->assertInertia(fn (Assert $page) => $page->where('rows', [
            ['member' => 'Lovelace, Ada', 'schedule' => 'Closed Fair'],
            ['member' => 'Lovelace, Ada', 'schedule' => 'Draft Night'],
        ]));
});

it('sorts by last name, first name, then Schedule', function () {
    $gala = wayfindersEvent($this->wayfinders, 'Winter Gala');
    $fair = wayfindersEvent($this->wayfinders, 'Book Fair');
    wayfindersSignUp(Member::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Brown']), $gala, '2025-12-05');
    $alan = Member::factory()->create(['first_name' => 'Alan', 'last_name' => 'Brown']);
    wayfindersSignUp($alan, $gala, '2025-12-05');
    wayfindersSignUp($alan, $fair, '2025-12-07');
    wayfindersSignUp(Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Adams']), $gala, '2025-12-05');

    $this->actingAs(wayfindersReader())
        ->get(route('hours.wayfinders-activity', ['month' => '2025-12']))
        ->assertInertia(fn (Assert $page) => $page->where('rows', [
            ['member' => 'Adams, Ada', 'schedule' => 'Winter Gala'],
            ['member' => 'Brown, Alan', 'schedule' => 'Book Fair'],
            ['member' => 'Brown, Alan', 'schedule' => 'Winter Gala'],
            ['member' => 'Brown, Zoe', 'schedule' => 'Winter Gala'],
        ]));
});

it('defaults to last month and moves to a picked month', function () {
    $ada = Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace']);
    wayfindersSignUp($ada, wayfindersEvent($this->wayfinders, 'December Event'), '2025-12-12');
    wayfindersSignUp($ada, wayfindersEvent($this->wayfinders, 'October Event'), '2025-10-12');

    $this->actingAs(wayfindersReader())
        ->get(route('hours.wayfinders-activity'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('month.value', '2025-12')
            ->where('rows', [['member' => 'Lovelace, Ada', 'schedule' => 'December Event']]));

    $this->get(route('hours.wayfinders-activity', ['month' => '2025-10']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('month.value', '2025-10')
            ->where('rows', [['member' => 'Lovelace, Ada', 'schedule' => 'October Event']]));
});

it('offers every month from now back to the earliest Wayfinders Sign-up', function () {
    wayfindersSignUp(Member::factory()->create(), wayfindersEvent($this->wayfinders, 'Autumn Event'), '2025-10-20');
    // Another Group's older Sign-up does not stretch the list.
    wayfindersSignUp(Member::factory()->create(), wayfindersEvent(Group::factory()->create(), 'Old Elsewhere'), '2024-01-20');

    $this->actingAs(wayfindersReader())
        ->get(route('hours.wayfinders-activity'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('months', [
                ['value' => '2026-01', 'month' => '2026-01-01'],
                ['value' => '2025-12', 'month' => '2025-12-01'],
                ['value' => '2025-11', 'month' => '2025-11-01'],
                ['value' => '2025-10', 'month' => '2025-10-01'],
            ]));
});

it('reaches forward to a picked future month so the picker can show it', function () {
    $this->actingAs(wayfindersReader())
        ->get(route('hours.wayfinders-activity', ['month' => '2026-03']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('month.value', '2026-03')
            ->where('months', [
                ['value' => '2026-03', 'month' => '2026-03-01'],
                ['value' => '2026-02', 'month' => '2026-02-01'],
                ['value' => '2026-01', 'month' => '2026-01-01'],
            ]));
});

it('returns no rows for a month without Wayfinders Sign-ups', function () {
    $this->actingAs(wayfindersReader())
        ->get(route('hours.wayfinders-activity', ['month' => '2025-06']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('rows', []));
});

it('404s a malformed month', function (string $month) {
    $this->actingAs(wayfindersReader())
        ->get(route('hours.wayfinders-activity', ['month' => $month]))
        ->assertNotFound();
})->with(['202512', '2025-13', '2025-1', 'december', '']);

it('exports the same rows as a two-column CSV', function () {
    $gala = wayfindersEvent($this->wayfinders, 'Winter Gala');
    wayfindersSignUp(Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace']), $gala, '2025-12-05');
    wayfindersSignUp(Member::factory()->create(['first_name' => 'Alan', 'last_name' => 'Turing']), $gala, '2025-12-05');

    $response = $this->actingAs(wayfindersReader())->get(route('hours.wayfinders-activity.csv', ['month' => '2025-12']));

    $response->assertOk();
    expect($response->headers->get('content-disposition'))->toContain('wayfinders-activity-2025-12.csv');
    $csv = substr($response->streamedContent(), 3); // the UTF-8 BOM
    expect(array_map(fn (string $line) => str_getcsv($line, ',', '"', ''), explode("\n", trim($csv))))->toBe([
        ['Member', 'Schedule'],
        ['Lovelace, Ada', 'Winter Gala'],
        ['Turing, Alan', 'Winter Gala'],
    ]);
});

it('resolves under /fr/officier/rapports', function () {
    $reader = wayfindersReader();

    $this->withLocaleRoutes('fr', function () use ($reader) {
        $this->actingAs($reader)->get('/fr/officier/rapports/activite-wayfinders?month=2025-12')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('hours/WayfindersActivity')->where('locale', 'fr'));
        $this->actingAs($reader)->get('/fr/officier/rapports/activite-wayfinders.csv?month=2025-12')->assertOk();
    });
});

// --- Who may read it (the org reports' matrix) ------------------------------

it('opens for the DMV root\'s Chair, Secretary and Statistician', function (string $routeName, Role $role) {
    $this->actingAs(wayfindersOfficer($this->root, $role))->get(route($routeName))->assertOk();
})->with('wayfindersRoutes')->with([Role::Chair, Role::Secretary, Role::Statistician]);

it('opens for a Records steward and the super-tier', function (string $routeName) {
    $this->actingAs(wayfindersRecordsSteward())->get(route($routeName))->assertOk();
    $this->actingAs(Member::factory()->superTier()->create())->get(route($routeName))->assertOk();
})->with('wayfindersRoutes');

it('forbids an ordinary Member and the Chair of an ordinary Group', function (string $routeName) {
    $this->actingAs(Member::factory()->create())->get(route($routeName))->assertForbidden();
    $this->actingAs(wayfindersOfficer($this->wayfinders, Role::Chair))->get(route($routeName))->assertForbidden();
})->with('wayfindersRoutes');

it('sends a signed-out visitor to log in', function (string $routeName) {
    $this->get(route($routeName))->assertRedirect(route('login'));
})->with('wayfindersRoutes');

dataset('wayfindersRoutes', ['hours.wayfinders-activity', 'hours.wayfinders-activity.csv']);
