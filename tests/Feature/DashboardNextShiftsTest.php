<?php

use App\Enums\LifecycleState;
use App\Enums\MembershipStatus;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftKind;
use App\Models\SignUp;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Dashboard's My next Shifts panel (#1026, PRD #814): the Member's next 3 Sign-ups on Shifts
 * that haven't started, across every Group, soonest first (`nextShifts`). With none, the empty
 * line links to the Schedule section of each of the Member's own Groups that runs scheduling
 * (`shiftScheduleLinks`). A fixed clock; every time here is UTC, like the scheduling suite.
 */
function nextShiftsNow(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-09-10 12:00');
}

/** A scheduling Group with the given name and slug, listed org-wide. */
function nextShiftsGroup(string $name, string $slug): Group
{
    return Group::factory()->program()->publicListing()->create(['name' => $name, 'slug' => $slug]);
}

/** Make the Member a Full member of the Group. */
function nextShiftsJoin(Member $member, Group $group): void
{
    GroupMember::factory()->create([
        'group_id' => $group->id,
        'member_id' => $member->id,
        'status' => MembershipStatus::Full,
    ]);
}

/** The Group's published September Schedule, made once. */
function nextShiftsSchedule(Group $group): Schedule
{
    return Schedule::query()->where('group_id', $group->id)->first()
        ?? Schedule::factory()->published()->create([
            'group_id' => $group->id,
            'starts_on' => '2026-09-01',
            'ends_on' => '2026-09-30',
        ]);
}

/** Seat the Member on a three-hour Shift of the Group starting at the given UTC time. */
function nextShiftsSignUp(Member $member, Group $group, string $startsAt, ?ShiftKind $kind = null): Shift
{
    $starts = CarbonImmutable::parse($startsAt);
    $shift = Shift::factory()->create([
        'schedule_id' => nextShiftsSchedule($group)->id,
        'starts_at' => $starts,
        'ends_at' => $starts->addHours(3),
        'shift_kind_id' => $kind?->id,
    ]);
    SignUp::factory()->create(['shift_id' => $shift->id, 'member_id' => $member->id]);

    return $shift;
}

it('merges Sign-ups from two Groups by date, soonest first', function () {
    $this->travelTo(nextShiftsNow());

    $member = Member::factory()->create();
    $docents = nextShiftsGroup('Docents', 'docents');
    $reception = nextShiftsGroup('Reception', 'reception');
    nextShiftsJoin($member, $docents);
    nextShiftsJoin($member, $reception);
    $desk = ShiftKind::factory()->create(['group_id' => $reception->id, 'name' => 'Front desk']);

    nextShiftsSignUp($member, $docents, '2026-09-20 14:00');
    $first = nextShiftsSignUp($member, $reception, '2026-09-12 10:00', $desk);
    nextShiftsSignUp($member, $docents, '2026-09-15 10:00');

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('nextShifts', 3)
            ->where('nextShifts.0.starts_at', '2026-09-12T10:00:00+00:00')
            ->where('nextShifts.0.ends_at', '2026-09-12T13:00:00+00:00')
            ->where('nextShifts.0.group', 'Reception')
            ->where('nextShifts.0.kind', 'Front desk')
            ->where('nextShifts.0.href', '/groups/reception/scheduling/'.$first->schedule_id)
            ->where('nextShifts.1.starts_at', '2026-09-15T10:00:00+00:00')
            ->where('nextShifts.1.group', 'Docents')
            ->where('nextShifts.1.kind', null)
            ->where('nextShifts.2.starts_at', '2026-09-20T14:00:00+00:00'));
});

it('shows at most three Sign-ups', function () {
    $this->travelTo(nextShiftsNow());

    $member = Member::factory()->create();
    $docents = nextShiftsGroup('Docents', 'docents');
    nextShiftsJoin($member, $docents);
    foreach (['2026-09-11', '2026-09-12', '2026-09-13', '2026-09-14'] as $day) {
        nextShiftsSignUp($member, $docents, "{$day} 10:00");
    }

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('nextShifts', 3)
            ->where('nextShifts.2.starts_at', '2026-09-13T10:00:00+00:00'));
});

it('leaves out a Shift that has already started', function () {
    $this->travelTo(nextShiftsNow());

    $member = Member::factory()->create();
    $docents = nextShiftsGroup('Docents', 'docents');
    nextShiftsJoin($member, $docents);
    nextShiftsSignUp($member, $docents, '2026-09-10 11:00');
    nextShiftsSignUp($member, $docents, '2026-09-10 12:00');
    nextShiftsSignUp($member, $docents, '2026-09-10 12:30');

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('nextShifts', 1)
            ->where('nextShifts.0.starts_at', '2026-09-10T12:30:00+00:00'));
});

it('leaves out a seat on a draft Schedule the Member cannot open', function () {
    $this->travelTo(nextShiftsNow());

    $member = Member::factory()->create();
    $docents = nextShiftsGroup('Docents', 'docents');
    nextShiftsJoin($member, $docents);
    $draft = Schedule::factory()->draft()->create(['group_id' => $docents->id, 'starts_on' => '2026-10-01', 'ends_on' => '2026-10-31']);
    $shift = Shift::factory()->create([
        'schedule_id' => $draft->id,
        'starts_at' => CarbonImmutable::parse('2026-10-02 10:00'),
        'ends_at' => CarbonImmutable::parse('2026-10-02 13:00'),
    ]);
    SignUp::factory()->create(['shift_id' => $shift->id, 'member_id' => $member->id]);

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('nextShifts', 0));
});

