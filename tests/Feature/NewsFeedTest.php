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
 * The News feed query (spec #980, ticket #984): the viewer's readable Posts, an optional
 * Audience filter from the URL, newest first, 20 per page with Older and Newer links, and the
 * filter chips. Read authority itself is covered per actor in Authorization/NewsTest.php.
 */

/** A Member in each given Group, at the given standing. */
function feedMemberOf(Group|array $groups, MembershipStatus $status = MembershipStatus::Full): Member
{
    $member = Member::factory()->create();

    foreach (is_array($groups) ? $groups : [$groups] as $group) {
        GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id, 'status' => $status]);
    }

    return $member;
}

it('pages the feed 20 at a time, newest first, with Older and Newer links', function () {
    foreach (range(1, 25) as $n) {
        Post::factory()->create(['title' => "Post {$n}", 'created_at' => now()->subDays(30 - $n)]);
    }
    $viewer = Member::factory()->create();

    $this->actingAs($viewer)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 20)
            ->where('posts.0.title', 'Post 25')
            ->where('posts.19.title', 'Post 6')
            ->where('paging.newer', null)
            ->where('paging.older', fn ($url) => str_contains($url, 'page=2')));

    $this->actingAs($viewer)
        ->get(route('news', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 5)
            ->where('posts.0.title', 'Post 5')
            ->where('posts.4.title', 'Post 1')
            ->where('paging.older', null)
            ->where('paging.newer', fn ($url) => $url !== null));
});

it('filters to All Members Posts or one Group, never showing Posts the viewer cannot read', function () {
    $docents = Group::factory()->create(['name' => 'Docents']);
    $hidden = Group::factory()->create(['name' => 'Hidden']);
    $viewer = feedMemberOf($docents);
    Post::factory()->create(['title' => 'For everyone']);
    Post::factory()->forGroup($docents)->create(['title' => 'For Docents']);
    Post::factory()->forGroup($hidden)->create(['title' => 'Not for the viewer']);

    $this->actingAs($viewer)
        ->get(route('news', ['audience' => 'all_members']))
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 1)->where('posts.0.title', 'For everyone')
            ->where('filter.key', 'all_members')->where('filter.label', 'All members')->where('filter.group_id', null));

    $this->actingAs($viewer)
        ->get(route('news', ['group' => $docents->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 1)->where('posts.0.title', 'For Docents')
            ->where('filter.key', 'group:'.$docents->id)->where('filter.label', 'Docents')->where('filter.group_id', $docents->id));

    $this->actingAs($viewer)
        ->get(route('news', ['group' => $hidden->slug]))
        ->assertInertia(fn (Assert $page) => $page->has('posts', 0)->where('filter.label', 'Hidden'));

    $this->actingAs($viewer)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page->has('posts', 2)->where('filter', null));
});

it('names a sub-team’s filter chip after its program', function () {
    $docents = Group::factory()->program()->create(['name' => 'Docents']);
    $sections = Group::factory()->workingGroup()->create(['name' => 'Sections', 'parent_id' => $docents->id]);
    $viewer = feedMemberOf([$docents, $sections]);
    Post::factory()->forGroup($docents)->create();
    Post::factory()->forGroup($sections)->create();

    $this->actingAs($viewer)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filterOptions', fn ($options) => collect($options)->pluck('label')->all() === ['Everything', 'All members', 'Docents', 'Docents › Sections']));

    $this->actingAs($viewer)
        ->get(route('news', ['group' => $sections->slug]))
        ->assertInertia(fn (Assert $page) => $page->where('filter.label', 'Docents › Sections'));
});

