<?php

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Favourite;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\HandlingObject;
use App\Models\Member;
use App\Support\Objects\FavouritePayloads;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Favourites (#1062, ADR-0039 §3, §8, amended): one Member's note on one Object, on the Objects
 * tab's Favourites view. Any Member adds one per Object, and posting likes it. A Member likes a
 * Favourite once, never their own twice. The poster changes or removes it; a manager (Scheduler or
 * Chair) removes any. Favourites on Archived Objects are hidden; on Unavailable Objects they show.
 */

/** A Group that keeps Objects. */
function favouritesGroup(): Group
{
    return Group::factory()->program()->create(['has_objects' => true]);
}

/** A Member of $group carrying an optional role. */
function favouritesMemberOf(Group $group, ?Role $role = null, array $memberAttributes = []): Member
{
    $membership = GroupMember::factory()->create([
        'group_id' => $group->id,
        'member_id' => Member::factory()->create($memberAttributes)->id,
        'status' => MembershipStatus::Full,
    ]);

    if ($role !== null) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    return $membership->member;
}

/** $poster's Favourite on $object, with the poster's own like (as posting adds it). */
function favouriteBy(Member $poster, HandlingObject $object, string $why = 'It starts a conversation.'): Favourite
{
    $favourite = Favourite::factory()->create(['member_id' => $poster->id, 'object_id' => $object->id, 'why' => $why]);
    $favourite->likers()->attach($poster->id);

    return $favourite;
}

function objectsTabUrl(Group $group, array $query = []): string
{
    return route('groups.show', ['group' => $group, 'section' => 'objects', ...$query]);
}

it('lists every Favourite in the Group by Object, with the note, the poster and the likes', function () {
    $group = favouritesGroup();
    $viewer = favouritesMemberOf($group);
    $margaret = favouritesMemberOf($group, memberAttributes: ['first_name' => 'Margaret', 'last_name' => 'Chen']);
    $paul = favouritesMemberOf($group, memberAttributes: ['first_name' => 'Paul', 'last_name' => 'Okafor']);
    $trilobite = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Trilobite fossil']);
    $amber = HandlingObject::factory()->unavailable()->create(['group_id' => $group->id, 'name' => 'Amber with insect']);
    $axe = HandlingObject::factory()->archived()->create(['group_id' => $group->id, 'name' => 'Axe']);

    $onTrilobite = favouriteBy($paul, $trilobite, 'Small enough for little hands.');
    $onAmber = favouriteBy($margaret, $amber, 'Children lean right in.');
    $onAmber->likers()->attach($paul->id);
    favouriteBy($margaret, $axe, 'Hidden while archived.');
    favouriteBy(favouritesMemberOf($other = favouritesGroup()), HandlingObject::factory()->create(['group_id' => $other->id]));

    $this->actingAs($viewer)
        ->get(objectsTabUrl($group, ['view' => 'favourites']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('favourites.view', 'favourites')
            ->where('favourites.list', [
                [
                    'id' => $onAmber->id, 'objectId' => $amber->id, 'object' => 'Amber with insect',
                    'why' => 'Children lean right in.', 'poster' => 'Margaret Chen', 'likes' => 2,
                    'mine' => false, 'liked' => false, 'canRemove' => false,
                ],
                [
                    'id' => $onTrilobite->id, 'objectId' => $trilobite->id, 'object' => 'Trilobite fossil',
                    'why' => 'Small enough for little hands.', 'poster' => 'Paul Okafor', 'likes' => 1,
                    'mine' => false, 'liked' => false, 'canRemove' => false,
                ],
            ]));
});

it('marks the viewer\'s own row, their likes, and what they may remove', function (?Role $role, bool $removesAny) {
    $group = favouritesGroup();
    $viewer = favouritesMemberOf($group, $role);
    $object = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Ammonite shell']);
    $other = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Coral specimen']);
    $third = HandlingObject::factory()->create(['group_id' => $group->id, 'name' => 'Meteorite fragment']);

    favouriteBy($viewer, $object);
    favouriteBy(favouritesMemberOf($group), $other)->likers()->attach($viewer->id);
    favouriteBy(favouritesMemberOf($group), $third);

    $this->actingAs($viewer)
        ->get(objectsTabUrl($group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('favourites.view', 'objects')
            ->where('favourites.list.0.mine', true)
            ->where('favourites.list.0.liked', true)
            ->where('favourites.list.0.canRemove', true)
            ->where('favourites.list.1.mine', false)
            ->where('favourites.list.1.liked', true)
            ->where('favourites.list.1.canRemove', $removesAny)
            ->where('favourites.list.2.liked', false)
            ->where('favourites.list.2.canRemove', $removesAny));
})->with([
    'a Member' => [null, false],
    'the Scheduler' => [Role::Scheduler, true],
    'the Chair' => [Role::Chair, true],
]);

it('offers Remove exactly where the FavouritePolicy allows it, so an Inactive poster gets none', function () {
    $group = favouritesGroup();
    $poster = favouritesMemberOf($group);
    $favourite = favouriteBy($poster, HandlingObject::factory()->create(['group_id' => $group->id]));

    // The poster goes Inactive: the policy no longer lets them change or remove it.
    $poster->memberships()->update(['status' => MembershipStatus::Inactive]);
    $poster = $poster->fresh();

    expect($poster->can('delete', $favourite->fresh()))->toBeFalse();
    expect(FavouritePayloads::tab($group, $poster, 'favourites')['list'][0])
        ->toMatchArray(['mine' => true, 'canRemove' => false]);
});

it('sends no Favourites behind the join notice', function () {
    $group = favouritesGroup();
    favouriteBy(favouritesMemberOf($group), HandlingObject::factory()->create(['group_id' => $group->id]));

    $this->actingAs(favouritesMemberOf(favouritesGroup()))
        ->get(objectsTabUrl($group, ['view' => 'favourites']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('joinNotice', true)
            ->where('favourites.list', []));
});

it('lets a Member add a Favourite, which comes with their own like', function () {
    $group = favouritesGroup();
    $poster = favouritesMemberOf($group);
    $object = HandlingObject::factory()->unavailable()->create(['group_id' => $group->id]);

    $this->actingAs($poster)
        ->post(route('groups.favourites.store', $group), ['object_id' => $object->id, 'why' => 'Older than the Earth.'])
        ->assertRedirect();

    $favourite = Favourite::sole();
    expect($favourite->member_id)->toBe($poster->id)
        ->and($favourite->object_id)->toBe($object->id)
        ->and($favourite->why)->toBe('Older than the Earth.')
        ->and($favourite->likers()->pluck('members.id')->all())->toBe([$poster->id]);
});

it('refuses a second Favourite by the same Member on the same Object', function () {
    $group = favouritesGroup();
    $poster = favouritesMemberOf($group);
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);
    favouriteBy($poster, $object);

    $this->actingAs($poster)
        ->post(route('groups.favourites.store', $group), ['object_id' => $object->id, 'why' => 'Again.'])
        ->assertSessionHasErrors('object_id');

    expect(Favourite::count())->toBe(1);
});

it('refuses a Favourite on an Archived Object or another Group\'s Object, and a note over 255 characters', function (Closure $payload, string $field) {
    $group = favouritesGroup();
    $poster = favouritesMemberOf($group);

    $this->actingAs($poster)
        ->post(route('groups.favourites.store', $group), $payload($group))
        ->assertSessionHasErrors($field);

    expect(Favourite::count())->toBe(0);
})->with([
    'archived' => [fn (Group $group) => ['object_id' => HandlingObject::factory()->archived()->create(['group_id' => $group->id])->id, 'why' => 'Gone.'], 'object_id'],
    'elsewhere' => [fn (Group $group) => ['object_id' => HandlingObject::factory()->create(['group_id' => favouritesGroup()->id])->id, 'why' => 'Not ours.'], 'object_id'],
    'too long' => [fn (Group $group) => ['object_id' => HandlingObject::factory()->create(['group_id' => $group->id])->id, 'why' => str_repeat('a', 256)], 'why'],
    'empty' => [fn (Group $group) => ['object_id' => HandlingObject::factory()->create(['group_id' => $group->id])->id, 'why' => ''], 'why'],
]);

it('refuses a non-member\'s Favourite with 403, and 404s while the Group keeps no Objects', function () {
    $group = favouritesGroup();
    $object = HandlingObject::factory()->create(['group_id' => $group->id]);

    $this->actingAs(favouritesMemberOf(favouritesGroup()))
        ->post(route('groups.favourites.store', $group), ['object_id' => $object->id, 'why' => 'Hi.'])
        ->assertForbidden();

    $group->update(['has_objects' => false]);

    $this->actingAs(favouritesMemberOf($group))
        ->post(route('groups.favourites.store', $group), ['object_id' => $object->id, 'why' => 'Hi.'])
        ->assertNotFound();

    expect(Favourite::count())->toBe(0);
});

it('lets a Member like a Favourite once', function () {
    $group = favouritesGroup();
    $liker = favouritesMemberOf($group);
    $favourite = favouriteBy(favouritesMemberOf($group), HandlingObject::factory()->create(['group_id' => $group->id]));

    $this->actingAs($liker)->post(route('favourites.like', $favourite))->assertRedirect()->assertSessionHasNoErrors();
    $this->actingAs($liker)->post(route('favourites.like', $favourite))->assertSessionHasErrors('favourite');

    expect($favourite->likers()->count())->toBe(2);
});

it('refuses the poster\'s like on their own Favourite and a non-member\'s like', function () {
    $group = favouritesGroup();
    $poster = favouritesMemberOf($group);
    $favourite = favouriteBy($poster, HandlingObject::factory()->create(['group_id' => $group->id]));

    $this->actingAs($poster)->post(route('favourites.like', $favourite))->assertForbidden();
    $this->actingAs(favouritesMemberOf(favouritesGroup()))->post(route('favourites.like', $favourite))->assertForbidden();

    expect($favourite->likers()->count())->toBe(1);
});

it('lets the poster change their note, and refuses anyone else, managers included', function (?Role $role) {
    $group = favouritesGroup();
    $poster = favouritesMemberOf($group);
    $favourite = favouriteBy($poster, HandlingObject::factory()->create(['group_id' => $group->id]), 'Before.');

    $this->actingAs(favouritesMemberOf($group, $role))
        ->patch(route('favourites.update', $favourite), ['why' => 'Hijacked.'])
        ->assertForbidden();

    $this->actingAs($poster)
        ->patch(route('favourites.update', $favourite), ['why' => 'After.'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($favourite->fresh()->why)->toBe('After.');
})->with([
    'a Member' => [null],
    'the Scheduler' => [Role::Scheduler],
    'the Chair' => [Role::Chair],
]);

it('lets the poster and a manager remove a Favourite, its likes going with it', function (Closure $remover) {
    $group = favouritesGroup();
    $poster = favouritesMemberOf($group);
    $favourite = favouriteBy($poster, HandlingObject::factory()->create(['group_id' => $group->id]));

    $this->actingAs($remover($group, $poster))
        ->delete(route('favourites.destroy', $favourite))
        ->assertRedirect();

    expect(Favourite::count())->toBe(0)
        ->and(DB::table('favourite_likes')->count())->toBe(0);
})->with([
    'the poster' => [fn (Group $group, Member $poster) => $poster],
    'the Scheduler' => [fn (Group $group) => favouritesMemberOf($group, Role::Scheduler)],
    'the Chair' => [fn (Group $group) => favouritesMemberOf($group, Role::Chair)],
]);

it('refuses another Member\'s removal with 403', function () {
    $group = favouritesGroup();
    $favourite = favouriteBy(favouritesMemberOf($group), HandlingObject::factory()->create(['group_id' => $group->id]));

    $this->actingAs(favouritesMemberOf($group))
        ->delete(route('favourites.destroy', $favourite))
        ->assertForbidden();

    $this->actingAs(favouritesMemberOf(favouritesGroup(), Role::Chair))
        ->delete(route('favourites.destroy', $favourite))
        ->assertForbidden();

    expect(Favourite::count())->toBe(1);
});

it('shows a Favourite again when its Archived Object is restored', function () {
    $group = favouritesGroup();
    $viewer = favouritesMemberOf($group);
    $object = HandlingObject::factory()->archived()->create(['group_id' => $group->id]);
    $favourite = favouriteBy(favouritesMemberOf($group), $object);

    $this->actingAs($viewer)->get(objectsTabUrl($group))
        ->assertInertia(fn (Assert $page) => $page->where('favourites.list', []));

    $object->update(['status' => 'available']);

    $this->actingAs($viewer)->get(objectsTabUrl($group))
        ->assertInertia(fn (Assert $page) => $page->where('favourites.list.0.id', $favourite->id));
});
