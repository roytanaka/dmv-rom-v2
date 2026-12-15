<?php

use App\Enums\LifecycleState;
use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;

/*
 * Authoring a `chosen` audience (#1012, ADR-0021 §4) through the Shift write seams: New shift
 * (StoreShiftRequest), Edit shift (UpdateShiftRequest) and Bulk create (BulkStoreShiftRequest).
 * `chosen` is accepted only while the owning Group has the setting on, needs one or more active
 * Groups, and the Groups are stored on the Shift.
 */

/** A scheduling Group, with the setting on unless told otherwise. */
function chosenAuthoringGroup(bool $chosenAudiences = true): Group
{
    return Group::factory()->program()->create(['chosen_audiences' => $chosenAudiences]);
}

/** A Scheduler of $group. */
function chosenAuthoringScheduler(Group $group): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Scheduler]);

    return $member;
}

/** The New shift payload for day 10 of the Schedule's month, with overrides. */
function chosenShiftPayload(Schedule $schedule, array $overrides = []): array
{
    $day = $schedule->starts_on->copy()->addDays(9)->format('Y-m-d');

    return ['starts_at' => "{$day}T10:00", 'ends_at' => "{$day}T13:00", 'capacity' => 2, ...$overrides];
}

// --- New shift ------------------------------------------------------------------

it('stores a Chosen Shift with its Groups', function () {
    $group = chosenAuthoringGroup();
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);
    [$a, $b] = [Group::factory()->program()->create(), Group::factory()->program()->create()];

    $this->actingAs(chosenAuthoringScheduler($group))
        ->post(route('shifts.store', ['schedule' => $schedule->id]), chosenShiftPayload($schedule, [
            'audience' => 'chosen',
            'audience_group_ids' => [$a->id, $b->id],
        ]))
        ->assertSessionHasNoErrors();

    $shift = $schedule->shifts()->sole();
    expect($shift->audience->value)->toBe('chosen');
    expect($shift->audienceGroups->modelKeys())->toEqualCanonicalizing([$a->id, $b->id]);
});

it('rejects chosen while the setting is off', function () {
    $group = chosenAuthoringGroup(chosenAudiences: false);
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);

    $this->actingAs(chosenAuthoringScheduler($group))
        ->post(route('shifts.store', ['schedule' => $schedule->id]), chosenShiftPayload($schedule, [
            'audience' => 'chosen',
            'audience_group_ids' => [$group->id],
        ]))
        ->assertSessionHasErrors('audience');

    expect($schedule->shifts()->count())->toBe(0);
});

dataset('bad chosen groups', [
    'none' => fn () => [],
    'an archived Group' => fn () => [Group::factory()->program()->create(['lifecycle_state' => LifecycleState::Archived])->id],
    'a Group that does not exist' => fn () => [999999],
]);

it('rejects chosen with no valid Groups', function (array $ids) {
    $group = chosenAuthoringGroup();
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);

    $this->actingAs(chosenAuthoringScheduler($group))
        ->post(route('shifts.store', ['schedule' => $schedule->id]), chosenShiftPayload($schedule, [
            'audience' => 'chosen',
            'audience_group_ids' => $ids,
        ]))
        ->assertSessionHasErrors('audience_group_ids');

    expect($schedule->shifts()->count())->toBe(0);
})->with('bad chosen groups');

it('ignores Groups sent with the open audience', function () {
    $group = chosenAuthoringGroup();
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);

    $this->actingAs(chosenAuthoringScheduler($group))
        ->post(route('shifts.store', ['schedule' => $schedule->id]), chosenShiftPayload($schedule, [
            'audience' => 'open',
            'audience_group_ids' => [Group::factory()->program()->create()->id],
        ]))
        ->assertSessionHasNoErrors();

    expect($schedule->shifts()->sole()->audienceGroups)->toHaveCount(0);
});

// --- Edit shift -----------------------------------------------------------------

it('edits a Shift to chosen and back to group, clearing its Groups', function () {
    $group = chosenAuthoringGroup();
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id]);
    $other = Group::factory()->program()->create();
    $scheduler = chosenAuthoringScheduler($group);

    $this->actingAs($scheduler)
        ->patch(route('shifts.update', ['shift' => $shift->id]), ['audience' => 'chosen', 'audience_group_ids' => [$other->id]])
        ->assertSessionHasNoErrors();
    expect($shift->refresh()->audienceGroups->modelKeys())->toBe([$other->id]);

    $this->actingAs($scheduler)
        ->patch(route('shifts.update', ['shift' => $shift->id]), ['audience' => 'group'])
        ->assertSessionHasNoErrors();
    expect($shift->refresh()->audience->value)->toBe('group');
    expect($shift->audienceGroups)->toHaveCount(0);
});

it('keeps a Chosen Shift’s Groups on a capacity-only edit', function () {
    $group = chosenAuthoringGroup();
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id, 'audience' => 'chosen']);
    $other = Group::factory()->program()->create();
    $shift->audienceGroups()->attach($other);

    $this->actingAs(chosenAuthoringScheduler($group))
        ->patch(route('shifts.update', ['shift' => $shift->id]), ['capacity' => 5])
        ->assertSessionHasNoErrors();

    expect($shift->refresh()->audienceGroups->modelKeys())->toBe([$other->id]);
});

it('makes an edit pick group or open once the setting is off', function () {
    $group = chosenAuthoringGroup(chosenAudiences: false);
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id, 'audience' => 'chosen']);
    $other = Group::factory()->program()->create();
    $shift->audienceGroups()->attach($other);

    $this->actingAs(chosenAuthoringScheduler($group))
        ->patch(route('shifts.update', ['shift' => $shift->id]), ['audience' => 'chosen', 'audience_group_ids' => [$other->id]])
        ->assertSessionHasErrors('audience');
});

// --- Bulk create ----------------------------------------------------------------

it('bulk-creates Chosen Shifts that each carry the Groups', function () {
    $group = chosenAuthoringGroup();
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);
    $other = Group::factory()->program()->create();

    $this->actingAs(chosenAuthoringScheduler($group))
        ->post(route('shifts.bulk-store', ['schedule' => $schedule->id]), [
            'times' => [['starts_time' => '10:00', 'ends_time' => '12:00']],
            'days_of_week' => [1],
            'from_date' => $schedule->starts_on->format('Y-m-d'),
            'to_date' => $schedule->ends_on->format('Y-m-d'),
            'audience' => 'chosen',
            'audience_group_ids' => [$other->id],
        ])
        ->assertSessionHasNoErrors();

    $shifts = $schedule->shifts()->with('audienceGroups')->get();
    expect($shifts)->not->toBeEmpty();
    $shifts->each(function (Shift $shift) use ($other) {
        expect($shift->audience->value)->toBe('chosen');
        expect($shift->audienceGroups->modelKeys())->toBe([$other->id]);
    });
});

it('rejects a bulk chosen run while the setting is off', function () {
    $group = chosenAuthoringGroup(chosenAudiences: false);
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);

    $this->actingAs(chosenAuthoringScheduler($group))
        ->post(route('shifts.bulk-store', ['schedule' => $schedule->id]), [
            'times' => [['starts_time' => '10:00', 'ends_time' => '12:00']],
            'days_of_week' => [1],
            'from_date' => $schedule->starts_on->format('Y-m-d'),
            'to_date' => $schedule->ends_on->format('Y-m-d'),
            'audience' => 'chosen',
            'audience_group_ids' => [$group->id],
        ])
        ->assertSessionHasErrors('audience');

    expect($schedule->shifts()->count())->toBe(0);
});
