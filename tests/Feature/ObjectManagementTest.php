<?php

use App\Enums\ObjectStatus;
use App\Enums\Role;
use App\Models\DocumentFolder;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\HandlingObject;
use App\Models\Member;
use App\Models\Shift;
use App\Models\SignUp;
use App\Policies\SchedulePolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/*
 * Maintaining a Group's Objects (#584, #1058, #1059, ADR-0026 §3, ADR-0039 §1, §3a). A Scheduler or
 * Chair of a Group that keeps Objects adds and renames the Objects on their own Group, edits their
 * comment, and moves them between Available, Unavailable and Archived, through the
 * HandlingObjectPolicy `manage` gate. The routes 404 while `has_objects` is off. There is no
 * delete and no reorder: an Object is archived and restored, never removed, and always listed A
 * to Z. Prior art: ShiftKindManagementTest.
 */

/** A Group that keeps Objects. */
function objectGroup(array $attributes = []): Group
{
    return Group::factory()->program()->create(['has_objects' => true, ...$attributes]);
}

/** A Member of $group carrying an optional role. */
function objectMemberOf(Group $group, ?Role $role = null): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);

    if ($role !== null) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    return $member;
}

it('lets a Scheduler add an Object, Available and with no comment', function () {
    $group = objectGroup();
    $scheduler = objectMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Trilobite fossil'])
        ->assertRedirect();

    $added = $group->objects()->where('name', 'Trilobite fossil')->sole();
    expect($added->status)->toBe(ObjectStatus::Available);
    expect($added->comment)->toBeNull();
});

it('lets a Scheduler add an Object with a comment, stored as authored', function () {
    $group = objectGroup();
    $scheduler = objectMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Owl Skull', 'comment' => 'Handle with <b>care</b>'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($group->objects()->sole()->comment)->toBe('Handle with <b>care</b>');
});

it('lets a Chair rename an Object', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Ammonite']);
    $chair = objectMemberOf($group, role: Role::Chair);

    $this->actingAs($chair)
        ->patch(route('objects.update', ['object' => $object]), ['name' => 'Ammonite shell'])
        ->assertRedirect();

    expect($object->refresh()->name)->toBe('Ammonite shell');
});

it('lets a Scheduler mark an Object Unavailable, make it Available, archive and restore it', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    $scheduler = objectMemberOf($group, role: Role::Scheduler);

    foreach (['unavailable', 'available', 'archived', 'available'] as $status) {
        $this->actingAs($scheduler)
            ->patch(route('objects.update', ['object' => $object]), ['status' => $status])
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        expect($object->refresh()->status)->toBe(ObjectStatus::from($status));
    }
});

it('refuses an unknown status', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);

    $this->actingAs(objectMemberOf($group, role: Role::Scheduler))
        ->patch(route('objects.update', ['object' => $object]), ['status' => 'retired'])
        ->assertSessionHasErrors('status');

    expect($object->refresh()->status)->toBe(ObjectStatus::Available);
});

it('accepts a status change while a Sign-up carries the Object, and the Sign-up keeps it', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    $signUp = SignUp::factory()->create();
    $object->signUps()->attach($signUp);

    $this->actingAs(objectMemberOf($group, role: Role::Chair))
        ->patch(route('objects.update', ['object' => $object]), ['status' => 'archived'])
        ->assertSessionHasNoErrors();

    expect($signUp->objects()->pluck('objects.id')->all())->toBe([$object->id]);
});

it('lets a Chair set and clear an Object comment, stored as authored', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    $chair = objectMemberOf($group, role: Role::Chair);

    $this->actingAs($chair)
        ->patch(route('objects.update', ['object' => $object]), ['comment' => 'Cracked <i>jaw</i> — at conservation'])
        ->assertSessionHasNoErrors();
    expect($object->refresh()->comment)->toBe('Cracked <i>jaw</i> — at conservation');

    $this->actingAs($chair)
        ->patch(route('objects.update', ['object' => $object]), ['comment' => ''])
        ->assertSessionHasNoErrors();
    expect($object->refresh()->comment)->toBeNull();
});

it('refuses a comment over 255 characters', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    $chair = objectMemberOf($group, role: Role::Chair);

    $this->actingAs($chair)
        ->patch(route('objects.update', ['object' => $object]), ['comment' => str_repeat('a', 256)])
        ->assertSessionHasErrors('comment');
    $this->actingAs($chair)
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Owl', 'comment' => str_repeat('a', 256)])
        ->assertSessionHasErrors('comment');

    $this->actingAs($chair)
        ->patch(route('objects.update', ['object' => $object]), ['comment' => str_repeat('a', 255)])
        ->assertSessionHasNoErrors();
});

