<?php

use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftKind;
use App\Models\SignUp;
use Carbon\CarbonImmutable;

/*
 * Bulk Change kind on a Schedule's Shifts (#1097, PRD #1094, ADR-0021 §5). The Bulk Shift
 * dialog's third action: Delete's filter plus a required new kind. Each matching Shift has only
 * its kind changed in place; a Shift with a Sign-up or one already started is skipped and
 * reported, and a Booking's Shift never matches (covered in BookingAddTest).
 *
 * Today is after August 2026, so every test travels to before the fixture month first.
 */

beforeEach(function () {
    $this->travelTo('2026-07-15 09:00:00');
});

/** A scheduling Group with two active kinds, the current and the new. */
function changeKindGroup(): array
{
    $group = Group::factory()->program()->publicListing()->create();
    $old = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Highlights']);
    $new = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Exhibition']);

    return [$group, $old, $new];
}

/** An August 2026 Schedule on the Group, published unless told otherwise. */
function changeKindSchedule(Group $group, bool $published = true): Schedule
{
    $factory = $published ? Schedule::factory()->published() : Schedule::factory()->draft();

    return $factory->create([
        'group_id' => $group->id,
        'starts_on' => '2026-08-01',
        'ends_on' => '2026-08-31',
    ]);
}

/** A member of the Group, holding the role if one is given. */
function changeKindMember(Group $group, ?Role $role = null): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);

    if ($role !== null) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    return $member;
}

/** Every Monday of August 2026, 10:00–13:00, of the given kind: five Shifts. */
function changeKindFilter(?ShiftKind $kind, array $overrides = []): array
{
    return [
        'times' => [['starts_time' => '10:00', 'ends_time' => '13:00']],
        'days_of_week' => [1],
        'from_date' => '2026-08-01',
        'to_date' => '2026-08-31',
        'shift_kind_id' => $kind?->id,
        ...$overrides,
    ];
}

/** Bulk-create the five Monday Shifts of the given kind as the given Scheduler. */
function seedMondays(Member $scheduler, Schedule $schedule, ?ShiftKind $kind, array $overrides = []): void
{
    test()->actingAs($scheduler)
        ->post(route('shifts.bulk-store', $schedule), changeKindFilter($kind, $overrides))
        ->assertSessionHasNoErrors();
}

it('changes the kind of every matching Shift', function () {
    [$group, $old, $new] = changeKindGroup();
    $schedule = changeKindSchedule($group);
    $scheduler = changeKindMember($group, Role::Scheduler);
    seedMondays($scheduler, $schedule, $old);

    $this->actingAs($scheduler)
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['new_shift_kind_id' => $new->id]))
        ->assertSessionHasNoErrors()
        ->assertRedirect()
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['changed'] === 5 && $report['skipped'] === []);

    expect(Shift::where('shift_kind_id', $new->id)->count())->toBe(5)
        ->and(Shift::where('shift_kind_id', $old->id)->count())->toBe(0);
});

it('changes Shifts with no kind when the filter names no kind', function () {
    [$group, , $new] = changeKindGroup();
    $schedule = changeKindSchedule($group);
    $scheduler = changeKindMember($group, Role::Scheduler);
    seedMondays($scheduler, $schedule, null);

    $this->actingAs($scheduler)
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter(null, ['new_shift_kind_id' => $new->id]))
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['changed'] === 5);

    expect(Shift::where('shift_kind_id', $new->id)->count())->toBe(5);
});

it('works on a draft Schedule too', function () {
    [$group, $old, $new] = changeKindGroup();
    $schedule = changeKindSchedule($group, published: false);
    $scheduler = changeKindMember($group, Role::Scheduler);
    seedMondays($scheduler, $schedule, $old);

    $this->actingAs($scheduler)
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['new_shift_kind_id' => $new->id]))
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['changed'] === 5);

    expect(Shift::where('shift_kind_id', $new->id)->count())->toBe(5);
});

