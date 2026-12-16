<?php

use App\Enums\Role;
use App\Enums\ShiftAudience;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\HandlingObject;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftKind;
use App\Models\SignUp;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Group Scheduling tab — the Schedule read surface (#353, PRD #352, ADR-0021 §1).
 * Asserted at the Inertia prop seam (prior art: GroupMeetingsTest). The section is
 * org-open, present only when the Group runs scheduling. A draft is admin-only; a
 * published Schedule follows the Group's listing visibility. The section always shows
 * the list; only a permalink opens one Schedule.
 */

/**
 * Make a member of the given Group (Full standing, no role), optionally carrying a role.
 */
function schedulingMemberOf(Group $group, ?Role $role = null): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);

    if ($role !== null) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    return $member;
}

/**
 * A Group that runs scheduling and is listed org-wide (so a non-member can read its
 * published Schedules).
 */
function schedulingGroup(): Group
{
    return Group::factory()->program()->publicListing()->create();
}

// --- The section renders whenever scheduling is on --------------------------

it('renders the Scheduling tab with an empty state when the Group has no Schedules', function () {
    $group = schedulingGroup();

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('groups/Show')
            ->where('section', 'scheduling')
            ->where('scheduling.open', null)
            ->where('scheduling.schedules', []));
});

it('carries the manage-Reminders hint for a schedule admin', function () {
    // The Reminders card itself lives on the Settings tab (ADR-0027 §2, GroupSettingsTest).
    $group = schedulingGroup();

    $this->actingAs(schedulingMemberOf($group, role: Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page->where('can.manageReminders', true));
});

it('withholds the manage-Reminders hint from a plain member', function () {
    $group = schedulingGroup();

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page->where('can.manageReminders', false));
});

it('carries the manage hint for shift kinds but no maintenance lists (ADR-0027 §2)', function () {
    // The Shift kinds card lives on the Settings tab (GroupSettingsTest) and the Objects on their
    // own tab (ObjectsTabTest); the Scheduling section keeps only the lists its pickers read, on an
    // opened Schedule.
    $group = schedulingGroup();
    $group->update(['has_objects' => true]);
    ShiftKind::factory()->create(['group_id' => $group->id]);
    HandlingObject::factory()->create(['group_id' => $group->id]);

    $this->actingAs(schedulingMemberOf($group, role: Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageShiftKinds', true)
            ->missing('can.manageObjects')
            ->missing('group.shiftKinds')
            ->missing('group.objects')
            ->where('settings.shiftKinds', null)
            ->missing('settings.objects')
            ->where('scheduling.shift_kinds', [])
            ->where('scheduling.objects', []));
});

it('gives an opened Schedule only the active shift kinds and Objects (ADR-0027 §2)', function () {
    $group = schedulingGroup();
    $group->update(['has_objects' => true]);
    $kind = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Desk', 'sort_order' => 0]);
    ShiftKind::factory()->inactive()->create(['group_id' => $group->id, 'sort_order' => 1]);
    $object = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Ammonite']);
    HandlingObject::factory()->archived()->create(['group_id' => $group->id]);
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);

    $this->actingAs(schedulingMemberOf($group, role: Role::Scheduler))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.shift_kinds', [['id' => $kind->id, 'name' => 'Desk']])
            ->where('scheduling.objects', [['id' => $object->id, 'name' => 'Ammonite', 'status' => 'available']]));
});

it('404s the Scheduling section on a Group that does not run scheduling', function () {
    $group = Group::factory()->create(['has_scheduling' => false]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertNotFound();
});

it('leaves the scheduling prop empty on the Overview section', function () {
    $group = schedulingGroup();
    Schedule::factory()->create(['group_id' => $group->id]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.show', $group))
        ->assertInertia(fn (Assert $page) => $page->where('scheduling', ['schedules' => [], 'open' => null, 'roster' => [], 'shift_kinds' => [], 'audience_choices' => null, 'objects' => [], 'mine' => []]));
});

// --- Navigation: always the list, whatever the Group holds -------------------

it('lists a single current published Schedule rather than opening it', function () {
    // The section is an index, like every other section tab. One current published
    // Schedule used to open directly; it is now simply the only row in the list.
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'August 2026']);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open', null)
            ->has('scheduling.schedules', 1)
            ->where('scheduling.schedules.0.name', 'August 2026')
            ->where('scheduling.schedules.0.id', $schedule->id));
});