it('lists Objects through the pickable, listed and ordered scopes', function () {
    $group = objectGroup();
    $zebra = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Zebra Hoof']);
    $broken = HandlingObject::factory()->unavailable()->create(['group_id' => $group->id, 'name' => 'Broken Drum']);
    $archived = HandlingObject::factory()->archived()->create(['group_id' => $group->id, 'name' => 'Archived Axe']);
    $owl = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Owl Skull']);

    expect($group->objects()->pickable()->ordered()->pluck('id')->all())->toBe([$owl->id, $zebra->id]);
    expect($group->objects()->listed()->ordered()->pluck('id')->all())->toBe([$broken->id, $owl->id, $zebra->id]);
    expect($group->objects()->ordered()->pluck('id')->all())->toBe([$archived->id, $broken->id, $owl->id, $zebra->id]);
});

it('has no reorder route any more', function () {
    expect(Route::has('groups.objects.reorder'))->toBeFalse();
});

it('rejects a duplicate name in the same Group, Archived included, but allows it in a different Group', function () {
    $group = objectGroup();
    HandlingObject::factory()->archived()->create(['group_id' => $group->id, 'name' => 'Meteorite']);
    $other = objectGroup();
    HandlingObject::factory()->create(['group_id' => $other->id, 'name' => 'Meteorite']);
    $scheduler = objectMemberOf($group, role: Role::Scheduler);
    $otherScheduler = objectMemberOf($other, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Meteorite'])
        ->assertSessionHasErrors('name');

    // The same name is free in a different Group — uniqueness is scoped to the Group.
    $this->actingAs($otherScheduler)
        ->post(route('groups.objects.store', ['group' => $other]), ['name' => 'Trilobite fossil'])
        ->assertRedirect();
});

it('lets a rename keep the same name without a self-collision', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Ammonite']);
    $scheduler = objectMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->patch(route('objects.update', ['object' => $object]), ['name' => 'Ammonite'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();
});

it('forbids a plain member from every write', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    $plain = objectMemberOf($group);

    $this->actingAs($plain)
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Nope'])
        ->assertForbidden();
    $this->actingAs($plain)
        ->patch(route('objects.update', ['object' => $object]), ['name' => 'Nope'])
        ->assertForbidden();
    $this->actingAs($plain)
        ->patch(route('objects.update', ['object' => $object]), ['status' => 'archived'])
        ->assertForbidden();
});

it('forbids an admin of another Group from writing here', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    $foreignScheduler = objectMemberOf(objectGroup(), role: Role::Scheduler);

    $this->actingAs($foreignScheduler)
        ->patch(route('objects.update', ['object' => $object]), ['name' => 'Nope'])
        ->assertForbidden();
});

it('links an Object to a Sign-up through the object_sign_up pivot', function () {
    // The pivot is created here so the schema is complete; the seats ticket puts it to use.
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    $signUp = SignUp::factory()->create();

    $object->signUps()->attach($signUp);

    expect($object->signUps()->pluck('sign_ups.id')->all())->toBe([$signUp->id]);
});

it('404s every write while the Group keeps no Objects, super-tier included', function () {
    $group = objectGroup(['has_objects' => false]);
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);

    foreach ([objectMemberOf($group, role: Role::Chair), Member::factory()->superTier()->create()] as $actor) {
        $this->actingAs($actor)
            ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Nope'])
            ->assertNotFound();
        $this->actingAs($actor)
            ->patch(route('objects.update', ['object' => $object]), ['status' => 'archived'])
            ->assertNotFound();
    }
});

it('lets the Chair maintain the Objects of a Group that keeps Objects but runs no scheduling', function () {
    $group = objectGroup(['has_scheduling' => false]);

    $this->actingAs(objectMemberOf($group, role: Role::Chair))
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Owl skull'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($group->objects()->pluck('name')->all())->toBe(['Owl skull']);
});

it('has no manageObjects ability on the SchedulePolicy any more', function () {
    expect(method_exists(SchedulePolicy::class, 'manageObjects'))->toBeFalse();
});

it('maps the old active flag to a status, active to Available and inactive to Archived', function () {
    $migration = require database_path('migrations/2026_12_15_000000_replace_active_with_status_on_objects_table.php');
    $group = objectGroup();

    // Step back to the pre-status schema, write one active and one retired row, then run it.
    $migration->down();
    DB::table('objects')->insert([
        ['group_id' => $group->id, 'name' => 'Owl Skull', 'active' => true, 'sort_order' => 1],
        ['group_id' => $group->id, 'name' => 'Old Drum', 'active' => false, 'sort_order' => 0],
    ]);
    $migration->up();

    expect(Schema::hasColumns('objects', ['active', 'sort_order']))->toBeFalse();
    expect(DB::table('objects')->orderBy('name')->pluck('status', 'name')->all())
        ->toBe(['Old Drum' => 'archived', 'Owl Skull' => 'available']);
});

// --- #1061: managed on the Objects tab ---------------------------------------

/** The Objects tab of $group. */
function objectTabUrl(Group $group): string
{
    return route('groups.show', ['group' => $group, 'section' => 'objects']);
}

