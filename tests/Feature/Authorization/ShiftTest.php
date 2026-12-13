<?php

use App\Enums\Role;
use App\Enums\ScheduleState;
use App\Enums\ShiftAudience;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftKind;
use App\Models\SignUp;
use App\Support\OrgTime;
use Carbon\CarbonImmutable;

/*
 * Role-matrix HTTP harness for Shift authoring (#356, PRD #352, ADR-0021 §2).
 *
 * Exercises add / edit / delete of a Shift through every layer — route → auth
 * middleware → Form Request authorize() → ShiftPolicy → Gate::before. Authoring is
 * gated to the owning Group's Scheduler | Chair | super-tier and requires the Group's
 * `has_scheduling` capability; everyone else is denied, in the same shape as the
 * SchedulePolicy the Shift's Schedule already answers to.
 *
 * The rules exist to make bad states unreachable: the date range is enforced both ways
 * (a Shift may not sit outside its Schedule, and a Schedule may not shrink away from its
 * Shifts), and two identical Shifts are permitted on purpose.
 */

/** A Group that runs scheduling — the only kind a Shift may be managed on. */
function shiftGroup(): Group
{
    return Group::factory()->program()->publicListing()->create();
}

/** A member of the given Group holding the given role. */
function shiftOfficerOf(Group $group, Role $role): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);

    return $member;
}

/** An ordinary member of the given Group, holding no role. */
function shiftMemberOf(Group $group): Member
{
    $member = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);

    return $member;
}

/** A published Schedule spanning the whole of August 2026 on a scheduling-Group. */
function augustSchedule(?Group $group = null): Schedule
{
    return Schedule::factory()->published()->create([
        'group_id' => ($group ?? shiftGroup())->id,
        'starts_on' => '2026-08-01',
        'ends_on' => '2026-08-31',
    ]);
}

/** A valid Shift payload sitting inside the August range. */
function shiftPayload(array $overrides = []): array
{
    return [
        'starts_at' => '2026-08-10 10:00:00',
        'ends_at' => '2026-08-10 13:00:00',
        ...$overrides,
    ];
}

/**
 * The UTC instant a wall-clock time on the given museum day is stored as. A Shift is
 * entered and read on the organization's wall clock but stored in UTC, so a request
 * carrying "10:00" lands four hours later in the row ({@see OrgTime}).
 */
function shiftInstant(string $date, string $time): string
{
    return CarbonImmutable::parse("{$date} {$time}", config('app.org_timezone'))
        ->utc()
        ->toDateTimeString();
}

/** A valid bulk payload: every Monday of August 2026, 10:00–13:00. */
function bulkShiftPayload(array $overrides = []): array
{
    return [
        'times' => [['starts_time' => '10:00', 'ends_time' => '13:00']],
        'days_of_week' => [1],
        'from_date' => '2026-08-01',
        'to_date' => '2026-08-31',
        ...$overrides,
    ];
}

// --- Adding (store) — allow rows --------------------------------------------

it('lets a Scheduler add a Shift to a Schedule, defaulting capacity, kind and audience', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload())
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $shift = Shift::sole();
    expect($shift->schedule_id)->toBe($schedule->id)
        ->and($shift->capacity)->toBe(1)
        ->and($shift->shift_kind_id)->toBeNull()
        ->and($shift->audience)->toBe(ShiftAudience::Group);
});

it('lets a Scheduler add a Shift with a capacity, one of the Group\'s kinds, and an open audience', function () {
    $schedule = augustSchedule();
    $kind = ShiftKind::factory()->create(['group_id' => $schedule->group_id]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload([
            'capacity' => 4,
            'shift_kind_id' => $kind->id,
            'audience' => ShiftAudience::Open->value,
        ]))
        ->assertSessionHasNoErrors();

    $shift = Shift::sole();
    expect($shift->capacity)->toBe(4)
        ->and($shift->shift_kind_id)->toBe($kind->id)
        ->and($shift->audience)->toBe(ShiftAudience::Open);
});

it('adds a Shift to a published Schedule — adding is purely additive', function () {
    $schedule = Schedule::factory()->published()->create([
        'starts_on' => '2026-08-01',
        'ends_on' => '2026-08-31',
    ]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload())
        ->assertSessionHasNoErrors();

    expect($schedule->fresh()->state)->toBe(ScheduleState::Published)
        ->and(Shift::count())->toBe(1);
});