it('shows the list when two or more current published Schedules exist', function () {
    $group = schedulingGroup();
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'August 2026']);
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'September 2026', 'starts_on' => now()->addMonth()->startOfMonth(), 'ends_on' => now()->addMonth()->endOfMonth()]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open', null)
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->contains('August 2026')
                && $s->pluck('name')->contains('September 2026')));
});

it('leaves a Past Schedule out of the list (ADR-0037 §4)', function (?Role $role) {
    // The list holds current and upcoming Schedules only, for every reader — an officer
    // included, who reaches the Past Schedules through `?past=1` instead.
    $group = schedulingGroup();
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'August 2026']);
    Schedule::factory()->published()->past()->create(['group_id' => $group->id, 'name' => 'Last spring']);

    $this->actingAs(schedulingMemberOf($group, $role))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open', null)
            ->where('scheduling.showing_past', false)
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->all() === ['August 2026']));
})->with([
    'a plain member' => [null],
    'a Chair' => [Role::Chair],
    'a Scheduler' => [Role::Scheduler],
]);

// --- Past Schedules: the officer-only `?past=1` view (ADR-0037 §4) -----------

it('shows a past-view officer the Past Schedules only, newest end date first', function (Role $role) {
    $group = schedulingGroup();
    // Created out of order so entry order cannot pass the assertion by accident.
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Older past', 'starts_on' => now()->subMonths(4)->startOfMonth(), 'ends_on' => now()->subMonths(4)->endOfMonth()]);
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Current', 'starts_on' => now()->startOfMonth(), 'ends_on' => now()->endOfMonth()]);
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Recent past', 'starts_on' => now()->subMonth()->startOfMonth(), 'ends_on' => now()->subMonth()->endOfMonth()]);
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Upcoming', 'starts_on' => now()->addMonth()->startOfMonth(), 'ends_on' => now()->addMonth()->endOfMonth()]);

    $this->actingAs(schedulingMemberOf($group, $role))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling', 'past' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.viewPastSchedules', true)
            ->where('scheduling.showing_past', true)
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->all() === [
                'Recent past',
                'Older past',
            ]));
})->with([
    'a Chair' => [Role::Chair],
    'a Statistician' => [Role::Statistician],
    'a Scheduler' => [Role::Scheduler],
]);

it('shows the super-tier the Past Schedules without membership', function () {
    $group = schedulingGroup();
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'August 2026']);
    Schedule::factory()->published()->past()->create(['group_id' => $group->id, 'name' => 'Last spring']);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling', 'past' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.viewPastSchedules', true)
            ->where('scheduling.showing_past', true)
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->all() === ['Last spring']));
});

it('keeps a draft Past Schedule out of a Statistician\'s past view', function () {
    // The past view narrows by date only; each Schedule still passes its own `view` check,
    // and a Statistician is not a schedule admin, so a draft stays hidden.
    $group = schedulingGroup();
    Schedule::factory()->published()->past()->create(['group_id' => $group->id, 'name' => 'Published past']);
    Schedule::factory()->draft()->create(['group_id' => $group->id, 'name' => 'Draft past', 'starts_on' => now()->subMonths(3)->startOfMonth(), 'ends_on' => now()->subMonths(3)->endOfMonth()]);

    $this->actingAs(schedulingMemberOf($group, Role::Statistician))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling', 'past' => 1]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->all() === ['Published past']));
});