it('leaves Shifts on other days, times, capacities and kinds alone', function () {
    [$group, $old, $new] = changeKindGroup();
    $other = ShiftKind::factory()->create(['group_id' => $group->id]);
    $schedule = changeKindSchedule($group);
    $scheduler = changeKindMember($group, Role::Scheduler);
    seedMondays($scheduler, $schedule, $old);
    seedMondays($scheduler, $schedule, $old, ['days_of_week' => [2]]);
    seedMondays($scheduler, $schedule, $old, ['times' => [['starts_time' => '14:00', 'ends_time' => '17:00']]]);
    seedMondays($scheduler, $schedule, $old, ['capacity' => 3]);
    seedMondays($scheduler, $schedule, $other);
    $before = Shift::where('shift_kind_id', $old->id)->count();

    $this->actingAs($scheduler)
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['new_shift_kind_id' => $new->id]))
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['changed'] === 5);

    expect(Shift::where('shift_kind_id', $new->id)->count())->toBe(5)
        ->and(Shift::where('shift_kind_id', $old->id)->count())->toBe($before - 5)
        ->and(Shift::where('shift_kind_id', $other->id)->count())->toBe(5);
});

it('keeps each changed Shift\'s identity, times, capacity and audience', function () {
    [$group, $old, $new] = changeKindGroup();
    $schedule = changeKindSchedule($group);
    $scheduler = changeKindMember($group, Role::Scheduler);
    seedMondays($scheduler, $schedule, $old, ['capacity' => 2, 'audience' => 'open']);
    $before = Shift::orderBy('id')->get();

    $this->actingAs($scheduler)
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['capacity' => 2, 'new_shift_kind_id' => $new->id]))
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['changed'] === 5);

    $after = Shift::orderBy('id')->get();
    expect($after->pluck('id')->all())->toBe($before->pluck('id')->all());
    foreach ($after as $i => $shift) {
        expect($shift->starts_at->equalTo($before[$i]->starts_at))->toBeTrue()
            ->and($shift->ends_at->equalTo($before[$i]->ends_at))->toBeTrue()
            ->and($shift->capacity)->toBe(2)
            ->and($shift->audience->value)->toBe('open')
            ->and($shift->shift_kind_id)->toBe($new->id);
    }
});

it('skips and names a Shift that has a Sign-up', function () {
    [$group, $old, $new] = changeKindGroup();
    $schedule = changeKindSchedule($group);
    $scheduler = changeKindMember($group, Role::Scheduler);
    seedMondays($scheduler, $schedule, $old);
    $taken = Shift::orderBy('starts_at')->skip(1)->first();
    SignUp::factory()->create(['shift_id' => $taken->id, 'member_id' => changeKindMember($group)->id]);

    $this->actingAs($scheduler)
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['new_shift_kind_id' => $new->id]))
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['changed'] === 4
            && count($report['skipped']) === 1
            && $report['skipped'][0]['shift_id'] === $taken->id
            && $report['skipped'][0]['date'] === '2026-08-10'
            && $report['skipped'][0]['time'] === '10:00'
            && $report['skipped'][0]['reason'] === 'group.scheduling_panel.bulk.skipped_has_sign_ups');

    expect($taken->fresh()->shift_kind_id)->toBe($old->id);
});

it('skips and names a Shift that has already started', function () {
    [$group, $old, $new] = changeKindGroup();
    $schedule = changeKindSchedule($group);
    $scheduler = changeKindMember($group, Role::Scheduler);
    seedMondays($scheduler, $schedule, $old);

    // Mid-morning on the second Monday: the first Monday is past, the second is in progress,
    // and the last three have not started.
    $this->travelTo(CarbonImmutable::parse('2026-08-10 11:00', config('app.org_timezone')));

    $this->actingAs($scheduler)
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['new_shift_kind_id' => $new->id]))
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['changed'] === 3
            && count($report['skipped']) === 2
            && $report['skipped'][0]['date'] === '2026-08-03'
            && $report['skipped'][1]['date'] === '2026-08-10'
            && $report['skipped'][1]['time'] === '10:00'
            && $report['skipped'][1]['reason'] === 'group.scheduling_panel.bulk.skipped_started');

    expect(Shift::where('shift_kind_id', $old->id)->count())->toBe(2);
});