it('accepts two identical Shifts in one Schedule — no uniqueness constraint', function () {
    $schedule = augustSchedule();
    $scheduler = shiftOfficerOf($schedule->group, Role::Scheduler);

    $this->actingAs($scheduler)->post(route('shifts.store', $schedule), shiftPayload())->assertSessionHasNoErrors();
    $this->actingAs($scheduler)->post(route('shifts.store', $schedule), shiftPayload())->assertSessionHasNoErrors();

    expect(Shift::count())->toBe(2);
});

it('lets a Chair add a Shift (Chair-implication)', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Chair))
        ->post(route('shifts.store', $schedule), shiftPayload())
        ->assertSessionHasNoErrors();

    expect(Shift::count())->toBe(1);
});

it('lets a super-tier member add a Shift to any Schedule', function () {
    $schedule = augustSchedule();

    $this->actingAs(Member::factory()->superTier()->create())
        ->post(route('shifts.store', $schedule), shiftPayload())
        ->assertSessionHasNoErrors();

    expect(Shift::count())->toBe(1);
});

// --- Adding (store) — validation --------------------------------------------

it('requires an end time', function () {
    $schedule = augustSchedule();
    $create = shiftPayload();
    unset($create['ends_at']);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), $create)
        ->assertSessionHasErrors('ends_at');

    expect(Shift::count())->toBe(0);
});

it('rejects an end time before the start time', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload(['ends_at' => '2026-08-10 09:00:00']))
        ->assertSessionHasErrors('ends_at');

    expect(Shift::count())->toBe(0);
});

it('rejects an end time equal to the start time (#1003)', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload(['ends_at' => '2026-08-10 10:00:00']))
        ->assertSessionHasErrors('ends_at');

    expect(Shift::count())->toBe(0);
});

it('rejects an edit that moves the end time before the start time (#1003)', function () {
    $schedule = augustSchedule();
    $shift = Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => shiftInstant('2026-08-10', '10:00'),
        'ends_at' => shiftInstant('2026-08-10', '13:00'),
    ]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('shifts.update', $shift), ['starts_at' => '2026-08-10 14:00', 'ends_at' => '2026-08-10 11:00'])
        ->assertSessionHasErrors('ends_at');

    expect($shift->fresh()->ends_at->toDateTimeString())->toBe(shiftInstant('2026-08-10', '13:00'));
});

it('rejects a Shift whose start falls before the Schedule range', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload([
            'starts_at' => '2026-07-31 10:00:00',
            'ends_at' => '2026-07-31 13:00:00',
        ]))
        ->assertSessionHasErrors('ends_at');

    expect(Shift::count())->toBe(0);
});

it('rejects a Shift whose end falls after the Schedule range', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload([
            'starts_at' => '2026-09-01 10:00:00',
            'ends_at' => '2026-09-01 13:00:00',
        ]))
        ->assertSessionHasErrors('ends_at');

    expect(Shift::count())->toBe(0);
});

it('rejects a kind belonging to a different Group', function () {
    $schedule = augustSchedule();
    $foreignKind = ShiftKind::factory()->create();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload(['shift_kind_id' => $foreignKind->id]))
        ->assertSessionHasErrors('shift_kind_id');

    expect(Shift::count())->toBe(0);
});

it('rejects a retired kind on a new Shift (#567)', function () {
    $schedule = augustSchedule();
    $retired = ShiftKind::factory()->inactive()->create(['group_id' => $schedule->group_id]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload(['shift_kind_id' => $retired->id]))
        ->assertSessionHasErrors('shift_kind_id');

    expect(Shift::count())->toBe(0);
});

it('rejects a retired kind on a bulk-created Shift (#567)', function () {
    $schedule = augustSchedule();
    $retired = ShiftKind::factory()->inactive()->create(['group_id' => $schedule->group_id]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload(['shift_kind_id' => $retired->id]))
        ->assertSessionHasErrors('shift_kind_id');

    expect(Shift::count())->toBe(0);
});

/** The Group's group-tour kind (#795): a kind set as the Group's `group_tour_shift_kind_id`. */
function groupTourKindOf(Group $group): ShiftKind
{
    $kind = ShiftKind::factory()->create(['group_id' => $group->id]);
    $group->update(['group_tour_shift_kind_id' => $kind->id]);

    return $kind;
}