it('gives a plain member or a non-member the normal list for ?past=1', function (bool $isMember) {
    $group = schedulingGroup();
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'August 2026']);
    Schedule::factory()->published()->past()->create(['group_id' => $group->id, 'name' => 'Last spring']);
    $viewer = $isMember ? schedulingMemberOf($group) : Member::factory()->create();

    $this->actingAs($viewer)
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling', 'past' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.viewPastSchedules', false)
            ->where('scheduling.showing_past', false)
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->all() === ['August 2026']));
})->with([
    'a plain member' => [true],
    'a non-member' => [false],
]);

it('withholds the past-schedules hint from an officer of another Group', function () {
    $group = schedulingGroup();
    $elsewhere = schedulingGroup();

    $this->actingAs(schedulingMemberOf($elsewhere, Role::Chair))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page->where('can.viewPastSchedules', false));
});

it('opens a Past Schedule by permalink for a non-officer reader', function (bool $isMember) {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->past()->create(['group_id' => $group->id, 'name' => 'Last spring']);
    $viewer = $isMember ? schedulingMemberOf($group) : Member::factory()->create();

    $this->actingAs($viewer)
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.open.name', 'Last spring'));
})->with([
    'a plain member' => [true],
    'a non-member' => [false],
]);

it('shows a Scheduler their draft beside a current published Schedule', function () {
    // The case that used to branch: one current published Schedule plus a draft. The
    // draft is in the Scheduler's list, and nothing opens over the top of it.
    $group = schedulingGroup();
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Published August']);
    Schedule::factory()->draft()->create(['group_id' => $group->id, 'name' => 'Draft September']);

    $this->actingAs(schedulingMemberOf($group, Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open', null)
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->contains('Draft September')
                && $s->pluck('name')->contains('Published August')));
});

it('keeps a draft out of an ordinary Member\'s list beside a current published Schedule', function () {
    $group = schedulingGroup();
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Published August']);
    Schedule::factory()->draft()->create(['group_id' => $group->id, 'name' => 'Draft September']);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open', null)
            ->has('scheduling.schedules', 1)
            ->where('scheduling.schedules.0.name', 'Published August'));
});

// --- Draft audience ---------------------------------------------------------

it('hides a draft from an ordinary Member but shows it to a Scheduler in the list', function () {
    // Two published plus a draft: the draft is the only row that differs by viewer.
    $group = schedulingGroup();
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Pub A']);
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Pub B', 'starts_on' => now()->addMonth()->startOfMonth(), 'ends_on' => now()->addMonth()->endOfMonth()]);
    Schedule::factory()->draft()->create(['group_id' => $group->id, 'name' => 'Secret draft']);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.schedules', fn (Collection $s) => ! $s->pluck('name')->contains('Secret draft')));

    $this->actingAs(schedulingMemberOf($group, Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->contains('Secret draft')));
});

it('shows a draft to the super-tier without membership', function () {
    $group = schedulingGroup();
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Pub A']);
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Pub B', 'starts_on' => now()->addMonth()->startOfMonth(), 'ends_on' => now()->addMonth()->endOfMonth()]);
    Schedule::factory()->draft()->create(['group_id' => $group->id, 'name' => 'Secret draft']);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->contains('Secret draft')));
});

// --- Permalink: addressing a Schedule by id ---------------------------------

it('opens a specific Schedule by id via the permalink', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->past()->create(['group_id' => $group->id, 'name' => 'Last spring']);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('groups/Show')
            ->where('section', 'scheduling')
            ->where('scheduling.open.id', $schedule->id)
            ->where('scheduling.open.name', 'Last spring'));
});

it('404s a draft permalink for an ordinary Member but opens it for a Scheduler', function () {
    $group = schedulingGroup();
    $draft = Schedule::factory()->draft()->create(['group_id' => $group->id, 'name' => 'Work in progress']);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $draft->id]))
        ->assertNotFound();

    $this->actingAs(schedulingMemberOf($group, Role::Scheduler))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $draft->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.open.name', 'Work in progress'));
});

