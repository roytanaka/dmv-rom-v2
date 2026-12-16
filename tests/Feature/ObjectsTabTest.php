<?php

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\DocumentFolder;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\HandlingObject;
use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Objects tab (#1059, ADR-0039 §1, §3). Members of a Group with `has_objects` on see its
 * Available and Unavailable Objects A to Z, never the Archived ones. Non-members get the tab with
 * the join notice and no Object data (ADR-0037 §2). The tab 404s while `has_objects` is off.
 */

/** A Group that keeps Objects. */
function objectsTabGroup(array $attributes = []): Group
{
    return Group::factory()->program()->create(['has_objects' => true, ...$attributes]);
}

/** A Member of $group carrying an optional role. */
function objectsTabMemberOf(Group $group, ?Role $role = null, MembershipStatus $status = MembershipStatus::Full): Member
{
    $membership = GroupMember::factory()->create([
        'group_id' => $group->id,
        'member_id' => Member::factory()->create()->id,
        'status' => $status,
    ]);

    if ($role !== null) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    return $membership->member;
}

it('shows a Member the Available and Unavailable Objects A to Z, with their status and comment', function () {
    $group = objectsTabGroup();
    $zebra = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Zebra hoof']);
    $drum = HandlingObject::factory()->unavailable()->create(['group_id' => $group->id, 'name' => 'Drum', 'comment' => 'At conservation']);
    HandlingObject::factory()->archived()->create(['group_id' => $group->id, 'name' => 'Axe']);
    $amber = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Amber with insect']);
    HandlingObject::factory()->create(['group_id' => objectsTabGroup()->id, 'name' => 'Elsewhere']);

    $this->actingAs(objectsTabMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'objects']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('groups/Show')
            ->where('section', 'objects')
            ->where('group.capabilities.objects', true)
            ->where('joinNotice', false)
            ->where('objects.can.manage', false)
            ->where('objects.list', [
                ['id' => $amber->id, 'name' => 'Amber with insect', 'status' => 'available', 'comment' => null],
                ['id' => $drum->id, 'name' => 'Drum', 'status' => 'unavailable', 'comment' => 'At conservation'],
                ['id' => $zebra->id, 'name' => 'Zebra hoof', 'status' => 'available', 'comment' => null],
            ]));
});

it('serves the tab under /fr/objets', function () {
    $group = objectsTabGroup();
    $viewer = objectsTabMemberOf($group);

    $this->withLocaleRoutes('fr', function () use ($group, $viewer) {
        $this->actingAs($viewer)
            ->get("/fr/groupes/{$group->slug}/objets")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('section', 'objects'));
    });
});