it('adds an Object with one of the Group\'s Folders and returns to the tab with it selected', function () {
    $group = objectGroup(['has_documents' => true]);
    $folder = DocumentFolder::factory()->create(['group_id' => $group->id, 'name' => 'Fossils']);

    $response = $this->actingAs(objectMemberOf($group, role: Role::Scheduler))
        ->from(objectTabUrl($group))
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Trilobite fossil', 'folder_id' => $folder->id])
        ->assertSessionHasNoErrors();

    $added = $group->objects()->sole();
    expect($added->folder_id)->toBe($folder->id);
    $response->assertRedirect(objectTabUrl($group).'?object='.$added->id);
});

it('refuses a Folder of another Group on add and on edit', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    $foreign = DocumentFolder::factory()->create();
    $scheduler = objectMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Owl', 'folder_id' => $foreign->id])
        ->assertSessionHasErrors('folder_id');
    $this->actingAs($scheduler)
        ->patch(route('objects.update', ['object' => $object]), ['folder_id' => $foreign->id])
        ->assertSessionHasErrors('folder_id');

    expect($object->refresh()->folder_id)->toBeNull();
});

it('lets a Chair change an Object\'s Folder and clear it', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    $folder = DocumentFolder::factory()->create(['group_id' => $group->id]);
    $chair = objectMemberOf($group, role: Role::Chair);

    $this->actingAs($chair)
        ->patch(route('objects.update', ['object' => $object]), ['folder_id' => $folder->id])
        ->assertSessionHasNoErrors();
    expect($object->refresh()->folder_id)->toBe($folder->id);

    $this->actingAs($chair)
        ->patch(route('objects.update', ['object' => $object]), ['folder_id' => null])
        ->assertSessionHasNoErrors();
    expect($object->refresh()->folder_id)->toBeNull();
});

it('refuses a name an Archived Object has, naming that Object so the dialog can offer Restore', function () {
    $group = objectGroup();
    $archived = HandlingObject::factory()->archived()->create(['group_id' => $group->id, 'name' => 'Meteorite']);

    $this->actingAs(objectMemberOf($group, role: Role::Scheduler))
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Meteorite'])
        ->assertSessionHasErrors(['name', 'archived' => (string) $archived->id]);

    expect($group->objects()->count())->toBe(1);
});

it('refuses a name a listed Object has without offering a Restore', function () {
    $group = objectGroup();
    HandlingObject::factory()->unavailable()->create(['group_id' => $group->id, 'name' => 'Meteorite']);

    $this->actingAs(objectMemberOf($group, role: Role::Scheduler))
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Meteorite'])
        ->assertSessionHasErrors('name')
        ->assertSessionDoesntHaveErrors('archived');
});

it('counts the future Sign-ups carrying an Object for the status warning', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    foreach (['+1 day', '+2 weeks', '-1 day'] as $when) {
        $signUp = SignUp::factory()->create([
            'shift_id' => Shift::factory()->create(['starts_at' => now()->modify($when), 'ends_at' => now()->modify($when)->addHour()])->id,
        ]);
        $object->signUps()->attach($signUp);
    }

    $this->actingAs(objectMemberOf($group, role: Role::Scheduler))
        ->getJson(route('objects.upcoming', ['object' => $object]))
        ->assertOk()
        ->assertExactJson(['count' => 2]);
});

it('refuses the upcoming count to a plain Member, and 404s it while the Group keeps no Objects', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);

    $this->actingAs(objectMemberOf($group))
        ->getJson(route('objects.upcoming', ['object' => $object]))
        ->assertForbidden();

    $group->update(['has_objects' => false]);
    $this->actingAs(objectMemberOf($group, role: Role::Chair))
        ->getJson(route('objects.upcoming', ['object' => $object]))
        ->assertNotFound();
});

it('forbids a plain Member from changing the Folder', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    $folder = DocumentFolder::factory()->create(['group_id' => $group->id]);

    $this->actingAs(objectMemberOf($group))
        ->patch(route('objects.update', ['object' => $object]), ['folder_id' => $folder->id])
        ->assertForbidden();
});

it('returns the officer to the selected Object on the tab after an edit or a refused add', function () {
    $group = objectGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Meteorite']);
    $scheduler = objectMemberOf($group, role: Role::Scheduler);
    $selectedUrl = objectTabUrl($group).'?object='.$object->id;

    $this->actingAs($scheduler)
        ->from($selectedUrl)
        ->patch(route('objects.update', ['object' => $object]), ['status' => 'unavailable'])
        ->assertRedirect($selectedUrl);
    $this->actingAs($scheduler)
        ->from($selectedUrl)
        ->post(route('groups.objects.store', ['group' => $group]), ['name' => 'Meteorite'])
        ->assertRedirect($selectedUrl)
        ->assertSessionHasErrors('name');
});
