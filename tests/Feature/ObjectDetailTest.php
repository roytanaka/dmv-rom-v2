<?php

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\DocumentFolder;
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
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Objects tab's detail (#1060, ADR-0039 §3). `?object=<id>` selects one of the Group's
 * Objects; the page then carries its detail beside the list: name, comment, status, its
 * information-package Folder, the two figures and Coming up.
 */

/** A Group that keeps Objects and runs scheduling. */
function objectDetailGroup(array $attributes = []): Group
{
    return Group::factory()->program()->create(['has_objects' => true, 'has_scheduling' => true, ...$attributes]);
}

/** A Member of $group carrying an optional role. */
function objectDetailMemberOf(Group $group, ?Role $role = null): Member
{
    $membership = GroupMember::factory()->create([
        'group_id' => $group->id,
        'member_id' => Member::factory()->create()->id,
        'status' => MembershipStatus::Full,
    ]);

    if ($role !== null) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    return $membership->member;
}

/** A Sign-up in $group carrying $object, on a Shift starting at $startsAt. */
function objectDetailSignUp(Group $group, HandlingObject $object, CarbonImmutable $startsAt, array $member = [], ?ShiftKind $kind = null): SignUp
{
    $shift = Shift::factory()->create([
        'schedule_id' => Schedule::factory()->create(['group_id' => $group->id])->id,
        'starts_at' => $startsAt,
        'ends_at' => $startsAt->addHours(2),
        'shift_kind_id' => $kind?->id,
    ]);
    $signUp = SignUp::factory()->create(['shift_id' => $shift->id, 'member_id' => Member::factory()->create($member)->id]);
    $object->signUps()->attach($signUp);

    return $signUp;
}

/** The Objects tab of $group, with $object selected. */
function objectDetailUrl(Group $group, HandlingObject|int $object): string
{
    return route('groups.show', ['group' => $group, 'section' => 'objects', 'object' => $object instanceof HandlingObject ? $object->id : $object]);
}

it('selects the Object named in the address and sends its detail', function () {
    $group = objectDetailGroup();
    $drum = HandlingObject::factory()->unavailable()->create(['group_id' => $group->id, 'name' => 'Drum', 'comment' => 'At conservation']);

    $this->actingAs(objectDetailMemberOf($group))
        ->get(objectDetailUrl($group, $drum))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('objects.selected.id', $drum->id)
            ->where('objects.selected.name', 'Drum')
            ->where('objects.selected.status', 'unavailable')
            ->where('objects.selected.comment', 'At conservation')
            ->where('objects.selected.folder', null)
            ->where('objects.selected.pastYear', 0)
            ->where('objects.selected.lastUsed', null)
            ->where('objects.selected.comingUp', []));
});

it('selects nothing for an unknown id, another Group\'s Object, or no id', function () {
    $group = objectDetailGroup();
    $elsewhere = HandlingObject::factory()->create(['group_id' => objectDetailGroup()->id]);
    $viewer = objectDetailMemberOf($group);

    foreach ([objectDetailUrl($group, 999999), objectDetailUrl($group, $elsewhere), route('groups.show', ['group' => $group, 'section' => 'objects'])] as $url) {
        $this->actingAs($viewer)->get($url)->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('objects.selected', null));
    }
});

it('selects an Archived Object for the Scheduler and Chair only', function (?Role $role, bool $selects) {
    $group = objectDetailGroup();
    $axe = HandlingObject::factory()->archived()->create(['group_id' => $group->id, 'name' => 'Axe']);

    $this->actingAs(objectDetailMemberOf($group, $role))
        ->get(objectDetailUrl($group, $axe))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $selects
            ? $page->where('objects.selected.id', $axe->id)
            : $page->where('objects.selected', null));
})->with([
    'Scheduler' => [Role::Scheduler, true],
    'Chair' => [Role::Chair, true],
    'plain Member' => [null, false],
]);

it('sends no detail behind the join notice', function () {
    $group = objectDetailGroup();
    $owl = HandlingObject::factory()->create(['group_id' => $group->id]);

    $this->actingAs(objectDetailMemberOf(objectDetailGroup()))
        ->get(objectDetailUrl($group, $owl))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('joinNotice', true)->where('objects.selected', null));
});

