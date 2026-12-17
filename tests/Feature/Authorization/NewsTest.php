<?php

use App\Enums\MembershipStatus;
use App\Enums\PostAudience;
use App\Enums\Role;
use App\Enums\StewardshipFunction;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\GroupStewardship;
use App\Models\Member;
use App\Models\Post;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * News Posts per actor (ADR-0040, spec #980, ticket #981). Exercises the News page and the
 * store / update / delete requests through every layer — route → auth → Form Request →
 * PostPolicy → Gate::before — as the Members the spec names: super-tier, an org-wide sender
 * (a Chair elsewhere, a member of an org_mail-stewarding Group), a Group Officer, a plain Group
 * member, a member on leave or inactive, a departed member, a non-member, and a Member with no
 * posting rights.
 */

/** A Member in the Group with the given standing and roles. */
function newsMemberOf(Group $group, array $roles = [], MembershipStatus $status = MembershipStatus::Full, ?Member $member = null): Member
{
    $member ??= Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id, 'status' => $status]);

    foreach ($roles as $role) {
        GroupMemberRole::factory()->role($role)->create(['group_member_id' => $membership->id]);
    }

    return $member->fresh();
}

/** A Group whose members may email (and so post to) All Members via the org_mail stewardship. */
function newsOrgMailGroup(): Group
{
    $group = Group::factory()->create();
    GroupStewardship::factory()->stewarding(StewardshipFunction::OrgMail)->create(['group_id' => $group->id]);

    return $group;
}

$content = ['title' => 'A headline', 'body' => '<p>Some news.</p>'];

// --- New post: who sees it, and which Audiences ---------------------------------

it('offers super-tier All Members and every active Group, and lets them post to each (#112)', function () use ($content) {
    $docents = Group::factory()->create(['name' => 'Docents']);
    $archived = Group::factory()->archived()->create();
    $president = Member::factory()->superTier()->create();

    $this->actingAs($president)
        ->get(route('news'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('news/Index')
            ->where('postableAudiences.0.key', 'all_members')
            ->where('postableAudiences', fn ($audiences) => collect($audiences)->contains('group_id', $docents->id)
                && ! collect($audiences)->contains('group_id', $archived->id)));

    $this->actingAs($president)
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($president)
        ->post(route('posts.store'), [...$content, 'audience' => 'group', 'group_id' => $docents->id])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(Post::where('audience', PostAudience::AllMembers)->count())->toBe(1)
        ->and(Post::where('group_id', $docents->id)->count())->toBe(1);
});

it('lets a Chair of any active Group post to All Members', function () use ($content) {
    $chair = newsMemberOf(Group::factory()->create(), [Role::Chair]);

    $this->actingAs($chair)
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members'])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(Post::sole()->author_id)->toBe($chair->id);
});

it('lets a member of an org_mail-stewarding Group post to All Members, with no role', function () use ($content) {
    $executive = newsMemberOf(newsOrgMailGroup());

    $this->actingAs($executive)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page->has('postableAudiences', 1)->where('postableAudiences.0.key', 'all_members'));

    $this->actingAs($executive)
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members'])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(Post::count())->toBe(1);
});

it('lets members post to All Members once DMV Settings grants their Group org_mail (story 40)', function () use ($content) {
    $communications = Group::factory()->create();
    $member = newsMemberOf($communications);

    $this->actingAs($member)
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members'])
        ->assertForbidden();

    GroupStewardship::factory()->stewarding(StewardshipFunction::OrgMail)->create(['group_id' => $communications->id]);

    $this->actingAs($member->fresh())
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members'])
        ->assertSessionHasNoErrors()->assertRedirect();
});

it('lets a Group Officer post to that Group and refuses a Group where they hold no role', function () use ($content) {
    $group = Group::factory()->create();
    $other = Group::factory()->create();
    $officer = newsMemberOf($group, [Role::Statistician]);
    newsMemberOf($other, member: $officer);

    $this->actingAs($officer)
        ->post(route('posts.store'), [...$content, 'audience' => 'group', 'group_id' => $group->id])
        ->assertSessionHasNoErrors()->assertRedirect();

    $this->actingAs($officer)
        ->post(route('posts.store'), [...$content, 'audience' => 'group', 'group_id' => $other->id])
        ->assertForbidden();

    $this->actingAs($officer)
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members'])
        ->assertForbidden();

    expect(Post::sole()->group_id)->toBe($group->id);
});

