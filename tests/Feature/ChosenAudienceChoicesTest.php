<?php

use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\Schedule;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Which Groups a Chosen Shift or a saved group list may name (#1054, ADR-0021 §4): active
 * Groups with scheduling on that are a Program, a Cohort, or a Standing committee placed
 * directly under a Container (the Friends groups). Committees under a Program, working
 * groups, projects and Groups with scheduling off are left out.
 */

/** A Container section, the parent of Friends-style standing committees. */
function choicesContainer(): Group
{
    return Group::factory()->container()->create();
}

dataset('pickable groups', [
    'a Program' => fn () => Group::factory()->program()->create(),
    'a Cohort' => fn () => Group::factory()->cohort()->create(['parent_id' => Group::factory()->program()->create()->id]),
    'a Friends committee with scheduling on' => fn () => Group::factory()->create([
        'parent_id' => choicesContainer()->id,
        'has_scheduling' => true,
    ]),
]);

dataset('unpickable groups', [
    'a Program with scheduling off' => fn () => Group::factory()->program()->create(['has_scheduling' => false]),
    'a Friends committee with scheduling off' => fn () => Group::factory()->create(['parent_id' => choicesContainer()->id]),
    'a committee under a Program, scheduling on' => fn () => Group::factory()->create([
        'parent_id' => Group::factory()->program()->create()->id,
        'has_scheduling' => true,
    ]),
    'a parentless committee, scheduling on' => fn () => Group::factory()->create(['has_scheduling' => true]),
    'a working group, scheduling on' => fn () => Group::factory()->workingGroup()->create([
        'parent_id' => choicesContainer()->id,
        'has_scheduling' => true,
    ]),
    'a project, scheduling on' => fn () => Group::factory()->project()->create(['has_scheduling' => true]),
    'a Container' => fn () => Group::factory()->container()->create(['has_scheduling' => true]),
    'an archived Program' => fn () => Group::factory()->program()->archived()->create(),
]);

it('offers the Group', function (Group $group) {
    expect(Group::query()->audienceChoices()->pluck('id')->all())->toContain($group->id);
})->with('pickable groups');

it('does not offer the Group', function (Group $group) {
    expect(Group::query()->audienceChoices()->pluck('id')->all())->not->toContain($group->id);
})->with('unpickable groups');

it('orders the choices by name', function () {
    Group::factory()->program()->create(['name' => 'Zebra']);
    Group::factory()->program()->create(['name' => 'Aardvark']);

    expect(Group::query()->audienceChoices()->pluck('name')->all())->toBe(['Aardvark', 'Zebra']);
});

it('rejects a Chosen Shift that names a Group outside the set', function (Group $excluded) {
    $group = Group::factory()->program()->create(['chosen_audiences' => true]);
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);
    $scheduler = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $scheduler->id]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Scheduler]);
    $day = $schedule->starts_on->copy()->addDays(9)->format('Y-m-d');

    $this->actingAs($scheduler)
        ->post(route('shifts.store', ['schedule' => $schedule->id]), [
            'starts_at' => "{$day}T10:00",
            'ends_at' => "{$day}T13:00",
            'capacity' => 2,
            'audience' => 'chosen',
            'audience_group_ids' => [$group->id, $excluded->id],
        ])
        ->assertSessionHasErrors('audience_group_ids');

    expect($schedule->shifts()->count())->toBe(0);
})->with('unpickable groups');

it('preselects the owning Group only when it can be picked', function (bool $pickable) {
    $group = $pickable
        ? Group::factory()->program()->create(['chosen_audiences' => true])
        : Group::factory()->workingGroup()->create(['has_scheduling' => true, 'chosen_audiences' => true]);
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);
    $scheduler = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $scheduler->id]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Scheduler]);

    $this->actingAs($scheduler)
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.audience_choices.owner_id', $pickable ? $group->id : null));
})->with(['a Program owner' => true, 'a working group owner' => false]);