it('counts the past 12 months up to now, and gives the last past use', function () {
    CarbonImmutable::setTestNow('2026-12-15 15:00:00');
    $group = objectDetailGroup();
    $owl = HandlingObject::factory()->create(['group_id' => $group->id]);
    objectDetailSignUp($group, $owl, CarbonImmutable::parse('2025-12-15 16:00:00'));   // 364.96 days ago: in
    objectDetailSignUp($group, $owl, CarbonImmutable::parse('2025-12-15 14:00:00'));   // 365.04 days ago: out
    objectDetailSignUp($group, $owl, CarbonImmutable::parse('2026-12-10 14:00:00'));   // the last past use
    objectDetailSignUp($group, $owl, CarbonImmutable::parse('2026-12-20 14:00:00'));   // future: neither
    objectDetailSignUp($group, HandlingObject::factory()->create(['group_id' => $group->id]), CarbonImmutable::parse('2026-12-11 14:00:00'));

    $this->actingAs(objectDetailMemberOf($group))
        ->get(objectDetailUrl($group, $owl))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('objects.selected.pastYear', 2)
            ->where('objects.selected.lastUsed', '2026-12-10T14:00:00+00:00'));
});

it('lists the future Sign-ups carrying the Object as Coming up, soonest first', function () {
    CarbonImmutable::setTestNow('2026-12-15 15:00:00');
    $group = objectDetailGroup();
    $owl = HandlingObject::factory()->create(['group_id' => $group->id]);
    $cart = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Hands-on cart']);
    $later = objectDetailSignUp($group, $owl, CarbonImmutable::parse('2026-12-22 18:30:00'), ['first_name' => 'Paul', 'last_name' => 'Okafor'], $cart);
    $sooner = objectDetailSignUp($group, $owl, CarbonImmutable::parse('2026-12-19 15:00:00'), ['first_name' => 'Rosa', 'last_name' => 'Lindqvist']);
    objectDetailSignUp($group, $owl, CarbonImmutable::parse('2026-12-14 15:00:00'));

    $this->actingAs(objectDetailMemberOf($group))
        ->get(objectDetailUrl($group, $owl))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('objects.selected.comingUp', [
            ['id' => $sooner->id, 'startsAt' => '2026-12-19T15:00:00+00:00', 'member' => 'Rosa Lindqvist', 'kind' => null],
            ['id' => $later->id, 'startsAt' => '2026-12-22T18:30:00+00:00', 'member' => 'Paul Okafor', 'kind' => 'Hands-on cart'],
        ]));
});

it('leaves Coming up out while the Group runs no scheduling', function () {
    $group = objectDetailGroup(['has_scheduling' => false]);
    $owl = HandlingObject::factory()->create(['group_id' => $group->id]);
    objectDetailSignUp($group, $owl, CarbonImmutable::now()->addDays(3));

    $this->actingAs(objectDetailMemberOf($group))
        ->get(objectDetailUrl($group, $owl))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('objects.selected.comingUp', null));
});

it('links the information-package Folder for a reader who may open it', function () {
    $group = objectDetailGroup(['has_documents' => true]);
    $meteorites = DocumentFolder::factory()->create(['group_id' => $group->id, 'name' => 'Meteorites']);
    $nested = DocumentFolder::factory()->in($meteorites)->create(['name' => 'Iron']);
    $owl = HandlingObject::factory()->create(['group_id' => $group->id, 'folder_id' => $nested->id]);

    $this->actingAs(objectDetailMemberOf($group))
        ->get(objectDetailUrl($group, $owl))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('objects.selected.folder', [
            'id' => $nested->id,
            'name' => 'Iron',
            'href' => route('groups.documents.folder', ['group' => $group, 'folder' => $nested], absolute: false),
        ]));
});

it('names the Folder without a link for a reader who may not open it', function () {
    $group = objectDetailGroup(['has_documents' => true]);
    $folder = DocumentFolder::factory()->create(['group_id' => $group->id, 'name' => 'Meteorites']);
    $owl = HandlingObject::factory()->create(['group_id' => $group->id, 'folder_id' => $folder->id]);
    $group->update(['has_documents' => false]);

    $this->actingAs(objectDetailMemberOf($group))
        ->get(objectDetailUrl($group, $owl))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('objects.selected.folder', [
            'id' => $folder->id,
            'name' => 'Meteorites',
            'href' => null,
        ]));
});

it('clears the information package when its Folder is deleted', function () {
    $group = objectDetailGroup(['has_documents' => true]);
    $folder = DocumentFolder::factory()->create(['group_id' => $group->id]);
    $owl = HandlingObject::factory()->create(['group_id' => $group->id, 'folder_id' => $folder->id]);

    $folder->delete();

    expect($owl->fresh()->folder_id)->toBeNull();
});