it('rejects the group-tour kind on a new Shift on an ordinary Schedule (#1003)', function () {
    $schedule = augustSchedule();
    $tourKind = groupTourKindOf($schedule->group);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload(['shift_kind_id' => $tourKind->id]))
        ->assertSessionHasErrors(['shift_kind_id' => trans('group.scheduling_panel.group_tour_kind_refused')]);

    expect(Shift::count())->toBe(0);
});

it('rejects the group-tour kind on bulk-created Shifts on an ordinary Schedule (#1003)', function () {
    $schedule = augustSchedule();
    $tourKind = groupTourKindOf($schedule->group);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload(['shift_kind_id' => $tourKind->id]))
        ->assertSessionHasErrors('shift_kind_id');

    expect(Shift::count())->toBe(0);
});

it('rejects the group-tour kind for a super-tier member too (#1003)', function () {
    $schedule = augustSchedule();
    $tourKind = groupTourKindOf($schedule->group);

    $this->actingAs(Member::factory()->superTier()->create())
        ->post(route('shifts.store', $schedule), shiftPayload(['shift_kind_id' => $tourKind->id]))
        ->assertSessionHasErrors('shift_kind_id');

    expect(Shift::count())->toBe(0);
});

it('still accepts the Group\'s other kinds once a group-tour kind is set (#1003)', function () {
    $schedule = augustSchedule();
    groupTourKindOf($schedule->group);
    $kind = ShiftKind::factory()->create(['group_id' => $schedule->group_id]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload(['shift_kind_id' => $kind->id]))
        ->assertSessionHasNoErrors();

    expect(Shift::sole()->shift_kind_id)->toBe($kind->id);
});

it('rejects moving a Shift onto the group-tour kind on an ordinary Schedule (#1003)', function () {
    $schedule = augustSchedule();
    $tourKind = groupTourKindOf($schedule->group);
    $kind = ShiftKind::factory()->create(['group_id' => $schedule->group_id]);
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id, 'shift_kind_id' => $kind->id]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('shifts.update', $shift), ['shift_kind_id' => $tourKind->id])
        ->assertSessionHasErrors('shift_kind_id');

    expect($shift->fresh()->shift_kind_id)->toBe($kind->id);
});

it('still lets a Shift that already carries the group-tour kind be edited (#1003)', function () {
    $schedule = augustSchedule();
    $tourKind = groupTourKindOf($schedule->group);
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id, 'shift_kind_id' => $tourKind->id, 'capacity' => 1]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('shifts.update', $shift), ['capacity' => 3, 'shift_kind_id' => $tourKind->id])
        ->assertSessionHasNoErrors();

    expect($shift->fresh()->capacity)->toBe(3);
});

// --- Adding (store) — deny rows ---------------------------------------------

it('forbids an ordinary member from adding a Shift', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftMemberOf($schedule->group))
        ->post(route('shifts.store', $schedule), shiftPayload())
        ->assertForbidden();

    expect(Shift::count())->toBe(0);
});

it('forbids a Scheduler of one Group from adding a Shift on another', function () {
    $scheduler = shiftOfficerOf(shiftGroup(), Role::Scheduler);
    $schedule = augustSchedule();

    $this->actingAs($scheduler)
        ->post(route('shifts.store', $schedule), shiftPayload())
        ->assertForbidden();

    expect(Shift::count())->toBe(0);
});

it('forbids a Chair of a Group that does not run scheduling', function () {
    $group = Group::factory()->create(['has_scheduling' => false]);
    $schedule = Schedule::factory()->create([
        'group_id' => $group->id,
        'starts_on' => '2026-08-01',
        'ends_on' => '2026-08-31',
    ]);

    $this->actingAs(shiftOfficerOf($group, Role::Chair))
        ->post(route('shifts.store', $schedule), shiftPayload())
        ->assertForbidden();

    expect(Shift::count())->toBe(0);
});

it('redirects an unauthenticated add to login', function () {
    $this->post(route('shifts.store', augustSchedule()), shiftPayload())
        ->assertRedirect(route('login'));
});

// --- Editing (update) -------------------------------------------------------