it('offers an Officer of one Group exactly that one Audience', function () {
    $group = Group::factory()->create(['name' => 'Docents']);
    $officer = newsMemberOf($group, [Role::Secretary]);

    $this->actingAs($officer)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('postableAudiences', 1)
            ->where('postableAudiences.0', [
                'key' => 'group:'.$group->id,
                'audience' => 'group',
                'group_id' => $group->id,
                'label' => 'Docents',
            ]));
});

it('names a sub-team after its program, so repeated names stay apart, and keeps top-level names bare', function () {
    $root = Group::factory()->create(['slug' => Group::ROOT_SLUG, 'name' => 'DMV']);
    $governance = Group::factory()->container()->create(['name' => 'Governance & Operations', 'parent_id' => $root->id]);
    $social = Group::factory()->create(['name' => 'Social', 'parent_id' => $governance->id]);
    $programs = Group::factory()->container()->create(['name' => 'Programs', 'parent_id' => $root->id]);
    $handsOn = Group::factory()->program()->create(['name' => 'Hands-on Tours', 'parent_id' => $programs->id]);
    $handsOnSocial = Group::factory()->workingGroup()->create(['name' => 'Social', 'parent_id' => $handsOn->id]);
    $handsOnTraining = Group::factory()->workingGroup()->create(['name' => 'Training', 'parent_id' => $handsOn->id]);
    $walks = Group::factory()->program()->create(['name' => 'Walks', 'parent_id' => $programs->id]);
    $walksTraining = Group::factory()->workingGroup()->create(['name' => 'Training', 'parent_id' => $walks->id]);
    $president = Member::factory()->superTier()->create();

    $this->actingAs($president)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('postableAudiences', fn ($audiences) => collect($audiences)->pluck('label')->all() === [
                'All members',
                'Hands-on Tours',
                'Hands-on Tours › Social',
                'Hands-on Tours › Training',
                'Social',
                'Walks',
                'Walks › Training',
            ]));

    $chair = newsMemberOf($walksTraining, [Role::Chair]);

    $this->actingAs($chair)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('postableAudiences', fn ($audiences) => collect($audiences)->pluck('label')->contains('Walks › Training')));
});

it('gives a plain Group member and a Member with no rights no Audience, and refuses their store', function () use ($content) {
    $group = Group::factory()->create();
    $plain = newsMemberOf($group);
    $nobody = Member::factory()->create();

    foreach ([$plain, $nobody] as $actor) {
        $this->actingAs($actor)
            ->get(route('news'))
            ->assertInertia(fn (Assert $page) => $page->has('postableAudiences', 0));

        $this->actingAs($actor)
            ->post(route('posts.store'), [...$content, 'audience' => 'all_members'])
            ->assertForbidden();
        $this->actingAs($actor)
            ->post(route('posts.store'), [...$content, 'audience' => 'group', 'group_id' => $group->id])
            ->assertForbidden();
    }

    expect(Post::count())->toBe(0);
});

it('refuses posting to an archived Group, even for super-tier', function () use ($content) {
    $archived = Group::factory()->archived()->create();

    $this->actingAs(Member::factory()->superTier()->create())
        ->post(route('posts.store'), [...$content, 'audience' => 'group', 'group_id' => $archived->id])
        ->assertForbidden();

    expect(Post::count())->toBe(0);
});

it('refuses an unknown Audience or Group, and redirects a guest to login', function () use ($content) {
    $president = Member::factory()->superTier()->create();

    $this->actingAs($president)
        ->post(route('posts.store'), [...$content, 'audience' => 'group', 'group_id' => 999999])
        ->assertForbidden();
    $this->actingAs($president)
        ->post(route('posts.store'), [...$content, 'audience' => 'officers'])
        ->assertForbidden();

    auth()->logout();
    $this->post(route('posts.store'), [...$content, 'audience' => 'all_members'])->assertRedirect(route('login'));
    $this->get(route('news'))->assertRedirect(route('login'));

    expect(Post::count())->toBe(0);
});