it('404s a permalink whose Schedule belongs to a different Group', function () {
    $group = schedulingGroup();
    $other = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $other->id]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertNotFound();
});

// --- Published-Schedule listing audience ------------------------------------

it('lets a non-member read a published Schedule on a Public Group', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Open month']);

    $this->actingAs(Member::factory()->create())
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.open.name', 'Open month'));
});

it('404s a Private Group Schedule for a non-member', function () {
    $group = Group::factory()->program()->privateListing()->create();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);

    $this->actingAs(Member::factory()->create())
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertNotFound();
});

it('lets a member read a Private Group published Schedule', function () {
    $group = Group::factory()->program()->privateListing()->create();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Members month']);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.open.name', 'Members month'));
});

// --- Ordering: current & upcoming, soonest first ---------------------------

it('orders the list soonest-first', function () {
    $group = schedulingGroup();
    // Created out of order so entry order cannot pass the assertion by accident.
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Later', 'starts_on' => now()->addMonths(2)->startOfMonth(), 'ends_on' => now()->addMonths(2)->endOfMonth()]);
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Current', 'starts_on' => now()->startOfMonth(), 'ends_on' => now()->endOfMonth()]);
    Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Upcoming', 'starts_on' => now()->addMonth()->startOfMonth(), 'ends_on' => now()->addMonth()->endOfMonth()]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->all() === [
                'Current',
                'Upcoming',
                'Later',
            ]));
});

// --- French route segment ---------------------------------------------------

it('resolves the French Schedule permalink twin /fr/groupes/{group}/horaire/{schedule}', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id, 'name' => 'Aout 2026']);
    $this->actingAs(schedulingMemberOf($group));

    $this->withLocaleRoutes('fr', function () use ($group, $schedule) {
        $this->get("/fr/groupes/{$group->slug}/horaire/{$schedule->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('groups/Show')
                ->where('locale', 'fr')
                ->where('scheduling.open.name', 'Aout 2026'));
    });
});

// --- The Agenda read surface: a Schedule's Shifts (#355, ADR-0021 §2) --------

it('opens a current Schedule at today and any other Schedule at its first day', function (string $startsOn, string $endsOn, string $opensOn) {
    $this->travelTo(CarbonImmutable::parse('2026-08-15 10:00:00'));
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create([
        'group_id' => $group->id,
        'starts_on' => $startsOn,
        'ends_on' => $endsOn,
    ]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open.today', '2026-08-15')
            ->where('scheduling.open.opens_on', $opensOn));
})->with([
    'current, began earlier' => ['2026-08-01', '2026-08-31', '2026-08-15'],
    'current, ends today' => ['2026-08-01', '2026-08-15', '2026-08-15'],
    'starts today' => ['2026-08-15', '2026-08-31', '2026-08-15'],
    'upcoming' => ['2026-09-01', '2026-09-30', '2026-09-01'],
    'past' => ['2026-07-01', '2026-07-31', '2026-07-01'],
]);

// --- Wall clock: today is the org's day, not the server's UTC day (#782) ------
// 21:00 in Toronto is already tomorrow in UTC. Summer (EDT) and winter (EST).

