<?php

use App\Enums\LifecycleState;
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
 * Saved group lists (#1012, ADR-0021 §4, ADR-0036): the super-tier creates, renames, edits and
 * deletes them in DMV Settings. A Shift form expands a list into its chosen Groups at save time,
 * so editing a list later leaves existing Shifts alone.
 */

function groupListsSuperTier(): Member
{
    return Member::factory()->superTier()->create();
}

it('shows the Group lists section to the super-tier, in both locales', function () {
    $list = GroupList::factory()->create(['name' => 'MIS']);
    $docents = Group::factory()->program()->create(['name' => 'Docents']);
    $list->groups()->attach($docents);

    $this->actingAs(groupListsSuperTier())
        ->get(route('officer.settings.group-lists'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('officer/settings/GroupLists')
            ->where('lists.0.name', 'MIS')
            ->where('lists.0.groups', [['id' => $docents->id, 'name' => 'Docents']])
            ->where('groups', fn ($groups) => collect($groups)->pluck('id')->contains($docents->id)));

    $member = groupListsSuperTier();
    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->actingAs($member)
            ->get('/fr/officier/parametres/listes-de-groupes')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('officer/settings/GroupLists')->where('locale', 'fr'));
    });
});

it('forbids anyone but the super-tier', function () {
    $group = Group::factory()->program()->create();
    $chair = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $chair->id]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Chair]);
    $list = GroupList::factory()->create();

    $this->actingAs($chair)->get(route('officer.settings.group-lists'))->assertForbidden();
    $this->actingAs($chair)->post(route('dmv-settings.group-lists.store'), ['name' => 'X', 'group_ids' => [$group->id]])->assertForbidden();
    $this->actingAs($chair)->patch(route('dmv-settings.group-lists.update', ['groupList' => $list]), ['name' => 'X', 'group_ids' => [$group->id]])->assertForbidden();
    $this->actingAs($chair)->delete(route('dmv-settings.group-lists.destroy', ['groupList' => $list]))->assertForbidden();

    expect(GroupList::count())->toBe(1);
});

it('creates, renames, edits and deletes a list', function () {
    [$a, $b] = [Group::factory()->program()->create(), Group::factory()->program()->create()];
    $actor = groupListsSuperTier();

    $this->actingAs($actor)
        ->post(route('dmv-settings.group-lists.store'), ['name' => 'MIS', 'group_ids' => [$a->id]])
        ->assertSessionHasNoErrors();
    $list = GroupList::sole();
    expect($list->groups->modelKeys())->toBe([$a->id]);

    $this->actingAs($actor)
        ->patch(route('dmv-settings.group-lists.update', ['groupList' => $list]), ['name' => 'Program groups', 'group_ids' => [$b->id]])
        ->assertSessionHasNoErrors();
    $list->refresh();
    expect($list->name)->toBe('Program groups');
    expect($list->groups->modelKeys())->toBe([$b->id]);

    $this->actingAs($actor)
        ->delete(route('dmv-settings.group-lists.destroy', ['groupList' => $list]))
        ->assertRedirect();
    expect(GroupList::count())->toBe(0);
});

it('rejects a list with no name, a taken name, no Groups or an archived Group', function () {
    GroupList::factory()->create(['name' => 'MIS']);
    $group = Group::factory()->program()->create();
    $archived = Group::factory()->program()->create(['lifecycle_state' => LifecycleState::Archived]);

    $this->actingAs(groupListsSuperTier())
        ->post(route('dmv-settings.group-lists.store'), ['name' => '', 'group_ids' => []])
        ->assertSessionHasErrors(['name', 'group_ids']);
    $this->actingAs(groupListsSuperTier())
        ->post(route('dmv-settings.group-lists.store'), ['name' => 'MIS', 'group_ids' => [$group->id]])
        ->assertSessionHasErrors('name');
    $this->actingAs(groupListsSuperTier())
        ->post(route('dmv-settings.group-lists.store'), ['name' => 'New', 'group_ids' => [$archived->id]])
        ->assertSessionHasErrors('group_ids');

    expect(GroupList::count())->toBe(1);
});

it('keeps its own name on a rename that changes only the Groups', function () {
    $list = GroupList::factory()->create(['name' => 'MIS']);

    $this->actingAs(groupListsSuperTier())
        ->patch(route('dmv-settings.group-lists.update', ['groupList' => $list]), ['name' => 'MIS', 'group_ids' => [Group::factory()->program()->create()->id]])
        ->assertSessionHasNoErrors();
});

it('leaves a saved Chosen Shift alone when its list changes later', function () {
    $owner = Group::factory()->program()->create(['chosen_audiences' => true]);
    $schedule = Schedule::factory()->create(['group_id' => $owner->id]);
    [$a, $b] = [Group::factory()->program()->create(), Group::factory()->program()->create()];
    $list = GroupList::factory()->create();
    $list->groups()->attach($a);
    $shift = Shift::factory()->create(['schedule_id' => $schedule->id, 'audience' => 'chosen']);
    $shift->audienceGroups()->attach($list->groups->modelKeys());

    $this->actingAs(groupListsSuperTier())
        ->patch(route('dmv-settings.group-lists.update', ['groupList' => $list]), ['name' => $list->name, 'group_ids' => [$b->id]])
        ->assertSessionHasNoErrors();
    $this->actingAs(groupListsSuperTier())->delete(route('dmv-settings.group-lists.destroy', ['groupList' => $list]));

    expect($shift->refresh()->audienceGroups->modelKeys())->toBe([$a->id]);
});
