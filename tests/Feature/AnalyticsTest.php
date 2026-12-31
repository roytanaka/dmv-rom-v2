<?php

use App\Enums\Role;
use App\Http\Controllers\ImpersonationController;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

// PostHog analytics (ADR-0045, amended 2026-12-31). The server shares the PostHog key, host, the
// page's route name and the signed-in Member's ID, Category and access, only when a key is set
// and no support session is running. With no prop the browser never loads PostHog. The browser
// side is tested in resources/js/lib/analytics.test.ts.

beforeEach(function () {
    config(['services.posthog.key' => 'phc_test', 'services.posthog.host' => 'https://eu.i.posthog.com']);
});

it('shares nothing when no key is set', function () {
    config(['services.posthog.key' => null]);

    $this->actingAs(Member::factory()->create())
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('analytics', null));
});

it("shares the route name and the viewer's Member ID, Category and access, never a name", function () {
    $member = Member::factory()->create();
    $viewer = Member::factory()->create(['first_name' => 'Jeanne', 'last_name' => 'Tremblay']);

    $this->actingAs($viewer)
        ->get("/members/{$member->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('analytics', [
            'key' => 'phc_test',
            'host' => 'https://eu.i.posthog.com',
            'route' => 'members.show',
            'member' => [
                'id' => $viewer->id,
                'category' => $viewer->category->value,
                'officer' => false,
                'super_tier' => false,
            ],
        ]));
});

it('marks an officer and a super-tier Member', function () {
    $group = Group::factory()->create();
    $chair = Member::factory()->create(['super_tier' => true]);
    GroupMember::factory()->for($group)->for($chair)->create()->roles()->create(['role' => Role::Chair]);

    $this->actingAs($chair)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('analytics.member.officer', true)
            ->where('analytics.member.super_tier', true));
});

it('shares the same route name on the French page', function () {
    $member = Member::factory()->create();

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->actingAs(Member::factory()->create())
            ->get("/fr/benevoles/{$member->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'fr')
                ->where('analytics.route', 'members.show'));
    });
});

it('shares the route name on the sign-in page, for a guest', function () {
    $this->get('/login')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('analytics.route', 'login')
            ->where('analytics.member', null));
});

it('shares nothing while a Support-operator is impersonating a Member', function () {
    $operator = Member::factory()->create();

    $this->actingAs(Member::factory()->create())
        ->withSession([ImpersonationController::OPERATOR_KEY => $operator->id])
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('analytics', null));
});