it('raises capacity in a single update that disturbs nothing else', function () {
    $schedule = augustSchedule();
    $shift = Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => '2026-08-10 10:00:00',
        'ends_at' => '2026-08-10 13:00:00',
        'capacity' => 1,
    ]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('shifts.update', $shift), ['capacity' => 5])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $shift->refresh();
    expect($shift->capacity)->toBe(5)
        ->and($shift->starts_at->toDateTimeString())->toBe('2026-08-10 10:00:00');
});

it('lets a Scheduler move a Shift within the Schedule range', function () {
    $schedule = augustSchedule();
    $shift = Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => '2026-08-10 10:00:00',
        'ends_at' => '2026-08-10 13:00:00',
    ]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('shifts.update', $shift), ['starts_at' => '2026-08-12 14:00:00', 'ends_at' => '2026-08-12 16:00:00'])
        ->assertSessionHasNoErrors();

    // Entered as 2pm at the museum; stored as the matching UTC instant.
    expect($shift->fresh()->starts_at->toDateTimeString())->toBe(shiftInstant('2026-08-12', '14:00'));
});

it('rejects moving a Shift outside the Schedule range', function () {
    $schedule = augustSchedule();
    $shift = Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => '2026-08-10 10:00:00',
        'ends_at' => '2026-08-10 13:00:00',
    ]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('shifts.update', $shift), ['starts_at' => '2026-09-01 10:00:00', 'ends_at' => '2026-09-01 13:00:00'])
        ->assertSessionHasErrors('ends_at');

    expect($shift->fresh()->starts_at->toDateTimeString())->toBe('2026-08-10 10:00:00');
});

it('still accepts a Shift\'s own retired kind on edit, so an old Shift can be edited (#567)', function () {
    $schedule = augustSchedule();
    $retired = ShiftKind::factory()->inactive()->create(['group_id' => $schedule->group_id]);
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id, 'shift_kind_id' => $retired->id, 'capacity' => 1]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('shifts.update', $shift), ['capacity' => 5, 'shift_kind_id' => $retired->id])
        ->assertSessionHasNoErrors();

    expect($shift->fresh()->capacity)->toBe(5);
});

it('rejects switching a Shift to a different retired kind (#567)', function () {
    $schedule = augustSchedule();
    $current = ShiftKind::factory()->create(['group_id' => $schedule->group_id]);
    $otherRetired = ShiftKind::factory()->inactive()->create(['group_id' => $schedule->group_id]);
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id, 'shift_kind_id' => $current->id]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('shifts.update', $shift), ['shift_kind_id' => $otherRetired->id])
        ->assertSessionHasErrors('shift_kind_id');
});

it('forbids a Scheduler of another Group from editing a Shift', function () {
    $schedule = augustSchedule();
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id, 'capacity' => 1]);

    $this->actingAs(shiftOfficerOf(shiftGroup(), Role::Scheduler))
        ->patch(route('shifts.update', $shift), ['capacity' => 5])
        ->assertForbidden();

    expect($shift->fresh()->capacity)->toBe(1);
});

it('forbids an ordinary member from editing a Shift', function () {
    $schedule = augustSchedule();
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id, 'capacity' => 1]);

    $this->actingAs(shiftMemberOf($schedule->group))
        ->patch(route('shifts.update', $shift), ['capacity' => 5])
        ->assertForbidden();

    expect($shift->fresh()->capacity)->toBe(1);
});

it('redirects an unauthenticated edit to login', function () {
    $shift = Shift::factory()->create();

    $this->patch(route('shifts.update', $shift), ['capacity' => 5])
        ->assertRedirect(route('login'));
});

// --- Deleting (destroy) -----------------------------------------------------

it('lets a Scheduler delete a Shift on their Group', function () {
    $schedule = augustSchedule();
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->delete(route('shifts.destroy', $shift))
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(Shift::count())->toBe(0);
});

it('lets a super-tier member delete any Shift', function () {
    $shift = Shift::factory()->create();

    $this->actingAs(Member::factory()->superTier()->create())
        ->delete(route('shifts.destroy', $shift))
        ->assertSessionHasNoErrors();

    expect(Shift::count())->toBe(0);
});

it('forbids a Scheduler of another Group from deleting a Shift', function () {
    $shift = Shift::factory()->create(['schedule_id' => augustSchedule()->id]);

    $this->actingAs(shiftOfficerOf(shiftGroup(), Role::Scheduler))
        ->delete(route('shifts.destroy', $shift))
        ->assertForbidden();

    expect(Shift::count())->toBe(1);
});

