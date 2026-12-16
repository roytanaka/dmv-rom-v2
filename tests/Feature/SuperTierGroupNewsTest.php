<?php

use App\Enums\MembershipStatus;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Post;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Super-tier moderates any Group's News from that Group's page (#1021, ADR-0040): the Group's
 * Overview and its News link (`/news?group=<slug>`) list the Group's Posts to super-tier, even
 * in a Group they don't belong to. Their main feed and its filter chips stay as before: Groups
 * they belong to only.
 */

it('lists a Group\'s Posts on its Overview to super-tier who does not belong to it', function () {
    $group = Group::factory()->create();
    Post::factory()->forGroup($group)->create(['title' => 'Members only']);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', $group))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('overview.posts', 1)
            ->where('overview.posts.0.title', 'Members only'));
});

it('lists a Group\'s Posts and pin on its News link to super-tier, with edit, delete and pin controls', function () {
    $group = Group::factory()->create();
    Post::factory()->forGroup($group)->create(['title' => 'Pinned', 'pinned' => true]);
    Post::factory()->forGroup($group)->create(['title' => 'Members only']);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('news', ['group' => $group->slug]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('pinned', 1)
            ->where('pinned.0.title', 'Pinned')
            ->has('posts', 1)
            ->where('posts.0.title', 'Members only')
            ->where('posts.0.can', ['update' => true, 'delete' => true, 'pin' => true])
            ->where('filter.group_id', $group->id));
});

it('lets super-tier open, edit, pin and delete a Post in a Group they do not belong to', function () {
    $group = Group::factory()->create();
    $post = Post::factory()->forGroup($group)->create();
    $president = Member::factory()->superTier()->create();

    $this->actingAs($president)->get(route('news.show', $post))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('post.can', ['update' => true, 'delete' => true, 'pin' => true]));

    $this->actingAs($president)
        ->patch(route('posts.update', $post), ['title' => 'Moderated', 'body' => '<p>Moderated.</p>'])
        ->assertSessionHasNoErrors()->assertRedirect();
    expect($post->fresh()->title)->toBe('Moderated');

    $this->actingAs($president)->patch(route('posts.pin', $post), ['pinned' => true])->assertRedirect();
    expect($post->fresh()->pinned)->toBeTrue();

    $this->actingAs($president)->delete(route('posts.destroy', $post))->assertRedirect();
    expect(Post::find($post->id))->toBeNull();
});

it('keeps another Group\'s Posts out of super-tier\'s main feed, All Members filter and chips', function () {
    $mine = Group::factory()->create(['name' => 'Mine']);
    $other = Group::factory()->create(['name' => 'Other']);
    $president = Member::factory()->superTier()->create();
    GroupMember::factory()->create(['group_id' => $mine->id, 'member_id' => $president->id, 'status' => MembershipStatus::Full]);
    Post::factory()->create(['title' => 'For everyone']);
    Post::factory()->forGroup($mine)->create(['title' => 'For Mine']);
    Post::factory()->forGroup($other)->create(['title' => 'For Other']);
    Post::factory()->forGroup($other)->create(['title' => 'Other pin', 'pinned' => true]);

    $this->actingAs($president)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('pinned', 0)
            ->where('posts', fn ($posts) => collect($posts)->pluck('title')->sort()->values()->all() === ['For Mine', 'For everyone'])
            ->where('filterOptions', fn ($options) => collect($options)->pluck('label')->all() === ['Everything', 'All members', 'Mine']));

    $this->actingAs($president)
        ->get(route('news', ['audience' => 'all_members']))
        ->assertInertia(fn (Assert $page) => $page->has('posts', 1)->where('posts.0.title', 'For everyone'));
});

it('still gives an ordinary non-member none of a Group\'s Posts on its page or its News link', function () {
    $group = Group::factory()->create();
    Post::factory()->forGroup($group)->create();
    Post::factory()->forGroup($group)->create(['pinned' => true]);
    $viewer = Member::factory()->create();

    $this->actingAs($viewer)->get(route('groups.show', $group))
        ->assertInertia(fn (Assert $page) => $page->has('overview.posts', 0));
    $this->actingAs($viewer)->get(route('news', ['group' => $group->slug]))
        ->assertInertia(fn (Assert $page) => $page->has('posts', 0)->has('pinned', 0));
});

it('lists to super-tier on a Group\'s page only Posts that PostPolicy::view lets them open', function () {
    $group = Group::factory()->create();
    $president = Member::factory()->superTier()->create();
    Post::factory()->forGroup($group)->count(3)->create();
    Post::factory()->forGroup($group)->create(['pinned' => true]);
    Post::factory()->forGroup(Group::factory()->create())->create();
    Post::factory()->create();

    $ids = collect();
    $this->actingAs($president)->get(route('groups.show', $group))
        ->assertInertia(function (Assert $page) use ($ids) {
            $ids->push(...collect($page->toArray()['props']['overview']['posts'])->pluck('id'));
        });
    $this->actingAs($president)->get(route('news', ['group' => $group->slug]))
        ->assertInertia(function (Assert $page) use ($ids) {
            $props = $page->toArray()['props'];
            $ids->push(...collect($props['posts'])->merge($props['pinned'])->pluck('id'));
        });

    expect($ids->unique())->toHaveCount(4)
        ->and(Post::query()->whereIn('id', $ids)->pluck('group_id')->unique()->all())->toBe([$group->id]);
    Post::query()->whereIn('id', $ids)->get()
        ->each(fn (Post $post) => expect(Gate::forUser($president)->allows('view', $post))->toBeTrue());
});

it('still hides a Group Post from its author once they have left the Group', function () {
    $group = Group::factory()->create();
    $author = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $author->id, 'status' => MembershipStatus::Resigned]);
    $post = Post::factory()->forGroup($group)->create(['author_id' => $author->id]);

    $this->actingAs($author)->get(route('news.show', $post))->assertForbidden();
    $this->actingAs($author)->get(route('news', ['group' => $group->slug]))
        ->assertInertia(fn (Assert $page) => $page->has('posts', 0));
});