it('labels a sub-team’s Post card and Post page with its program (#980 follow-up)', function () {
    $docents = Group::factory()->program()->create(['name' => 'Docents']);
    $sections = Group::factory()->workingGroup()->create(['name' => 'Sections', 'parent_id' => $docents->id]);
    $viewer = feedMemberOf([$docents, $sections]);
    $subTeamPost = Post::factory()->forGroup($sections)->create();
    Post::factory()->forGroup($docents)->create(['created_at' => now()->subDay()]);

    $this->actingAs($viewer)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('posts.0.group.label', 'Docents › Sections')
            ->where('posts.0.group.name', 'Sections')
            ->where('posts.1.group.label', 'Docents'));

    $this->actingAs($viewer)
        ->get(route('news.show', $subTeamPost))
        ->assertInertia(fn (Assert $page) => $page->where('post.group.label', 'Docents › Sections'));
});

it('returns 404 for a Group filter that names no Group', function () {
    $this->actingAs(Member::factory()->create())
        ->get(route('news', ['group' => 'no-such-group']))
        ->assertNotFound();
});

it('offers Everything, All Members and each of the viewer’s Groups that has Posts, by name', function () {
    $docents = Group::factory()->create(['name' => 'Docents']);
    $archives = Group::factory()->create(['name' => 'Archives']);
    $guides = Group::factory()->create(['name' => 'Guides']);
    $other = Group::factory()->create(['name' => 'Other']);
    $viewer = feedMemberOf([$docents, $archives, $guides]);
    $departed = Group::factory()->create(['name' => 'Departed']);
    GroupMember::factory()->create(['group_id' => $departed->id, 'member_id' => $viewer->id, 'status' => MembershipStatus::Resigned]);
    Post::factory()->forGroup($docents)->create();
    Post::factory()->forGroup($archives)->count(2)->create();
    Post::factory()->forGroup($other)->create();
    Post::factory()->forGroup($departed)->create();

    $this->actingAs($viewer)
        ->get(route('news', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filterOptions', fn ($options) => collect($options)->pluck('label')->all() === ['Everything', 'All members', 'Archives', 'Docents'])
            ->where('filterOptions.0.key', null)
            ->where('filterOptions.0.href', route('news'))
            ->where('filterOptions.1.key', 'all_members')
            ->where('filterOptions.1.href', route('news', ['audience' => 'all_members']))
            ->where('filterOptions.3.key', 'group:'.$docents->id)
            ->where('filterOptions.3.href', route('news', ['group' => $docents->slug])));
});

it('opens a Group filter by URL before the Group has Posts, saying whether the viewer may post there', function () {
    $docents = Group::factory()->create(['name' => 'Docents']);
    $member = feedMemberOf($docents);
    $officer = feedMemberOf($docents);
    GroupMemberRole::factory()->role(Role::Secretary)->create([
        'group_member_id' => GroupMember::where('member_id', $officer->id)->value('id'),
    ]);

    $this->actingAs($officer)
        ->get(route('news', ['group' => $docents->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 0)
            ->where('filter.label', 'Docents')
            ->where('filter.can_post', true)
            ->where('filterOptions', fn ($options) => collect($options)->pluck('label')->all() === ['Everything', 'All members']));

    $this->actingAs($member)
        ->get(route('news', ['group' => $docents->slug]))
        ->assertInertia(fn (Assert $page) => $page->where('filter.can_post', false));

    $this->actingAs($member)
        ->get(route('news', ['audience' => 'all_members']))
        ->assertInertia(fn (Assert $page) => $page->where('filter.can_post', false));

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('news', ['audience' => 'all_members']))
        ->assertInertia(fn (Assert $page) => $page->where('filter.can_post', true));
});

it('keeps the filter on the Older and Newer links', function () {
    $docents = Group::factory()->create();
    Post::factory()->forGroup($docents)->count(21)->create();
    Post::factory()->count(3)->create();
    $viewer = feedMemberOf($docents);

    $this->actingAs($viewer)
        ->get(route('news', ['group' => $docents->slug]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 20)
            ->where('paging.older', fn ($url) => str_contains($url, 'group='.$docents->slug) && str_contains($url, 'page=2')));

    $this->actingAs($viewer)
        ->get(route('news', ['group' => $docents->slug, 'page' => 2]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('posts', 1)
            ->where('paging.newer', fn ($url) => str_contains($url, 'group='.$docents->slug)));
});