it('keeps a Schedule current through the evening of its last day', function (string $now, string $today) {
    $this->travelTo(CarbonImmutable::parse($now));
    $group = schedulingGroup();
    Schedule::factory()->published()->create([
        'group_id' => $group->id,
        'name' => 'Last day',
        'starts_on' => CarbonImmutable::parse($today)->subDays(10)->toDateString(),
        'ends_on' => $today,
    ]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.schedules', fn (Collection $s) => $s->pluck('name')->all() === ['Last day']));
})->with([
    'summer (EDT)' => ['2026-08-16 01:00:00', '2026-08-15'],
    'winter (EST)' => ['2026-01-16 02:00:00', '2026-01-15'],
]);

it('opens a current Schedule at the org date in the evening', function (string $now, string $today, string $startsOn, string $endsOn, string $opensOn) {
    $this->travelTo(CarbonImmutable::parse($now));
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create([
        'group_id' => $group->id,
        'starts_on' => $startsOn,
        'ends_on' => $endsOn,
    ]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open.today', $today)
            ->where('scheduling.open.opens_on', $opensOn));
})->with([
    'summer, began earlier' => ['2026-08-16 01:00:00', '2026-08-15', '2026-08-01', '2026-08-31', '2026-08-15'],
    'summer, ends today' => ['2026-08-16 01:00:00', '2026-08-15', '2026-08-01', '2026-08-15', '2026-08-15'],
    'summer, starts tomorrow' => ['2026-08-16 01:00:00', '2026-08-15', '2026-08-16', '2026-08-31', '2026-08-16'],
    'winter, began earlier' => ['2026-01-16 02:00:00', '2026-01-15', '2026-01-01', '2026-01-31', '2026-01-15'],
    'winter, ends today' => ['2026-01-16 02:00:00', '2026-01-15', '2026-01-01', '2026-01-15', '2026-01-15'],
    'winter, starts tomorrow' => ['2026-01-16 02:00:00', '2026-01-15', '2026-01-16', '2026-01-31', '2026-01-16'],
]);

it('lists an opened Schedule with an empty shifts array when it holds no Shifts', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.open.shifts', []));
});

it("exposes each Shift's date, times, capacity, taken-count and kind on the open Schedule", function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    $kind = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Highlights tour']);
    $shift = Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'shift_kind_id' => $kind->id,
        'capacity' => 3,
        'starts_at' => '2026-08-05 14:00:00',
        'ends_at' => '2026-08-05 17:00:00',
    ]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('scheduling.open.shifts', 1)
            ->where('scheduling.open.shifts.0.id', $shift->id)
            ->where('scheduling.open.shifts.0.capacity', 3)
            // No Sign-ups exist yet (#357), so every Shift reads as empty.
            ->where('scheduling.open.shifts.0.taken', 0)
            ->where('scheduling.open.shifts.0.kind', 'Highlights tour')
            ->where('scheduling.open.shifts.0.starts_at', fn (string $iso) => str_starts_with($iso, '2026-08-05'))
            ->where('scheduling.open.shifts.0.ends_at', fn (string $iso) => str_starts_with($iso, '2026-08-05')));
});

it('reads a kind-less Shift with a null kind', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    Shift::factory()->create(['schedule_id' => $schedule->id, 'shift_kind_id' => null]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.open.shifts.0.kind', null));
});

it('orders Shifts by start time within the Schedule', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    // Created out of order so the ordering cannot pass by insertion order.
    $afternoon = Shift::factory()->create(['schedule_id' => $schedule->id, 'starts_at' => '2026-08-05 14:00:00', 'ends_at' => '2026-08-05 16:00:00']);
    $morning = Shift::factory()->create(['schedule_id' => $schedule->id, 'starts_at' => '2026-08-05 09:00:00', 'ends_at' => '2026-08-05 11:00:00']);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open.shifts', fn (Collection $shifts) => $shifts->pluck('id')->all() === [$morning->id, $afternoon->id]));
});

// --- Shift authoring hints and fields (#356 front end, #381) ------------------
//
// The Shift authoring UI reads three additions to the payload: the per-Shift `can.update`
// / `can.delete` hints (mirroring the officer `can.assign`), each Shift's `audience` and
// `shift_kind_id` (so an edit round-trips the discovery filter and pre-selects the kind),
// and the Group's `shift_kinds` for the kind picker. The write seam itself is covered by
// tests/Feature/Authorization/ShiftTest.php; these assert only the read-side seam.