it('forbids an ordinary member from deleting a Shift', function () {
    $schedule = augustSchedule();
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id]);

    $this->actingAs(shiftMemberOf($schedule->group))
        ->delete(route('shifts.destroy', $shift))
        ->assertForbidden();

    expect(Shift::count())->toBe(1);
});

it('redirects an unauthenticated delete to login', function () {
    $shift = Shift::factory()->create();

    $this->delete(route('shifts.destroy', $shift))->assertRedirect(route('login'));
});

// --- Schedule range vs its Shifts (the range and its contents never disagree) ---

it('blocks shrinking a Schedule range past a Shift that would fall outside it', function () {
    $schedule = augustSchedule();
    Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => '2026-08-20 10:00:00',
        'ends_at' => '2026-08-20 13:00:00',
    ]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('schedules.update', $schedule), ['ends_on' => '2026-08-15'])
        ->assertSessionHasErrors('ends_on');

    expect($schedule->fresh()->ends_on->toDateString())->toBe('2026-08-31');
});

it('blocks shrinking the start of a Schedule past a Shift that would fall outside it', function () {
    $schedule = augustSchedule();
    Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => '2026-08-03 10:00:00',
        'ends_at' => '2026-08-03 13:00:00',
    ]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('schedules.update', $schedule), ['starts_on' => '2026-08-10'])
        ->assertSessionHasErrors('starts_on');

    expect($schedule->fresh()->starts_on->toDateString())->toBe('2026-08-01');
});

it('allows shrinking a Schedule range that still contains all its Shifts', function () {
    $schedule = augustSchedule();
    Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => '2026-08-05 10:00:00',
        'ends_at' => '2026-08-05 13:00:00',
    ]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('schedules.update', $schedule), ['ends_on' => '2026-08-10'])
        ->assertSessionHasNoErrors();

    expect($schedule->fresh()->ends_on->toDateString())->toBe('2026-08-10');
});

it('allows editing a Schedule range on a Schedule with no Shifts', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('schedules.update', $schedule), ['starts_on' => '2026-08-10', 'ends_on' => '2026-08-15'])
        ->assertSessionHasNoErrors();

    expect($schedule->fresh()->ends_on->toDateString())->toBe('2026-08-15');
});

// --- Bulk-create (#362, ADR-0021 §2) ----------------------------------------
//
// A month of Shifts in one form run — kind, start/end time, capacity, days of week,
// a date range — is N single writes plus a report: skip-and-report, never
// all-or-nothing. There is no interval option, no stored pattern, no new column.

it('bulk-creates a Shift on every matching weekday in the range', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload())
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['created'] === 5 && $report['skipped'] === []);

    expect(Shift::count())->toBe(5);

    $first = Shift::orderBy('starts_at')->first();
    // The filter's 10:00–13:00 is museum wall clock, stored as the matching UTC instants.
    expect($first->starts_at->toDateTimeString())->toBe(shiftInstant('2026-08-03', '10:00'))
        ->and($first->ends_at->toDateTimeString())->toBe(shiftInstant('2026-08-03', '13:00'))
        ->and($first->capacity)->toBe(1)
        ->and($first->shift_kind_id)->toBeNull()
        ->and($first->audience)->toBe(ShiftAudience::Group);
});

it('bulk-creates with a capacity and one of the Group\'s kinds on every matching day', function () {
    $schedule = augustSchedule();
    $kind = ShiftKind::factory()->create(['group_id' => $schedule->group_id]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload([
            'days_of_week' => [2],
            'capacity' => 4,
            'shift_kind_id' => $kind->id,
        ]))
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['created'] === 4);

    expect(Shift::count())->toBe(4)
        ->and(Shift::first()->capacity)->toBe(4)
        ->and(Shift::first()->shift_kind_id)->toBe($kind->id);
});

it('writes the in-range days and reports the days that fall outside the Schedule range', function () {
    // Range runs into September; the Schedule ends 2026-08-31. The four September
    // Mondays fall outside and are skipped-and-reported, not aborted.
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload([
            'days_of_week' => [1],
            'from_date' => '2026-08-01',
            'to_date' => '2026-09-30',
        ]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('shiftsBulk', function ($report) {
            return $report['created'] === 5
                && count($report['skipped']) === 4
                && $report['skipped'][0]['date'] === '2026-09-07'
                && $report['skipped'][0]['reason'] === 'group.scheduling_panel.bulk.skipped_outside_range';
        });

    expect(Shift::count())->toBe(5);
});

it('rejects a bulk-create with no days of week', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload(['days_of_week' => []]))
        ->assertSessionHasErrors('days_of_week');

    expect(Shift::count())->toBe(0);
});

