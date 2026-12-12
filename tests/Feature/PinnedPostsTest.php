<?php

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\Post;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Pinned Posts (spec #980, ticket #985): anyone who may post to an Audience may pin a Post in
 * it; each Audience keeps at most one Pinned Post, a new pin replacing the old. The feed returns
 * the viewer's readable pins separately on page one (All Members first, then the viewer's
 * Groups'), and leaves them out of the paginated 20.
 */

/** A Member in the given Group, holding the given roles. */
function pinMemberOf(Group $group, array $roles = [], MembershipStatus $status = MembershipStatus::Full): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id, 'status' => $status]);

    foreach ($roles as $role) {
        GroupMemberRole::factory()->role($role)->create(['group_member_id' => $membership->id]);
    }

    return $member->fresh();
}

it('pins a new Post, replacing the previous pin in the same Audience only', function () {
    $docents = Group::factory()->create();
    $guides = Group::factory()->create();
    $officer = pinMemberOf($docents, [Role::Secretary]);
    $oldDocentsPin = Post::factory()->forGroup($docents)->create(['pinned' => true]);
    $guidesPin = Post::factory()->forGroup($guides)->create(['pinned' => true]);
    $allMembersPin = Post::factory()->create(['pinned' => true]);

    $this->actingAs($officer)
        ->post(route('posts.store'), [
            'audience' => 'group', 'group_id' => $docents->id,
            'title' => 'Read this first', 'body' => '<p>Important.</p>', 'pinned' => true,
        ])
        ->assertRedirect();

    expect(Post::where('title', 'Read this first')->sole()->pinned)->toBeTrue()
        ->and($oldDocentsPin->fresh()->pinned)->toBeFalse()
        ->and($guidesPin->fresh()->pinned)->toBeTrue()
        ->and($allMembersPin->fresh()->pinned)->toBeTrue();
});

it('lets anyone who may post to the Audience pin or unpin a Post in it, and refuses everyone else', function () {
    $docents = Group::factory()->create();
    $guides = Group::factory()->create();
    $post = Post::factory()->forGroup($docents)->create();
    $previous = Post::factory()->forGroup($docents)->create(['pinned' => true]);
    $otherOfficer = pinMemberOf($docents, [Role::Secretary]);

    foreach ([pinMemberOf($docents), pinMemberOf($guides, [Role::Chair]), Member::factory()->create()] as $refused) {
        $this->actingAs($refused)->patch(route('posts.pin', $post), ['pinned' => true])->assertForbidden();
    }
    expect($post->fresh()->pinned)->toBeFalse();

    $this->actingAs($otherOfficer)->patch(route('posts.pin', $post), ['pinned' => true])->assertRedirect();
    expect($post->fresh()->pinned)->toBeTrue()->and($previous->fresh()->pinned)->toBeFalse();

    $this->actingAs(Member::factory()->superTier()->create())->patch(route('posts.pin', $post), ['pinned' => false])->assertRedirect();
    expect($post->fresh()->pinned)->toBeFalse();
});

it('lets an org-wide sender pin an All Members Post, and refuses a Group Officer who is not one', function () {
    $post = Post::factory()->create();
    $docents = Group::factory()->create();

    $this->actingAs(pinMemberOf($docents, [Role::Secretary]))->patch(route('posts.pin', $post), ['pinned' => true])->assertForbidden();

    $this->actingAs(pinMemberOf($docents, [Role::Chair]))->patch(route('posts.pin', $post), ['pinned' => true])->assertRedirect();
    expect($post->fresh()->pinned)->toBeTrue();
});

it('refuses pinning in an archived Group, even for super-tier', function () {
    $post = Post::factory()->forGroup(Group::factory()->archived()->create())->create();

    $this->actingAs(Member::factory()->superTier()->create())->patch(route('posts.pin', $post), ['pinned' => true])->assertForbidden();
    expect($post->fresh()->pinned)->toBeFalse();
});

it('returns readable pins above page one only, All Members first, then the viewer\'s Groups, outside the 20', function () {
    $archaeology = Group::factory()->create(['name' => 'Archaeology']);
    $docents = Group::factory()->create(['name' => 'Docents']);
    $hidden = Group::factory()->create(['name' => 'Hidden']);
    $viewer = pinMemberOf($docents, status: MembershipStatus::Loa);
    GroupMember::factory()->create(['group_id' => $archaeology->id, 'member_id' => $viewer->id]);

    foreach (range(1, 21) as $n) {
        Post::factory()->create(['title' => "Post {$n}", 'created_at' => now()->subDays(30 - $n)]);
    }
    Post::factory()->forGroup($docents)->create(['title' => 'Docents pin', 'pinned' => true, 'created_at' => now()]);
    Post::factory()->forGroup($archaeology)->create(['title' => 'Archaeology pin', 'pinned' => true, 'created_at' => now()->subYear()]);
    Post::factory()->create(['title' => 'All Members pin', 'pinned' => true, 'created_at' => now()->subYears(2)]);
    Post::factory()->forGroup($hidden)->create(['title' => 'Hidden pin', 'pinned' => true]);

    $this->actingAs($viewer)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('pinned', 3)
            ->where('pinned.0.title', 'All Members pin')
            ->where('pinned.1.title', 'Archaeology pin')
            ->where('pinned.2.title', 'Docents pin')
            ->where('pinned.0.pinned', true)
            ->has('posts', 20)
            ->where('posts.0.title', 'Post 21')
            ->where('posts.19.title', 'Post 2'));

    $this->actingAs($viewer)
        ->get(route('news', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('pinned', 0)
            ->has('posts', 1)
            ->where('posts.0.title', 'Post 1'));
});

it('narrows the pins with the filter', function () {
    $docents = Group::factory()->create();
    $viewer = pinMemberOf($docents);
    Post::factory()->create(['title' => 'All Members pin', 'pinned' => true]);
    Post::factory()->forGroup($docents)->create(['title' => 'Docents pin', 'pinned' => true]);

    $this->actingAs($viewer)
        ->get(route('news', ['group' => $docents->slug]))
        ->assertInertia(fn (Assert $page) => $page->has('pinned', 1)->where('pinned.0.title', 'Docents pin')->has('posts', 0));

    $this->actingAs($viewer)
        ->get(route('news', ['audience' => 'all_members']))
        ->assertInertia(fn (Assert $page) => $page->has('pinned', 1)->where('pinned.0.title', 'All Members pin')->has('posts', 0));
});

it('hints pin per item only for those who may post to its Audience', function () {
    $docents = Group::factory()->create();
    Post::factory()->forGroup($docents)->create(['title' => 'Group post']);

    $this->actingAs(pinMemberOf($docents, [Role::Secretary]))
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page->where('posts.0.can.pin', true));

    $this->actingAs(pinMemberOf($docents))
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page->where('posts.0.can.pin', false));
});

it('refuses "Pin it" on store when the author may not post there', function () {
    $docents = Group::factory()->create();

    $this->actingAs(pinMemberOf($docents))
        ->post(route('posts.store'), ['audience' => 'group', 'group_id' => $docents->id, 'title' => 'T', 'body' => '<p>B</p>', 'pinned' => true])
        ->assertForbidden();
    expect(Post::count())->toBe(0);
});