it('gives a schedule admin the per-Shift update and delete hints and the audience / kind fields', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    $kind = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Highlights tour']);
    Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'shift_kind_id' => $kind->id,
        'audience' => ShiftAudience::Open,
    ]);

    $this->actingAs(schedulingMemberOf($group, Role::Scheduler))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            // A schedule admin may edit and — at zero Sign-ups — delete this Shift.
            ->where('scheduling.open.shifts.0.can.update', true)
            ->where('scheduling.open.shifts.0.can.delete', true)
            // The audience and the chosen kind's id round-trip so an edit pre-fills both.
            ->where('scheduling.open.shifts.0.audience', 'open')
            ->where('scheduling.open.shifts.0.shift_kind_id', $kind->id));
});

it('withholds the update and delete hints from an ordinary reader', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    Shift::factory()->create(['schedule_id' => $schedule->id]);

    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open.shifts.0.can.update', false)
            ->where('scheduling.open.shifts.0.can.delete', false));
});

it('withholds the delete hint once a Shift has Sign-ups, keeping the edit hint', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id, 'capacity' => 2]);
    SignUp::factory()->create(['shift_id' => $shift->id, 'member_id' => schedulingMemberOf($group)->id]);

    $this->actingAs(schedulingMemberOf($group, Role::Scheduler))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            // Deletion is cancelling and cancelling is never silent — a seated Shift must be
            // emptied first (ADR-0021 §2), so the delete affordance hides while edit stays.
            ->where('scheduling.open.shifts.0.can.update', true)
            ->where('scheduling.open.shifts.0.can.delete', false));
});

it('ships the Group’s shift kinds to a schedule admin on an opened Schedule', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    $kind = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Highlights tour']);

    $this->actingAs(schedulingMemberOf($group, Role::Scheduler))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('scheduling.shift_kinds', 1)
            ->where('scheduling.shift_kinds.0.id', $kind->id)
            ->where('scheduling.shift_kinds.0.name', 'Highlights tour'));
});

it('leaves the Group’s group-tour kind out of the pickers on an ordinary Schedule (#1003)', function () {
    $group = schedulingGroup();
    $desk = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Desk', 'sort_order' => 0]);
    $groupTour = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Group tour', 'sort_order' => 1]);
    $group->update(['group_tour_shift_kind_id' => $groupTour->id]);
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);

    $this->actingAs(schedulingMemberOf($group, Role::Scheduler))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.shift_kinds', [['id' => $desk->id, 'name' => 'Desk']]));
});

it('keeps the group-tour kind in the pickers on a group-tour Schedule (#1003)', function () {
    $group = schedulingGroup();
    $groupTour = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Group tour']);
    $group->update(['group_tour_shift_kind_id' => $groupTour->id]);
    $schedule = Schedule::factory()->published()->create([
        'group_id' => $group->id,
        'group_tour_month' => now()->startOfMonth()->toDateString(),
    ]);

    $this->actingAs(schedulingMemberOf($group, Role::Scheduler))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.shift_kinds', [['id' => $groupTour->id, 'name' => 'Group tour']]));
});

