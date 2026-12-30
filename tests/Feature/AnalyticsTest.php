<?php

use App\Http\Controllers\ImpersonationController;
use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

// Anonymous page-view analytics (ADR-0045, #1271). The server shares the PostHog key, host and
// the page's route name only when a key is set and no support session is running. With no prop
// the browser never loads PostHog. The browser side and its allowlist are tested in
// resources/js/lib/analytics.test.ts.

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

it("shares the route name of a Member's page, never its address or name", function () {
    $member = Member::factory()->create(['first_name' => 'Jeanne', 'last_name' => 'Tremblay']);

    $this->actingAs(Member::factory()->create())
        ->get("/members/{$member->id}?q=tremblay")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('analytics', [
            'key' => 'phc_test',
            'host' => 'https://eu.i.posthog.com',
            'route' => 'members.show',
        ]));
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
        ->assertInertia(fn (Assert $page) => $page->where('analytics.route', 'login'));
});

it('shares nothing while a Support-operator is impersonating a Member', function () {
    $operator = Member::factory()->create();

    $this->actingAs(Member::factory()->create())
        ->withSession([ImpersonationController::OPERATOR_KEY => $operator->id])
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('analytics', null));
});