it('shows a non-member the join notice and no Object data', function () {
    $group = objectsTabGroup();
    HandlingObject::factory()->create(['group_id' => $group->id]);

    $this->actingAs(objectsTabMemberOf(objectsTabGroup()))
        ->get(route('groups.show', ['group' => $group, 'section' => 'objects']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('section', 'objects')
            ->where('joinNotice', true)
            ->where('objects.list', []));
});

it('shows a Member whose Membership no longer counts the join notice', function (MembershipStatus $status) {
    $group = objectsTabGroup();
    HandlingObject::factory()->create(['group_id' => $group->id]);

    $this->actingAs(objectsTabMemberOf($group, status: $status))
        ->get(route('groups.show', ['group' => $group, 'section' => 'objects']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('joinNotice', true)
            ->where('objects.list', []));
})->with([MembershipStatus::Resigned, MembershipStatus::Deceased, MembershipStatus::Inactive]);

it('lets the super-tier see the tab without a Membership, and manage', function () {
    $group = objectsTabGroup();
    HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Owl skull']);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'objects']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('joinNotice', false)
            ->where('objects.can.manage', true)
            ->where('objects.list.0.name', 'Owl skull'));
});

it('tells the Scheduler and the Chair they manage the Objects, and a plain Member not', function (?Role $role, bool $manages) {
    $group = objectsTabGroup();

    $this->actingAs(objectsTabMemberOf($group, $role))
        ->get(route('groups.show', ['group' => $group, 'section' => 'objects']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('objects.can.manage', $manages));
})->with([
    'Scheduler' => [Role::Scheduler, true],
    'Chair' => [Role::Chair, true],
    'Secretary' => [Role::Secretary, false],
    'plain Member' => [null, false],
]);

it('lets the Chair manage the Objects of a Group that keeps Objects but runs no scheduling', function () {
    $group = objectsTabGroup(['has_scheduling' => false]);

    $this->actingAs(objectsTabMemberOf($group, Role::Chair))
        ->get(route('groups.show', ['group' => $group, 'section' => 'objects']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('objects.can.manage', true));
});

it('404s the tab when the Group keeps no Objects, super-tier included, and drops the capability flag', function () {
    $group = objectsTabGroup(['has_objects' => false]);
    $chair = objectsTabMemberOf($group, Role::Chair);

    $this->actingAs($chair)
        ->get(route('groups.show', ['group' => $group, 'section' => 'objects']))
        ->assertNotFound();

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'objects']))
        ->assertNotFound();

    $this->actingAs($chair)
        ->get(route('groups.show', ['group' => $group]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('group.capabilities.objects', false)
            ->where('objects.can.manage', false));
});

it('sends no Objects payload on other sections', function () {
    $group = objectsTabGroup();
    HandlingObject::factory()->create(['group_id' => $group->id]);

    $this->actingAs(objectsTabMemberOf($group))
        ->get(route('groups.show', ['group' => $group]))
        ->assertInertia(fn (Assert $page) => $page->where('objects.list', []));
});

it('gives a manager the Archived Objects A to Z and the Group\'s Folders by path, a Member neither', function () {
    $group = objectsTabGroup(['has_documents' => true]);
    $mammoth = HandlingObject::factory()->archived()->create(['group_id' => $group->id, 'name' => 'Mammoth tooth']);
    $crab = HandlingObject::factory()->archived()->create(['group_id' => $group->id, 'name' => 'Horseshoe crab']);
    HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Owl skull']);
    $rocks = DocumentFolder::factory()->create(['group_id' => $group->id, 'name' => 'Rocks']);
    $meteorites = DocumentFolder::factory()->create(['group_id' => $group->id, 'name' => 'Meteorites', 'parent_id' => $rocks->id]);
    $animals = DocumentFolder::factory()->create(['group_id' => $group->id, 'name' => 'Animals']);
    DocumentFolder::factory()->create(['name' => 'Elsewhere']);

    $this->actingAs(objectsTabMemberOf($group, Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'objects']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('objects.archived', [
                ['id' => $crab->id, 'name' => 'Horseshoe crab'],
                ['id' => $mammoth->id, 'name' => 'Mammoth tooth'],
            ])
            ->where('objects.folders', [
                ['id' => $animals->id, 'path' => 'Animals'],
                ['id' => $rocks->id, 'path' => 'Rocks'],
                ['id' => $meteorites->id, 'path' => 'Rocks / Meteorites'],
            ]));

    $this->actingAs(objectsTabMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'objects']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('objects.archived', null)
            ->where('objects.folders', null));
});

it('turns the Objects capability on for every Group that already owns an Object, and off for the rest', function () {
    $migration = require database_path('migrations/2026_12_15_000100_add_objects_capability_to_groups_table.php');
    $owner = Group::factory()->program()->create();
    $archivedOnly = Group::factory()->program()->create();
    $none = Group::factory()->program()->create();
    HandlingObject::factory()->create(['group_id' => $owner->id]);
    HandlingObject::factory()->archived()->create(['group_id' => $archivedOnly->id]);

    // Step back to the pre-capability schema, then run it on the existing Groups.
    $migration->down();
    $migration->up();

    expect(Group::query()->whereKey([$owner->id, $archivedOnly->id, $none->id])->pluck('has_objects', 'id')->all())
        ->toBe([$owner->id => true, $archivedOnly->id => true, $none->id => false]);
});