it('still fills three entries when hidden seats come first', function () {
    $this->travelTo(nextShiftsNow());

    $member = Member::factory()->create();
    $docents = nextShiftsGroup('Docents', 'docents');
    nextShiftsJoin($member, $docents);
    $draft = Schedule::factory()->draft()->create(['group_id' => $docents->id, 'starts_on' => '2026-09-01', 'ends_on' => '2026-09-30']);
    foreach (['2026-09-11', '2026-09-12', '2026-09-13'] as $day) {
        $shift = Shift::factory()->create([
            'schedule_id' => $draft->id,
            'starts_at' => CarbonImmutable::parse("{$day} 10:00"),
            'ends_at' => CarbonImmutable::parse("{$day} 13:00"),
        ]);
        SignUp::factory()->create(['shift_id' => $shift->id, 'member_id' => $member->id]);
    }
    $published = Schedule::factory()->published()->create(['group_id' => $docents->id, 'starts_on' => '2026-10-01', 'ends_on' => '2026-10-31']);
    foreach (['2026-10-01', '2026-10-02', '2026-10-03', '2026-10-04'] as $day) {
        $shift = Shift::factory()->create([
            'schedule_id' => $published->id,
            'starts_at' => CarbonImmutable::parse("{$day} 10:00"),
            'ends_at' => CarbonImmutable::parse("{$day} 13:00"),
        ]);
        SignUp::factory()->create(['shift_id' => $shift->id, 'member_id' => $member->id]);
    }

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('nextShifts', 3)
            ->where('nextShifts.0.starts_at', '2026-10-01T10:00:00+00:00')
            ->where('nextShifts.2.starts_at', '2026-10-03T10:00:00+00:00'));
});

it('leaves out a seat in a Group that no longer runs scheduling or is not active', function () {
    $this->travelTo(nextShiftsNow());

    $member = Member::factory()->create();
    $docents = nextShiftsGroup('Docents', 'docents');
    $library = nextShiftsGroup('Library', 'library');
    $archive = nextShiftsGroup('Archive', 'archive');
    nextShiftsJoin($member, $docents);
    nextShiftsJoin($member, $library);
    nextShiftsJoin($member, $archive);
    nextShiftsSignUp($member, $library, '2026-09-11 10:00');
    nextShiftsSignUp($member, $archive, '2026-09-12 10:00');
    nextShiftsSignUp($member, $docents, '2026-09-13 10:00');
    $library->update(['has_scheduling' => false]);
    $archive->update(['lifecycle_state' => LifecycleState::Archived]);

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('nextShifts', 1)
            ->where('nextShifts.0.group', 'Docents'));
});

it('shows no one else\'s Sign-ups', function () {
    $this->travelTo(nextShiftsNow());

    $member = Member::factory()->create();
    $other = Member::factory()->create();
    $docents = nextShiftsGroup('Docents', 'docents');
    nextShiftsJoin($member, $docents);
    nextShiftsJoin($other, $docents);
    nextShiftsSignUp($other, $docents, '2026-09-12 10:00');

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('nextShifts', 0));
});

it('links the empty line to the Member\'s own Groups that run scheduling', function () {
    $this->travelTo(nextShiftsNow());

    $member = Member::factory()->create();
    nextShiftsJoin($member, nextShiftsGroup('Reception', 'reception'));
    nextShiftsJoin($member, nextShiftsGroup('Docents', 'docents'));
    nextShiftsJoin($member, Group::factory()->publicListing()->create(['name' => 'Library', 'slug' => 'library', 'has_scheduling' => false]));
    // A scheduling Group the Member is not in.
    nextShiftsGroup('Gallery Guides', 'gallery-guides');

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('nextShifts', 0)
            ->has('shiftScheduleLinks', 2)
            ->where('shiftScheduleLinks.0.name', 'Docents')
            ->where('shiftScheduleLinks.0.href', '/groups/docents/scheduling')
            ->where('shiftScheduleLinks.1.name', 'Reception')
            ->where('shiftScheduleLinks.1.href', '/groups/reception/scheduling'));
});

it('gives a Member with no scheduling Group an empty line without links', function () {
    $member = Member::factory()->create();
    nextShiftsJoin($member, Group::factory()->publicListing()->create(['has_scheduling' => false]));

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('nextShifts', 0)
            ->has('shiftScheduleLinks', 0));
});

it('links to the French Schedule pages from the French Dashboard', function () {
    $this->travelTo(nextShiftsNow());

    $member = Member::factory()->create();
    $docents = nextShiftsGroup('Docents', 'docents');
    nextShiftsJoin($member, $docents);
    $shift = nextShiftsSignUp($member, $docents, '2026-09-12 10:00');
    $this->actingAs($member);

    $this->withLocaleRoutes('fr', function () use ($shift) {
        $this->get('/fr/tableau-de-bord')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('nextShifts.0.href', '/fr/groupes/docents/horaire/'.$shift->schedule_id)
                ->where('shiftScheduleLinks.0.href', '/fr/groupes/docents/horaire'));
    });
});