// --- Reading the feed ------------------------------------------------------------

it('shows a Group Post to members, on leave and inactive included, and hides it from others', function () {
    $group = Group::factory()->create(['name' => 'Docents']);
    $post = Post::factory()->forGroup($group)->create();
    Post::factory()->create(['title' => 'For everyone']);

    $readers = [
        newsMemberOf($group),
        newsMemberOf($group, status: MembershipStatus::Loa),
        newsMemberOf($group, status: MembershipStatus::Inactive),
    ];
    $outsiders = [
        Member::factory()->create(),
        newsMemberOf($group, status: MembershipStatus::Resigned),
        newsMemberOf($group, status: MembershipStatus::Deceased),
    ];

    foreach ($readers as $reader) {
        $this->actingAs($reader)
            ->get(route('news'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('posts', 2)
                ->where('posts', fn ($posts) => collect($posts)->contains('id', $post->id)));
    }

    foreach ($outsiders as $outsider) {
        $this->actingAs($outsider)
            ->get(route('news'))
            ->assertInertia(fn (Assert $page) => $page->has('posts', 1)->where('posts.0.title', 'For everyone'));
    }
});

it('signs a Group Post with author and Group, and an All Members Post with the author only', function () {
    $group = Group::factory()->create(['name' => 'Docents']);
    $author = Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace']);
    Post::factory()->forGroup($group)->create(['author_id' => $author->id, 'created_at' => now()->subDay()]);
    Post::factory()->create(['author_id' => $author->id, 'created_at' => now()]);

    $this->actingAs(newsMemberOf($group))
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('posts.0.audience', 'all_members')
            ->where('posts.0.author.name', 'Ada Lovelace')
            ->where('posts.0.group', null)
            ->where('posts.1.audience', 'group')
            ->where('posts.1.author.name', 'Ada Lovelace')
            ->where('posts.1.group.name', 'Docents'));
});

// --- Edit and delete -------------------------------------------------------------

it('lets the author, the Group Chair and super-tier edit a Group Post, setting the edited time', function () {
    $group = Group::factory()->create();
    $author = newsMemberOf($group, [Role::Statistician]);
    $chair = newsMemberOf($group, [Role::Chair]);
    $post = Post::factory()->forGroup($group)->create(['author_id' => $author->id]);

    expect($post->edited_at)->toBeNull();

    foreach ([$author, $chair, Member::factory()->superTier()->create()] as $actor) {
        $this->actingAs($actor)
            ->patch(route('posts.update', $post), ['title' => 'Edited by '.$actor->id, 'body' => '<p>Edited.</p>'])
            ->assertSessionHasNoErrors()->assertRedirect();

        expect($post->fresh()->title)->toBe('Edited by '.$actor->id);
    }

    expect($post->fresh()->edited_at)->not->toBeNull();
});

it('lets the author, the Group Chair and super-tier delete a Group Post', function () {
    $group = Group::factory()->create();
    $author = newsMemberOf($group, [Role::Secretary]);
    $chair = newsMemberOf($group, [Role::Chair]);

    foreach ([$author, $chair, Member::factory()->superTier()->create()] as $actor) {
        $post = Post::factory()->forGroup($group)->create(['author_id' => $author->id]);

        $this->actingAs($actor)
            ->delete(route('posts.destroy', $post))
            ->assertSessionHasNoErrors()->assertRedirect();

        expect(Post::find($post->id))->toBeNull();
    }
});

it('refuses edit and delete for an author who has lost the right to post to that Audience', function () {
    $group = Group::factory()->create();
    $author = newsMemberOf($group, [Role::Secretary]);
    $post = Post::factory()->forGroup($group)->create(['author_id' => $author->id]);

    GroupMemberRole::query()->delete();
    $author = $author->fresh();

    $this->actingAs($author)
        ->patch(route('posts.update', $post), ['title' => 'Edited', 'body' => '<p>Edited.</p>'])
        ->assertForbidden();
    $this->actingAs($author)->delete(route('posts.destroy', $post))->assertForbidden();

    expect($post->fresh()->title)->not->toBe('Edited');
});

