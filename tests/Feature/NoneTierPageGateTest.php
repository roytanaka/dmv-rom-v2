<?php

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Http\Controllers\ImpersonationController;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Post;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * A signed-in Member at access tier None — a Donor or Guest — sees only what the Legacy
 * app's home pages showed them (ADR-0038 §4, amended 2026-12-19, #1117; #1176): their own Profile,
 * the Calendar, their own Hours and News, plus Help and sign-out. Every other page answers
 * 403, and the navigation leaves it out. Donors and Guests sign in like anyone else (#1179).
 */

/**
 * GET a path, registering the French routes first when it is a /fr/ path.
 */
function visit(string $path): TestResponse
{
    $response = null;

    if (str_starts_with($path, '/fr/')) {
        test()->withLocaleRoutes('fr', function () use ($path, &$response) {
            $response = test()->get($path);
        });

        return $response;
    }

    return test()->get($path);
}

it('opens the tier None pages in English and French', function (Category $category, string $path) {
    $member = Member::factory()->category($category)->create();
    $post = Post::factory()->create();
    $this->actingAs($member);

    visit(str_replace(['{member}', '{post}'], [$member->id, $post->id], $path))->assertOk();
})->with([Category::Donor, Category::Guest])->with([
    '/settings/profile',
    '/fr/parametres/profil',
    '/members/{member}',
    '/fr/benevoles/{member}',
    '/calendar',
    '/fr/calendrier',
    '/hours',
    '/fr/heures',
    '/news',
    '/fr/nouvelles',
    '/news/{post}',
    '/fr/nouvelles/{post}',
    '/help',
    '/fr/aide',
]);

it('refuses every other page to a tier None Member, in English and French', function (string $path) {
    $member = Member::factory()->category(Category::Donor)->create();
    $other = Member::factory()->create();
    Group::factory()->create(['slug' => 'docents', 'name' => 'Docents']);
    $this->actingAs($member);

    visit(str_replace('{other}', (string) $other->id, $path))->assertForbidden();
})->with([
    '/directory',
    '/fr/annuaire',
    '/members/{other}',
    '/fr/benevoles/{other}',
    '/invitations',
    '/groups/docents',
    '/officer/members',
    '/officer/reports/visitor-interactions',
    '/renew',
]);

it('refuses a tier None Member the Hours entry form', function () {
    $member = Member::factory()->category(Category::Donor)->create();
    $group = Group::factory()->create(['slug' => 'docents']);
    GroupMember::factory()->status(MembershipStatus::Full)->create(['member_id' => $member->id, 'group_id' => $group->id]);
    $this->actingAs($member);

    $this->post('/groups/docents/hours', ['month' => now()->format('Y-m'), 'hours' => 2])->assertForbidden();
});

it('sends a tier None Member from the Dashboard to the Calendar', function () {
    $this->actingAs(Member::factory()->category(Category::Donor)->create());

    $this->get('/dashboard')->assertRedirect('/calendar');
});

it('lets the support operator switch back from a tier None Persona', function () {
    $operator = Member::factory()->operator()->create();
    $donor = Member::factory()->category(Category::Donor)->create();

    $this->actingAs($donor)
        ->withSession([ImpersonationController::OPERATOR_KEY => $operator->id])
        ->from('/calendar')
        ->delete('/impersonate')
        ->assertRedirect('/calendar');

    $this->assertAuthenticatedAs($operator);
});

it('leaves super-tier and the support operator ungated whatever their Category', function (string $who) {
    $member = Member::factory()->category(Category::Donor)->{$who}()->create();
    $this->actingAs($member);

    $this->get('/directory')->assertOk();
})->with(['superTier', 'operator']);

it('leaves the Limited and Full tiers ungated', function (Category $category) {
    $this->actingAs(Member::factory()->category($category)->create());

    $this->get('/directory')->assertOk();
})->with([Category::Admin, Category::Security, Category::Volunteer, Category::Active]);

it('shows a tier None Member only the pages they can open in the navigation', function () {
    $member = Member::factory()->category(Category::Donor)->create();
    $group = Group::factory()->create(['slug' => 'docents', 'name' => 'Docents']);
    Group::factory()->create(['slug' => 'archaeology', 'name' => 'Archaeology']);
    GroupMember::factory()->status(MembershipStatus::Full)->create(['member_id' => $member->id, 'group_id' => $group->id]);
    $this->actingAs($member);

    $this->get('/calendar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('chromeNav.destinations', [
                ['key' => 'hours', 'labelKey' => 'nav.personal.hours', 'href' => '/hours', 'within' => ['/officer/reports/visitor-interactions']],
                ['key' => 'calendar', 'labelKey' => 'nav.personal.calendar', 'href' => '/calendar'],
                ['key' => 'news', 'labelKey' => 'nav.personal.news', 'href' => '/news'],
            ])
            ->where('rail', []));
});

it('keeps the whole navigation for a Limited tier Member', function () {
    $this->actingAs(Member::factory()->category(Category::Volunteer)->create());

    $this->get('/calendar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->count('chromeNav.destinations', 5));
});

// The page gate and Set password (#1176, #1177): a tier None Member who signed in with the
// First sign-in has no password, so EnsurePasswordIsChosen holds them on Set password. The gate
// runs first and must let Set password through, or they could never leave it.

it('lets a tier None Member with no password reach and save Set password', function () {
    $member = Member::factory()->category(Category::Donor)->firstSignIn()->create();
    $this->actingAs($member);

    $this->get('/set-password')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/SetPassword'));

    $this->put('/set-password', ['password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($member->fresh()->hasChosenPassword())->toBeTrue();
});

it('sends a tier None Member with no password from the Calendar and Dashboard to Set password', function () {
    $this->actingAs(Member::factory()->category(Category::Donor)->firstSignIn()->create());

    $this->get('/calendar')->assertRedirect('/set-password');
    $this->get('/dashboard')->assertRedirect('/calendar');
});

// Their own Member page links only what the gate opens (#1176): no Directory crumb, no Group
// links. The server says so; the page does not work out the tier itself.

it('tells a tier None Member’s own Member page not to link the Directory or Groups', function () {
    $member = Member::factory()->category(Category::Donor)->create();

    $this->actingAs($member)
        ->get("/members/{$member->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('members/Show')
            ->where('links', ['directory' => false, 'groups' => false]));
});

it('lets every other Member’s Member page link the Directory and Groups', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->get("/members/{$member->id}")
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('links', ['directory' => true, 'groups' => true]));
});