it('withholds the shift kinds from an ordinary reader and on the list view', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    ShiftKind::factory()->create(['group_id' => $group->id]);

    // An ordinary reader on the opened Schedule authors nothing, so gets no kinds.
    $this->actingAs(schedulingMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.shift_kinds', []));

    // The list view offers no shift form, so it carries no kinds even for an admin.
    $this->actingAs(schedulingMemberOf($group, Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.shift_kinds', []));
});

// --- Bulk-create / bulk-delete report reaches the page (#362 front end) --------
//
// A bulk run is N single writes plus a report: `ShiftController::bulkStore` / `bulkDestroy`
// flash the counts and every skipped row with `back()->with('shiftsBulk', …)`. For the
// Scheduler to read that report it has to survive the Inertia redirect, so
// `HandleInertiaRequests` shares a `flash` prop and the report rides into the next page's
// props. The write seam itself is covered by tests/Feature/Authorization/ShiftTest.php;
// this asserts only that the report reaches the page.

it('carries the bulk-create report into the page props via the shared flash prop', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create([
        'group_id' => $group->id,
        'starts_on' => '2026-08-01',
        'ends_on' => '2026-08-31',
    ]);
    $scheduler = schedulingMemberOf($group, Role::Scheduler);

    // Every Monday from August into the first week of September: the five August Mondays
    // are written, and the September Monday (Sept 7) falls outside the range and is skipped.
    $this->actingAs($scheduler)->post(route('shifts.bulk-store', $schedule), [
        'times' => [['starts_time' => '10:00', 'ends_time' => '13:00']],
        'days_of_week' => [1],
        'from_date' => '2026-08-01',
        'to_date' => '2026-09-07',
    ]);

    // The report rides the redirect into the opened Schedule's props as a flash prop.
    $this->actingAs($scheduler)
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('flash.shiftsBulk.created', 5)
            ->has('flash.shiftsBulk.skipped', 1)
            ->where('flash.shiftsBulk.skipped.0.reason', 'group.scheduling_panel.bulk.skipped_outside_range'));
});

it('carries the bulk Change kind report into the page props (#1097)', function () {
    $this->travelTo('2026-07-15 09:00:00');
    $group = schedulingGroup();
    $old = ShiftKind::factory()->create(['group_id' => $group->id]);
    $new = ShiftKind::factory()->create(['group_id' => $group->id]);
    $schedule = Schedule::factory()->published()->create([
        'group_id' => $group->id,
        'starts_on' => '2026-08-01',
        'ends_on' => '2026-08-31',
    ]);
    $scheduler = schedulingMemberOf($group, Role::Scheduler);
    $filter = [
        'times' => [['starts_time' => '10:00', 'ends_time' => '13:00']],
        'days_of_week' => [1],
        'from_date' => '2026-08-01',
        'to_date' => '2026-08-31',
        'shift_kind_id' => $old->id,
    ];
    $this->actingAs($scheduler)->post(route('shifts.bulk-store', $schedule), $filter);
    $this->actingAs($scheduler)->patch(route('shifts.bulk-update', $schedule), [...$filter, 'new_shift_kind_id' => $new->id]);

    $this->actingAs($scheduler)
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('flash.shiftsBulk.changed', 5)
            ->has('flash.shiftsBulk.skipped', 0));
});

it('leaves the flash prop empty when no bulk run has happened', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);

    $this->actingAs(schedulingMemberOf($group, Role::Scheduler))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page->where('flash.shiftsBulk', null));
});

/**
 * The UTC instant a wall-clock time on the given museum day is stored as. A bulk filter
 * names museum times ("Mondays at 10:00"), so a fixture written as a bare "10:00:00"
 * would sit at six in the morning at the museum and the filter would pass it by.
 */
function schedulingInstant(string $date, string $time): CarbonImmutable
{
    return CarbonImmutable::parse("{$date} {$time}", config('app.org_timezone'))->utc();
}

// --- Bulk-place / bulk-remove a Member's Sign-ups report reaches the page (#363 front end) ---
//
// The Member-in-Schedule labour-saver is N single writes plus a report:
// `AssignmentController::bulkStore` / `bulkDestroy` flash the counts and every skipped row
// with `back()->with('assignmentsBulk', …)`. The write seam itself is covered by
// tests/Feature/BulkAssignmentTest.php; this asserts only that the report survives the
// Inertia redirect via the shared `flash` prop and reaches the opened Schedule's page props.

