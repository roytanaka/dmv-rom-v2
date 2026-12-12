<?php

use App\Enums\MembershipStatus;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Post;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Post page per actor (ADR-0040, spec #980, ticket #982). One Post in full, with the feed's
 * read rules: an All Members Post opens for any signed-in Member; a Group Post for that Group's
 * members (on leave and inactive included), and for no one else, its author included, even with
 * the link.
 */

/** A Member in the Group with the given standing. */
function postPageMemberOf(Group $group, MembershipStatus $status = MembershipStatus::Full): Member
{
    $member = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id, 'status' => $status]);

    return $member->fresh();
}

it('opens an All Members Post page for any signed-in Member', function () {
    $author = Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace']);
    $post = Post::factory()->create(['author_id' => $author->id, 'title' => 'Spring social', 'body' => '<p>Join us.</p>']);

    $this->actingAs(Member::factory()->create())
        ->get(route('news.show', $post))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('news/Show')
            ->where('post.id', $post->id)
            ->where('post.title', 'Spring social')
            ->where('post.body', '<p>Join us.</p>')
            ->where('post.author.name', 'Ada Lovelace')
            ->where('post.group', null));
});

it('opens a Group Post page for its members, on leave and inactive included', function () {
    $group = Group::factory()->create(['name' => 'Docents']);
    $post = Post::factory()->forGroup($group)->create(['edited_at' => now()]);

    $readers = [
        postPageMemberOf($group),
        postPageMemberOf($group, status: MembershipStatus::Loa),
        postPageMemberOf($group, status: MembershipStatus::Inactive),
    ];

    foreach ($readers as $reader) {
        $this->actingAs($reader)
            ->get(route('news.show', $post))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('news/Show')
                ->where('post.group.name', 'Docents')
                ->whereNot('post.edited_at', null));
    }
});

it('refuses a Group Post page to a non-member and a departed member, even with the link', function () {
    $group = Group::factory()->create();
    $post = Post::factory()->forGroup($group)->create();

    $outsiders = [
        Member::factory()->create(),
        postPageMemberOf(Group::factory()->create()),
        postPageMemberOf($group, status: MembershipStatus::Resigned),
        postPageMemberOf($group, status: MembershipStatus::Deceased),
    ];

    foreach ($outsiders as $outsider) {
        $this->actingAs($outsider)->get(route('news.show', $post))->assertForbidden();
    }
});

it('lets super-tier open any Group Post page', function () {
    $post = Post::factory()->forGroup(Group::factory()->create())->create();

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('news.show', $post))
        ->assertOk();
});

it('serves the Post page on the English and French routes, and sends a guest to login', function () {
    $post = Post::factory()->create();

    $this->get("/news/{$post->id}")->assertRedirect(route('login'));

    $member = Member::factory()->create();
    $this->actingAs($member)->get("/news/{$post->id}")->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('news/Show'));
    $this->withLocaleRoutes('fr', function () use ($post) {
        $this->get("/fr/nouvelles/{$post->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('news/Show')->where('post.id', $post->id));
    });
});

it('returns not-found for a Post that does not exist', function () {
    $this->actingAs(Member::factory()->create())->get('/news/999999')->assertNotFound();
});

it('refuses a Group Post page to its author once they have resigned from the Group', function () {
    $group = Group::factory()->create();
    $author = postPageMemberOf($group, status: MembershipStatus::Resigned);
    $post = Post::factory()->forGroup($group)->create(['author_id' => $author->id]);

    $this->actingAs($author)->get(route('news.show', $post))->assertForbidden();
});
