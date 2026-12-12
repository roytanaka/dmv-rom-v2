<?php

use App\Enums\MembershipStatus;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Post;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * A Group's latest Posts on its Overview (spec #980, ticket #987): the Group's three latest Posts
 * the viewer may read, newest first, and a link to News filtered to that Group. Asserted at the
 * Overview's Inertia props, per actor.
 */

/** A Member of the Group at the given standing. */
function overviewPostsMemberOf(Group $group, MembershipStatus $status = MembershipStatus::Full): Member
{
    $member = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id, 'status' => $status]);

    return $member;
}

it('gives a member the Group\'s three latest Posts, newest first', function () {
    $group = Group::factory()->create();
    foreach (range(1, 4) as $n) {
        Post::factory()->forGroup($group)->create(['title' => "Post {$n}", 'created_at' => now()->subDays(10 - $n)]);
    }
    Post::factory()->create(['title' => 'For everyone', 'created_at' => now()]);
    Post::factory()->forGroup(Group::factory()->create())->create(['title' => 'Another Group', 'created_at' => now()]);

    $this->actingAs(overviewPostsMemberOf($group))
        ->get(route('groups.show', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('overview.posts', 3)
            ->where('overview.posts.0.title', 'Post 4')
            ->where('overview.posts.1.title', 'Post 3')
            ->where('overview.posts.2.title', 'Post 2')
            ->where('overview.posts.0', fn ($post) => collect($post)->keys()->sort()->values()->all()
                === ['author', 'created_at', 'edited_at', 'id', 'title'])
            ->where('overview.posts.0.author', fn ($author) => collect($author)->keys()->all() === ['name']));
});

it('gives a non-member, or a member who has left, none of the Group\'s Posts', function (?MembershipStatus $status) {
    $group = Group::factory()->create();
    Post::factory()->forGroup($group)->create(['title' => 'Members only']);
    $viewer = $status === null ? Member::factory()->create() : overviewPostsMemberOf($group, $status);

    $this->actingAs($viewer)
        ->get(route('groups.show', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('overview.posts', 0));
})->with([
    'non-member' => [null],
    'resigned member' => [MembershipStatus::Resigned],
    'deceased member' => [MembershipStatus::Deceased],
]);

it('links the Overview to News filtered to the Group, even before its first Post', function () {
    $group = Group::factory()->create();
    $member = overviewPostsMemberOf($group);

    $this->actingAs($member)
        ->get(route('groups.show', $group))
        ->assertInertia(fn (Assert $page) => $page
            ->has('overview.posts', 0)
            ->where('overview.news_href', route('news', ['group' => $group->slug])));

    $this->actingAs($member)
        ->get(route('news', ['group' => $group->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('news/Index')
            ->has('posts', 0)
            ->where('filter.group_id', $group->id));
});

it('gives the root DMV Group no News link, since nobody posts to it', function () {
    $root = Group::factory()->standingCommittee()->create(['slug' => Group::ROOT_SLUG, 'name' => 'DMV']);

    $this->actingAs(Member::factory()->create())
        ->get(route('groups.show', $root))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('overview.posts', 0)
            ->where('overview.news_href', null));
});

it('keeps the News link in French on the French Overview', function () {
    $group = Group::factory()->create();
    $member = overviewPostsMemberOf($group);

    $this->withLocaleRoutes('fr', function () use ($group, $member) {
        $this->actingAs($member)
            ->get('/fr/groupes/'.$group->slug)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('overview.news_href', fn (string $href) => str_ends_with($href, '/fr/nouvelles?group='.$group->slug)));
    });
});