it('carries the bulk-place report into the page props via the shared flash prop', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create([
        'group_id' => $group->id,
        'starts_on' => '2026-08-01',
        'ends_on' => '2026-08-31',
    ]);
    $scheduler = schedulingMemberOf($group, Role::Scheduler);
    $regular = schedulingMemberOf($group);

    // The five August Mondays, 10:00–13:00. The regular already holds the first seat, so a
    // weekly place fills the other four and skips the one they already hold.
    $shifts = collect(['2026-08-03', '2026-08-10', '2026-08-17', '2026-08-24', '2026-08-31'])
        ->map(fn (string $date) => Shift::factory()->create([
            'schedule_id' => $schedule->id,
            'starts_at' => schedulingInstant($date, '10:00'),
            'ends_at' => schedulingInstant($date, '13:00'),
        ]));
    SignUp::factory()->create(['shift_id' => $shifts->first()->id, 'member_id' => $regular->id]);

    $this->actingAs($scheduler)->post(route('assignments.bulk-store', $schedule), [
        'member_id' => $regular->id,
        'starts_time' => '10:00',
        'ends_time' => '13:00',
        'days_of_week' => [1],
        'from_date' => '2026-08-01',
        'to_date' => '2026-08-31',
        'interval' => 'weekly',
        'anchor_date' => '2026-08-03',
    ]);

    // The report rides the redirect into the opened Schedule's props as a flash prop.
    $this->actingAs($scheduler)
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('flash.assignmentsBulk.created', 4)
            ->has('flash.assignmentsBulk.skipped', 1)
            ->where('flash.assignmentsBulk.skipped.0.reason', 'group.scheduling_panel.bulk.skipped_already_signed_up'));
});

it('carries the bulk-remove count into the page props via the shared flash prop', function () {
    $group = schedulingGroup();
    $schedule = Schedule::factory()->published()->create([
        'group_id' => $group->id,
        'starts_on' => '2026-08-01',
        'ends_on' => '2026-08-31',
    ]);
    $scheduler = schedulingMemberOf($group, Role::Scheduler);
    $regular = schedulingMemberOf($group);

    $shift = Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => schedulingInstant('2026-08-03', '10:00'),
        'ends_at' => schedulingInstant('2026-08-03', '13:00'),
    ]);
    SignUp::factory()->create(['shift_id' => $shift->id, 'member_id' => $regular->id]);

    $this->actingAs($scheduler)->delete(route('assignments.bulk-destroy', $schedule), [
        'member_id' => $regular->id,
        'starts_time' => '10:00',
        'ends_time' => '13:00',
        'days_of_week' => [1],
        'from_date' => '2026-08-01',
        'to_date' => '2026-08-31',
        'interval' => 'weekly',
        'anchor_date' => '2026-08-03',
    ]);

    $this->actingAs($scheduler)
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page->where('flash.assignmentsBulk.removed', 1));
});

// --- Inactive Groups are read-only (#839, ADR-0036 §2) ------------------------

it('refuses a Scheduler a new Schedule on an archived Group while the Scheduling tab still opens', function () {
    $group = Group::factory()->program()->publicListing()->archived()->create();
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    $scheduler = schedulingMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('section', 'scheduling')
            ->where('can.createSchedule', false)
            ->has('scheduling.schedules', 1));

    $this->actingAs($scheduler)
        ->post(route('schedules.store', $group), ['name' => 'August 2026', 'starts_on' => '2026-08-01', 'ends_on' => '2026-08-31'])
        ->assertForbidden();

    expect(Schedule::count())->toBe(1);
});

it('refuses a Scheduler a new Shift on an expired time-boxed Group while its Schedule still opens', function () {
    $group = Group::factory()->program()->publicListing()->timeBoxed()->create(['end_date' => now()->subDay()->toDateString()]);
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    $scheduler = schedulingMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertOk();

    $this->actingAs($scheduler)
        ->post(route('shifts.store', $schedule), [
            'starts_at' => $schedule->starts_on->format('Y-m-d').' 10:00',
            'ends_at' => $schedule->starts_on->format('Y-m-d').' 13:00',
            'capacity' => 1,
        ])
        ->assertForbidden();

    expect(Shift::count())->toBe(0);
});
