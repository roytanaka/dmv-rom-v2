<?php

use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupList;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The "Choose who can sign up" setting (#1012, ADR-0021 §4, ADR-0027). A Scheduler or Chair turns
 * it on from the Settings tab, through the same gate as the self-serve card. While on, the
 * Scheduling tab sends the shift forms the Groups and saved lists to choose from.
 */

/** A Member of $group carrying an optional role. */
function audienceSettingsMemberOf(Group $group, ?Role $role = null): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);

    if ($role !== null) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    return $member;
}

it('lets a Scheduler turn the setting on and off', function () {
    $group = Group::factory()->program()->create();
    $scheduler = audienceSettingsMemberOf($group, Role::Scheduler);

    $this->actingAs($scheduler)
        ->patch(route('groups.audience-settings.update', ['group' => $group]), ['chosen_audiences' => true])
        ->assertRedirect();
    expect($group->refresh()->chosen_audiences)->toBeTrue();

    $this->actingAs($scheduler)
        ->patch(route('groups.audience-settings.update', ['group' => $group]), ['chosen_audiences' => false])
        ->assertRedirect();
    expect($group->refresh()->chosen_audiences)->toBeFalse();
});

it('lets a Chair turn the setting on', function () {
    $group = Group::factory()->program()->create();

    $this->actingAs(audienceSettingsMemberOf($group, Role::Chair))
        ->patch(route('groups.audience-settings.update', ['group' => $group]), ['chosen_audiences' => true])
        ->assertRedirect();

    expect($group->refresh()->chosen_audiences)->toBeTrue();
});

it('forbids a plain member and an admin of another Group', function () {
    $group = Group::factory()->program()->create();
    $other = Group::factory()->program()->create();

    foreach ([audienceSettingsMemberOf($group), audienceSettingsMemberOf($other, Role::Scheduler)] as $actor) {
        $this->actingAs($actor)
            ->patch(route('groups.audience-settings.update', ['group' => $group]), ['chosen_audiences' => true])
            ->assertForbidden();
    }

    expect($group->refresh()->chosen_audiences)->toBeFalse();
});

it('forbids the setting on a Group that runs no scheduling', function () {
    $group = Group::factory()->create(['has_scheduling' => false]);

    $this->actingAs(audienceSettingsMemberOf($group, Role::Chair))
        ->patch(route('groups.audience-settings.update', ['group' => $group]), ['chosen_audiences' => true])
        ->assertForbidden();
});

it('sends the card its value and whether the Group is Private', function () {
    $group = Group::factory()->program()->create(['chosen_audiences' => true, 'listing_visibility' => 'private']);

    $this->actingAs(audienceSettingsMemberOf($group, Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageAudiences', true)
            ->where('settings.audiences', ['enabled' => true, 'private' => true]));
});

it('sends the shift forms the Groups and saved lists only while the setting is on', function () {
    $group = Group::factory()->program()->create(['chosen_audiences' => true]);
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);
    $friends = Group::factory()->create([
        'name' => 'Friends of Textiles',
        'parent_id' => Group::factory()->container()->create()->id,
        'has_scheduling' => true,
    ]);
    $list = GroupList::factory()->create(['name' => 'MIS']);
    $list->groups()->attach([$group->id, $friends->id]);
    $scheduler = audienceSettingsMemberOf($group, Role::Scheduler);

    $this->actingAs($scheduler)
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.audience_choices.groups', fn ($groups) => collect($groups)->pluck('id')->contains($friends->id))
            ->where('scheduling.audience_choices.lists', fn ($lists) => collect($lists)->firstWhere('name', 'MIS')['group_ids'] == collect([$group->id, $friends->id])->sort()->values()->all()));

    $group->update(['chosen_audiences' => false]);

    $this->actingAs($scheduler)
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.audience_choices', null));
});

it('names a Chosen Shift’s Groups on its card for a schedule admin only', function () {
    $group = Group::factory()->program()->publicListing()->create(['chosen_audiences' => true]);
    $schedule = Schedule::factory()->published()->create(['group_id' => $group->id]);
    $docents = Group::factory()->create(['name' => 'Docents']);
    $shift = Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'audience' => 'chosen',
        'starts_at' => now()->startOfMonth()->addDays(9)->setTime(14, 0),
        'ends_at' => now()->startOfMonth()->addDays(9)->setTime(16, 0),
    ]);
    $shift->audienceGroups()->attach($docents);

    $this->actingAs(audienceSettingsMemberOf($group, Role::Scheduler))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open.shifts.0.audience_groups', [['id' => $docents->id, 'name' => 'Docents']]));

    $this->actingAs(audienceSettingsMemberOf($group))
        ->get(route('groups.scheduling.show', ['group' => $group, 'schedule' => $schedule->id]))
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.open.shifts.0.audience_groups', []));
});
