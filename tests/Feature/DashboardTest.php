<?php

namespace Tests\Feature;

use App\Enums\MembershipStatus;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get('/dashboard');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = Member::factory()->create();
        $this->actingAs($user);

        $response = $this->get('/dashboard');
        $response->assertStatus(200);
    }

    public function test_the_dashboard_renders_its_own_content_directly()
    {
        // The Dashboard renders its content directly (the group-tile launcher),
        // not a page-level tab strip of its own (#195, PRD #187, ADR-0013 amendment).
        $this->actingAs(Member::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                // No page-level section-tab driver — the Group page owns a `section`
                // tab set in its body; the Dashboard has none.
                ->missing('section'));
    }

    public function test_the_dashboard_passes_every_panel_list_for_a_member_with_groups()
    {
        // The four fixed panels (#1024, PRD #814): Invitations, My next Shifts and Recent
        // News each get their own list prop, always present; My Groups reads the shared
        // rail prop, so the Member's own Groups still come through it.
        $member = Member::factory()->create();
        $group = Group::factory()->create(['slug' => 'docents', 'name' => 'Docents']);
        GroupMember::factory()->status(MembershipStatus::Full)->create(['member_id' => $member->id, 'group_id' => $group->id]);

        $this->actingAs($member)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('invitations', 0)
                ->has('nextShifts', 0)
                ->has('shiftScheduleLinks', 0)
                ->has('recentPosts', 0)
                ->where('rail.myGroups.items.0.groupId', 'docents')
                ->count('rail.myGroups.items', 1));
    }

    public function test_the_dashboard_passes_every_panel_list_for_a_member_in_no_group()
    {
        // A Member in no Group still gets every panel list; My Groups shows its empty
        // line client-side because the rail omits myGroups.
        $this->actingAs(Member::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('invitations', 0)
                ->has('nextShifts', 0)
                ->has('shiftScheduleLinks', 0)
                ->has('recentPosts', 0)
                ->missing('rail.myGroups'));
    }

    public function test_the_french_dashboard_passes_every_panel_list()
    {
        $this->actingAs(Member::factory()->create());

        $this->withLocaleRoutes('fr', function () {
            $this->get('/fr/tableau-de-bord')
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Dashboard')
                    ->has('invitations', 0)
                    ->has('nextShifts', 0)
                    ->has('shiftScheduleLinks', 0)
                    ->has('recentPosts', 0));
        });
    }

    public function test_recent_news_lists_the_three_newest_readable_posts_newest_first()
    {
        // Recent News (#1025, PRD #814): All Members and the Member's Groups mixed by date,
        // capped at 3. A Pinned Post gets no special place.
        $member = Member::factory()->create();
        $docents = Group::factory()->create(['name' => 'Docents']);
        GroupMember::factory()->status(MembershipStatus::Full)->create(['member_id' => $member->id, 'group_id' => $docents->id]);

        Post::factory()->create(['title' => 'Oldest', 'pinned' => true, 'created_at' => now()->subDays(4)]);
        Post::factory()->create(['title' => 'Third', 'created_at' => now()->subDays(3)]);
        $docentsPost = Post::factory()->forGroup($docents)->create(['title' => 'Second', 'created_at' => now()->subDays(2)]);
        Post::factory()->create(['title' => 'Newest', 'created_at' => now()->subDay()]);

        $this->actingAs($member)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('recentPosts', 3)
                ->where('recentPosts.0.title', 'Newest')
                ->where('recentPosts.0.group', null)
                ->where('recentPosts.1.title', 'Second')
                ->where('recentPosts.1.id', $docentsPost->id)
                ->where('recentPosts.1.group', 'Docents')
                ->where('recentPosts.1.created_at', $docentsPost->created_at->toIso8601String())
                ->where('recentPosts.2.title', 'Third'));
    }

    public function test_recent_news_never_shows_a_group_post_to_a_non_member()
    {
        $member = Member::factory()->create();
        $hidden = Group::factory()->create(['name' => 'Hidden']);
        Post::factory()->forGroup($hidden)->create(['title' => 'Not for the Member']);
        Post::factory()->create(['title' => 'For everyone', 'created_at' => now()->subDay()]);

        $this->actingAs($member)
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('recentPosts', 1)
                ->where('recentPosts.0.title', 'For everyone'));
    }

    public function test_recent_news_is_empty_when_there_is_nothing_to_read()
    {
        Post::factory()->forGroup(Group::factory()->create())->create();

        $this->actingAs(Member::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('recentPosts', 0));
    }

    public function test_the_dashboard_exposes_no_top_bar_tab_set_of_its_own()
    {
        // The top bar is ONE fixed global strip everywhere (#194): the Dashboard
        // contributes no tab set of its own — its `chromeNav` is the same fixed
        // global strip (My Hours · My Calendar · News · Directory + Help) shared on
        // every page, so nothing about the bar is Dashboard-specific.
        $this->actingAs(Member::factory()->create())
            ->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->has('chromeNav.destinations', 5)
                ->where('chromeNav.destinations.0.key', 'hours')
                ->where('chromeNav.destinations.1.key', 'calendar')
                ->where('chromeNav.destinations.2.key', 'news')
                ->where('chromeNav.destinations.3.key', 'invitations')
                ->where('chromeNav.destinations.4.key', 'directory')
                ->where('chromeNav.help.labelKey', 'nav.help'));
    }
}