it('rejects a bulk-create whose end time is not after its start time', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload([
            'times' => [['starts_time' => '10:00', 'ends_time' => '10:00']],
        ]))
        ->assertSessionHasErrors('times.0.ends_time');

    expect(Shift::count())->toBe(0);
});

// --- Several start/end times in one run (#734) --------------------------------
//
// A Group that runs the same Shift several times a day enters each start/end pair once.
// The run stamps every pair on every matching day — still N single writes plus a report.

/** The Docents' day: three tours, an hour each. */
function threeTimes(): array
{
    return [
        ['starts_time' => '11:00', 'ends_time' => '12:00'],
        ['starts_time' => '13:00', 'ends_time' => '14:00'],
        ['starts_time' => '15:00', 'ends_time' => '16:00'],
    ];
}

it('bulk-creates every start/end pair on every matching weekday', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload(['times' => threeTimes()]))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['created'] === 15 && $report['skipped'] === []);

    $zone = config('app.org_timezone');
    $firstMonday = Shift::orderBy('starts_at')->take(3)->get()
        ->map(fn (Shift $shift) => $shift->starts_at->setTimezone($zone)->format('Y-m-d H:i'))
        ->all();

    expect(Shift::count())->toBe(15)
        ->and($firstMonday)->toBe(['2026-08-03 11:00', '2026-08-03 13:00', '2026-08-03 15:00']);
});

it('reports the time of each skipped row when a run has several times', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload([
            'times' => threeTimes(),
            'from_date' => '2026-09-07',
            'to_date' => '2026-09-07',
        ]))
        ->assertSessionHas('shiftsBulk', function ($report) {
            return $report['created'] === 0
                && collect($report['skipped'])->pluck('time')->all() === ['11:00', '13:00', '15:00']
                && collect($report['skipped'])->pluck('date')->unique()->all() === ['2026-09-07'];
        });
});

it('bulk-deletes every start/end pair the same filter created', function () {
    $schedule = augustSchedule();
    $scheduler = shiftOfficerOf($schedule->group, Role::Scheduler);
    $filter = bulkShiftPayload(['times' => threeTimes()]);

    $this->actingAs($scheduler)->post(route('shifts.bulk-store', $schedule), $filter);
    // A 10:00 Monday Shift that no pair names must survive.
    $this->actingAs($scheduler)->post(route('shifts.bulk-store', $schedule), bulkShiftPayload());
    expect(Shift::count())->toBe(20);

    $this->actingAs($scheduler)
        ->delete(route('shifts.bulk-destroy', $schedule), $filter)
        ->assertSessionHasNoErrors()
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['deleted'] === 15);

    expect(Shift::count())->toBe(5);
});

it('rejects a bulk run with no times', function () {
    $schedule = augustSchedule();
    $scheduler = shiftOfficerOf($schedule->group, Role::Scheduler);

    $this->actingAs($scheduler)
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload(['times' => []]))
        ->assertSessionHasErrors('times');

    $this->actingAs($scheduler)
        ->delete(route('shifts.bulk-destroy', $schedule), bulkShiftPayload(['times' => []]))
        ->assertSessionHasErrors('times');
});

it('names the bad pair when one of several times is invalid', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload([
            'times' => [
                ['starts_time' => '11:00', 'ends_time' => '12:00'],
                ['starts_time' => '14:00', 'ends_time' => '13:00'],
            ],
        ]))
        ->assertSessionHasErrors('times.1.ends_time')
        ->assertSessionDoesntHaveErrors('times.0.ends_time');

    expect(Shift::count())->toBe(0);
});

it('forbids an ordinary member from bulk-creating Shifts', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftMemberOf($schedule->group))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload())
        ->assertForbidden();

    expect(Shift::count())->toBe(0);
});

it('forbids a Scheduler of another Group from bulk-creating Shifts', function () {
    $scheduler = shiftOfficerOf(shiftGroup(), Role::Scheduler);
    $schedule = augustSchedule();

    $this->actingAs($scheduler)
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload())
        ->assertForbidden();

    expect(Shift::count())->toBe(0);
});

