<?php

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Donation;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\HoursRecord;
use App\Models\Member;
use App\Support\Flags\Rollout;
use Illuminate\Support\Collection;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;

/*
 * Remove a Donor from a Friends Group roster (#1211, spec #1205, ADR-0038 §16): the roster's
 * hard-remove on a Donor-standing membership deletes it and its Donations, and deletes the person
 * too when they are a Donor with no other Memberships and no Hours records. Asserted from outside:
 * HTTP responses, Inertia props and stored rows.
 */

beforeEach(function () {
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => true]);
});

function removeDonorGroup(): Group
{
    return Group::factory()->create(['takes_donors' => true]);
}

function removeDonorOfficer(Group $group, Role $role = Role::Secretary): Member
{
    $member = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id])
        ->roles()->create(['role' => $role]);

    return $member;
}

/** A Donor-standing membership in the Group for a person of the given Category, with one Donation. */
function removableDonor(Group $group, Category $category = Category::Donor): GroupMember
{
    $membership = GroupMember::factory()->status(MembershipStatus::Donor)->create([
        'group_id' => $group->id,
        'member_id' => Member::factory()->category($category)->create()->id,
    ]);
    $membership->donations()->create(['date' => '2026-03-01', 'amount' => '25.00']);

    return $membership;
}

function removeDonor(Member $actor, GroupMember $membership): TestResponse
{
    return test()->actingAs($actor)
        ->delete(route('group-members.destroy', ['membership' => $membership]));
}

it('deletes a Donor with no other Memberships and no Hours records, with the membership and its Donations', function () {
    $group = removeDonorGroup();
    $membership = removableDonor($group);

    removeDonor(removeDonorOfficer($group), $membership)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(GroupMember::find($membership->id))->toBeNull()
        ->and(Member::find($membership->member_id))->toBeNull()
        ->and(Donation::count())->toBe(0);
});

it('removes only the membership and its Donations when the Donor belongs to a second Group', function () {
    $group = removeDonorGroup();
    $membership = removableDonor($group);
    $other = GroupMember::factory()->status(MembershipStatus::Donor)->create([
        'group_id' => removeDonorGroup()->id,
        'member_id' => $membership->member_id,
    ]);

    removeDonor(removeDonorOfficer($group), $membership)->assertSessionHasNoErrors();

    expect(GroupMember::find($membership->id))->toBeNull()
        ->and(Donation::count())->toBe(0)
        ->and(Member::find($membership->member_id))->not->toBeNull()
        ->and(GroupMember::find($other->id))->not->toBeNull();
});

it('removes only the membership when the Donor has Hours records', function () {
    $group = removeDonorGroup();
    $membership = removableDonor($group);
    HoursRecord::factory()->create(['member_id' => $membership->member_id, 'group_id' => $group->id]);

    removeDonor(removeDonorOfficer($group), $membership)->assertSessionHasNoErrors();

    expect(GroupMember::find($membership->id))->toBeNull()
        ->and(Member::find($membership->member_id))->not->toBeNull();
});

it('removes only the membership of a Current Member with Donor standing', function () {
    $group = removeDonorGroup();
    $membership = removableDonor($group, Category::Active);

    removeDonor(removeDonorOfficer($group), $membership)->assertSessionHasNoErrors();

    expect(GroupMember::find($membership->id))->toBeNull()
        ->and(Donation::count())->toBe(0)
        ->and(Member::find($membership->member_id))->not->toBeNull();
});

it('lets the Chair and a parent officer remove a Donor', function () {
    $group = removeDonorGroup();
    $first = removableDonor($group);
    $second = removableDonor($group);
    $parent = Group::factory()->create();
    $group->update(['parent_id' => $parent->id]);

    removeDonor(removeDonorOfficer($group, Role::Chair), $first)->assertSessionHasNoErrors();
    removeDonor(removeDonorOfficer($parent), $second)->assertSessionHasNoErrors();

    expect(Member::find($first->member_id))->toBeNull()
        ->and(Member::find($second->member_id))->toBeNull();
});

it('refuses an ordinary member and an officer of another Group', function () {
    $group = removeDonorGroup();
    $membership = removableDonor($group);
    $ordinary = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $ordinary->id]);

    removeDonor($ordinary, $membership)->assertForbidden();
    removeDonor(removeDonorOfficer(removeDonorGroup()), $membership)->assertForbidden();

    expect(GroupMember::find($membership->id))->not->toBeNull()
        ->and(Member::find($membership->member_id))->not->toBeNull();
});

it('keeps today\'s hard-remove with the flag off: the person stays', function () {
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => false]);
    $group = removeDonorGroup();
    $membership = removableDonor($group);

    removeDonor(removeDonorOfficer($group), $membership)->assertSessionHasNoErrors();

    expect(GroupMember::find($membership->id))->toBeNull()
        ->and(Member::find($membership->member_id))->not->toBeNull();
});

/** The roster rows the viewer gets, keyed by membership id. */
function removeDonorRows(Member $viewer, Group $group): Collection
{
    return collect(test()->actingAs($viewer)
        ->get(route('groups.show', ['group' => $group, 'section' => 'roster']))
        ->assertOk()
        ->viewData('page')['props']['roster'])->keyBy('membership_id');
}

it('tells the confirmation whether the person or only the membership will go', function () {
    $group = removeDonorGroup();
    $alone = removableDonor($group);
    $current = removableDonor($group, Category::Active);
    $full = GroupMember::factory()->create(['group_id' => $group->id]);

    $rows = removeDonorRows(removeDonorOfficer($group), $group);

    expect($rows[$alone->id]['donor_removal'])->toBe('person')
        ->and($rows[$current->id]['donor_removal'])->toBe('membership')
        ->and($rows[$full->id]['donor_removal'])->toBeNull();
});

it('gives no Remove a Donor hint to an ordinary member or with the flag off', function () {
    $group = removeDonorGroup();
    $membership = removableDonor($group);
    $ordinary = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $ordinary->id]);

    expect(removeDonorRows($ordinary, $group)[$membership->id]['donor_removal'] ?? null)->toBeNull();

    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => false]);
    Feature::flushCache();

    expect(removeDonorRows(removeDonorOfficer($group), $group)[$membership->id]['donor_removal'])->toBeNull();
});