it('names a started Shift with a Sign-up as started', function () {
    [$group, $old, $new] = changeKindGroup();
    $schedule = changeKindSchedule($group);
    $scheduler = changeKindMember($group, Role::Scheduler);
    seedMondays($scheduler, $schedule, $old);
    $first = Shift::orderBy('starts_at')->first();
    SignUp::factory()->create(['shift_id' => $first->id, 'member_id' => changeKindMember($group)->id]);

    $this->travelTo(CarbonImmutable::parse('2026-08-04 09:00', config('app.org_timezone')));

    $this->actingAs($scheduler)
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['new_shift_kind_id' => $new->id]))
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['changed'] === 4
            && count($report['skipped']) === 1
            && $report['skipped'][0]['shift_id'] === $first->id
            && $report['skipped'][0]['reason'] === 'group.scheduling_panel.bulk.skipped_started');

    expect($first->fresh()->shift_kind_id)->toBe($old->id);
});

it('refuses a new kind that is not an active kind of the Schedule\'s Group', function (Closure $kind) {
    [$group, $old] = changeKindGroup();
    $schedule = changeKindSchedule($group);
    $scheduler = changeKindMember($group, Role::Scheduler);
    seedMondays($scheduler, $schedule, $old);

    $this->actingAs($scheduler)
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['new_shift_kind_id' => $kind($group)]))
        ->assertSessionHasErrors('new_shift_kind_id');

    expect(Shift::where('shift_kind_id', $old->id)->count())->toBe(5);
})->with([
    'a retired kind' => [fn (Group $group) => ShiftKind::factory()->inactive()->create(['group_id' => $group->id])->id],
    'another Group\'s kind' => [fn (Group $group) => ShiftKind::factory()->create()->id],
    'the group-tour kind' => [function (Group $group) {
        $kind = ShiftKind::factory()->create(['group_id' => $group->id]);
        $group->update(['group_tour_shift_kind_id' => $kind->id]);

        return $kind->id;
    }],
    'no kind' => [fn (Group $group) => null],
]);

it('refuses a new kind equal to the current one', function () {
    [$group, $old] = changeKindGroup();
    $schedule = changeKindSchedule($group);
    $scheduler = changeKindMember($group, Role::Scheduler);
    seedMondays($scheduler, $schedule, $old);

    $this->actingAs($scheduler)
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['new_shift_kind_id' => $old->id]))
        ->assertSessionHasErrors(['new_shift_kind_id' => trans('group.scheduling_panel.bulk.same_kind_refused')]);
});

it('lets the Chair change kinds', function () {
    [$group, $old, $new] = changeKindGroup();
    $schedule = changeKindSchedule($group);
    seedMondays(changeKindMember($group, Role::Scheduler), $schedule, $old);

    $this->actingAs(changeKindMember($group, Role::Chair))
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['new_shift_kind_id' => $new->id]))
        ->assertSessionHas('shiftsBulk', fn ($report) => $report['changed'] === 5);

    expect(Shift::where('shift_kind_id', $new->id)->count())->toBe(5);
});

it('forbids an ordinary member from changing kinds', function () {
    [$group, $old, $new] = changeKindGroup();
    $schedule = changeKindSchedule($group);
    seedMondays(changeKindMember($group, Role::Scheduler), $schedule, $old);

    $this->actingAs(changeKindMember($group))
        ->patch(route('shifts.bulk-update', $schedule), changeKindFilter($old, ['new_shift_kind_id' => $new->id]))
        ->assertForbidden();

    expect(Shift::where('shift_kind_id', $old->id)->count())->toBe(5);
});