// --- Bulk-delete (#362, ADR-0021 §2) ----------------------------------------
//
// Bulk-delete runs the same filter — legacy's skip-dates job without a field. Each row
// honours the zero-Sign-ups rule per row: a Shift with Members on it is skipped and
// named, and the batch writes the rest.

it('bulk-deletes the Shifts matching the same filter', function () {
    $schedule = augustSchedule();
    $scheduler = shiftOfficerOf($schedule->group, Role::Scheduler);

    $this->actingAs($scheduler)->post(route('shifts.bulk-store', $schedule), bulkShiftPayload());
    expect(Shift::count())->toBe(5);

    $this->actingAs($scheduler)
        ->delete(route('shifts.bulk-destroy', $schedule), bulkShiftPayload())
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['deleted'] === 5 && $report['skipped'] === []);

    expect(Shift::count())->toBe(0);
});

it('deletes the rest and names the one Shift that has Sign-ups', function () {
    $schedule = augustSchedule();
    $scheduler = shiftOfficerOf($schedule->group, Role::Scheduler);

    $this->actingAs($scheduler)->post(route('shifts.bulk-store', $schedule), bulkShiftPayload());

    // Seat a Member on the second Monday — that row must survive and be reported.
    $taken = Shift::orderBy('starts_at')->skip(1)->first();
    SignUp::factory()->create([
        'shift_id' => $taken->id,
        'member_id' => shiftMemberOf($schedule->group)->id,
    ]);

    $this->actingAs($scheduler)
        ->delete(route('shifts.bulk-destroy', $schedule), bulkShiftPayload())
        ->assertSessionHas('shiftsBulk', function ($report) use ($taken) {
            return $report['deleted'] === 4
                && count($report['skipped']) === 1
                && $report['skipped'][0]['shift_id'] === $taken->id
                && $report['skipped'][0]['date'] === '2026-08-10'
                && $report['skipped'][0]['time'] === '10:00'
                && $report['skipped'][0]['reason'] === 'group.scheduling_panel.bulk.skipped_has_sign_ups';
        });

    expect(Shift::count())->toBe(1)
        ->and(Shift::sole()->id)->toBe($taken->id);
});

it('bulk-delete leaves Shifts that do not match the filter untouched', function () {
    $schedule = augustSchedule();
    $scheduler = shiftOfficerOf($schedule->group, Role::Scheduler);

    // A Monday morning batch, plus a lone Tuesday Shift that the filter must not touch.
    $this->actingAs($scheduler)->post(route('shifts.bulk-store', $schedule), bulkShiftPayload());
    Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => '2026-08-04 10:00:00',
        'ends_at' => '2026-08-04 13:00:00',
    ]);

    $this->actingAs($scheduler)
        ->delete(route('shifts.bulk-destroy', $schedule), bulkShiftPayload())
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['deleted'] === 5);

    expect(Shift::count())->toBe(1)
        ->and(Shift::sole()->starts_at->toDateTimeString())->toBe('2026-08-04 10:00:00');
});

it('forbids an ordinary member from bulk-deleting Shifts', function () {
    $schedule = augustSchedule();
    Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => '2026-08-03 10:00:00',
        'ends_at' => '2026-08-03 13:00:00',
    ]);

    $this->actingAs(shiftMemberOf($schedule->group))
        ->delete(route('shifts.bulk-destroy', $schedule), bulkShiftPayload())
        ->assertForbidden();

    expect(Shift::count())->toBe(1);
});

// --- The organization's wall clock -------------------------------------------
//
// A Shift is entered and read in the museum's local time and stored in UTC (ADR-0021 §2,
// docs/conventions.md § Dates and times). The two zones sit four or five hours apart
// depending on the season, so every seam that reads a time off a form must pin it to the
// org zone: a Shift the Scheduler enters at 9am is 9am at the museum, not 9am UTC. These
// rows guard that contract on each authoring seam — it fails quietly and looks like
// working software, because a bulk run still round-trips against itself.

it('stores a Shift at the museum wall clock, not the app zone', function () {
    $schedule = augustSchedule();

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), shiftPayload())
        ->assertSessionHasNoErrors();

    $shift = Shift::sole();
    expect($shift->starts_at->toDateTimeString())->toBe(shiftInstant('2026-08-10', '10:00'))
        ->and($shift->starts_at->setTimezone(config('app.org_timezone'))->format('H:i'))->toBe('10:00');
});