it('refuses edit and delete for an All Members author who is no longer an org-wide sender', function () {
    $group = Group::factory()->create();
    $chair = newsMemberOf($group, [Role::Chair]);
    $post = Post::factory()->create(['author_id' => $chair->id]);

    $this->actingAs($chair)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page->where('posts.0.can.update', true)->where('posts.0.can.delete', true));

    GroupMemberRole::query()->delete();

    $this->actingAs($chair->fresh())
        ->patch(route('posts.update', $post), ['title' => 'Edited', 'body' => '<p>Edited.</p>'])
        ->assertForbidden();
    $this->actingAs($chair->fresh())->delete(route('posts.destroy', $post))->assertForbidden();
    expect(Post::sole()->title)->toBe($post->title);
});

it('refuses edit and delete for another Officer, a plain member and a non-member', function () {
    $group = Group::factory()->create();
    $post = Post::factory()->forGroup($group)->create();

    foreach ([newsMemberOf($group, [Role::Secretary]), newsMemberOf($group), Member::factory()->create()] as $actor) {
        $this->actingAs($actor)
            ->patch(route('posts.update', $post), ['title' => 'Edited', 'body' => '<p>Edited.</p>'])
            ->assertForbidden();
        $this->actingAs($actor)->delete(route('posts.destroy', $post))->assertForbidden();
    }

    expect(Post::count())->toBe(1);
});

it('hints edit and delete per item only for those who may', function () {
    $group = Group::factory()->create();
    Post::factory()->forGroup($group)->create();

    $this->actingAs(newsMemberOf($group, [Role::Chair]))
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page->where('posts.0.can.update', true)->where('posts.0.can.delete', true));

    $this->actingAs(newsMemberOf($group))
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page->where('posts.0.can.update', false)->where('posts.0.can.delete', false));
});

it('hides a Group Post from its author once they have resigned from the Group', function () {
    $group = Group::factory()->create();
    $author = newsMemberOf($group, status: MembershipStatus::Resigned);
    Post::factory()->forGroup($group)->create(['author_id' => $author->id]);

    $this->actingAs($author)
        ->get(route('news'))
        ->assertInertia(fn (Assert $page) => $page->has('posts', 0)->has('pinned', 0));
});

// --- Body sanitising -------------------------------------------------------------

it('sanitises the body like a Broadcast body on store and on edit', function () {
    $chair = newsMemberOf(Group::factory()->create(), [Role::Chair]);
    $dirty = '<p onclick="steal()">Hello <strong>there</strong></p><script>alert(1)</script><a href="javascript:alert(1)">x</a>';

    $this->actingAs($chair)
        ->post(route('posts.store'), ['title' => 'T', 'body' => $dirty, 'audience' => 'all_members'])
        ->assertSessionHasNoErrors();

    $post = Post::sole();
    expect($post->body)->toBe('<p>Hello <strong>there</strong></p><a>x</a>');

    $this->actingAs($chair)
        ->patch(route('posts.update', $post), ['title' => 'T', 'body' => '<p style="color:red">Edited</p><iframe src="x"></iframe>'])
        ->assertSessionHasNoErrors();

    expect($post->fresh()->body)->toBe('<p>Edited</p>');
});

it('refuses a body with nothing left after sanitising', function () {
    $chair = newsMemberOf(Group::factory()->create(), [Role::Chair]);

    $this->actingAs($chair)
        ->post(route('posts.store'), ['title' => 'T', 'body' => '<script>alert(1)</script>', 'audience' => 'all_members'])
        ->assertSessionHasErrors(['body' => __('news.error.body_empty', ['attribute' => __('news.form.body')])]);

    expect(Post::count())->toBe(0);

    $post = Post::factory()->create(['author_id' => $chair->id, 'body' => '<p>Kept</p>']);

    $this->actingAs($chair)
        ->patch(route('posts.update', $post), ['title' => 'T', 'body' => '<p><iframe src="x"></iframe></p>'])
        ->assertSessionHasErrors('body');

    expect($post->fresh()->body)->toBe('<p>Kept</p>');
});