it('accepts an evening Shift on the range\'s last day — the UTC day has already turned', function () {
    $schedule = augustSchedule();

    // 8–11pm on August 31 at the museum is September 1 in UTC. The Schedule plainly
    // covers it; a range check built in UTC would reject it as a day past the end.
    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.store', $schedule), [
            'starts_at' => '2026-08-31 20:00:00',
            'ends_at' => '2026-08-31 23:00:00',
        ])
        ->assertSessionHasNoErrors();

    expect(Shift::sole()->starts_at->toDateTimeString())->toBe(shiftInstant('2026-08-31', '20:00'));
});

it('keeps a Shift\'s time put when only its capacity is edited', function () {
    $schedule = augustSchedule();
    $shift = Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'starts_at' => shiftInstant('2026-08-10', '10:00'),
        'ends_at' => shiftInstant('2026-08-10', '13:00'),
    ]);

    // The untouched endpoints are backfilled from the stored row, which is already UTC.
    // Reading those as museum time would walk the Shift earlier on every capacity edit.
    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->patch(route('shifts.update', $shift), ['capacity' => 5])
        ->assertSessionHasNoErrors();

    expect($shift->fresh()->starts_at->toDateTimeString())->toBe(shiftInstant('2026-08-10', '10:00'));
});

it('bulk-creates evening Shifts on the weekday the museum ran them', function () {
    $schedule = augustSchedule();

    // Monday evenings. In UTC each one lands on the Tuesday, so a fan-out that counted
    // weekdays in UTC would write them on the wrong day.
    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), bulkShiftPayload([
            'times' => [['starts_time' => '20:00', 'ends_time' => '23:00']],
        ]))
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['created'] === 5 && $report['skipped'] === []);

    $zone = config('app.org_timezone');
    $stamped = Shift::orderBy('starts_at')->get()
        ->map(fn (Shift $shift) => $shift->starts_at->setTimezone($zone)->format('Y-m-d H:i'))
        ->all();

    expect($stamped)->toBe([
        '2026-08-03 20:00',
        '2026-08-10 20:00',
        '2026-08-17 20:00',
        '2026-08-24 20:00',
        '2026-08-31 20:00',
    ]);
});

it('bulk-deletes the evening Shifts a matching filter created', function () {
    $schedule = augustSchedule();
    $scheduler = shiftOfficerOf($schedule->group, Role::Scheduler);
    $filter = bulkShiftPayload(['times' => [['starts_time' => '20:00', 'ends_time' => '23:00']]]);

    $this->actingAs($scheduler)->post(route('shifts.bulk-store', $schedule), $filter);
    expect(Shift::count())->toBe(5);

    // The undo reads the same wall clock the run wrote. Matching on the stored UTC
    // representation would find none of them and report a silent zero.
    $this->actingAs($scheduler)
        ->delete(route('shifts.bulk-destroy', $schedule), $filter)
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['deleted'] === 5);

    expect(Shift::count())->toBe(0);
});

it('bulk-creates on the winter wall clock too — the offset is not fixed', function () {
    // The DST pair the convention asks for (docs/conventions.md § Dates and times). August
    // runs at UTC-4, January at UTC-5; a hardcoded offset is right for half the year and
    // wrong for the other half, so the same 20:00 filter must land 20:00 in both seasons.
    $schedule = Schedule::factory()->published()->create([
        'group_id' => shiftGroup()->id,
        'starts_on' => '2027-01-01',
        'ends_on' => '2027-01-31',
    ]);

    $this->actingAs(shiftOfficerOf($schedule->group, Role::Scheduler))
        ->post(route('shifts.bulk-store', $schedule), [
            'times' => [['starts_time' => '20:00', 'ends_time' => '23:00']],
            'days_of_week' => [1],
            'from_date' => '2027-01-01',
            'to_date' => '2027-01-31',
        ])
        ->assertSessionHasNoErrors();

    $zone = config('app.org_timezone');
    $first = Shift::orderBy('starts_at')->first();

    expect($first->starts_at->setTimezone($zone)->format('Y-m-d H:i'))->toBe('2027-01-04 20:00')
        ->and($first->starts_at->toDateTimeString())->toBe('2027-01-05 01:00:00');
});
