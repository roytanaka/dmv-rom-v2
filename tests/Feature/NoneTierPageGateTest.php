<?php

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Http\Controllers\ImpersonationController;
use App\Http\Middleware\EnsureMemberIsCurrent;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Post;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * A signed-in Member at access tier None — a Donor or Guest — sees only what the Legacy
 * app's home pages showed them (ADR-0038 §4, amended #1174; #1176): their own Profile,
 * the Calendar, their own Hours and News, plus Help and sign-out. Every other page answers
 * 403, and the navigation leaves it out.
 *
 * Until #1179 lets them sign in, a Donor is reached through the Persona switch, so each
 * request here carries a support operator's impersonation session, as the switcher does.
 */

/**
 * Act as $member inside a support operator's impersonation session.
 */
function asPersona(Member $member): void
{
    $operator = Member::factory()->operator()->create();

    test()->actingAs($member)->withSession([ImpersonationController::OPERATOR_KEY => $operator->id]);
}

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
    asPersona($member);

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
    asPersona($member);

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
    asPersona($member);

    $this->post('/groups/docents/hours', ['month' => now()->format('Y-m'), 'hours' => 2])->assertForbidden();
});

it('sends a tier None Member from the Dashboard to the Calendar', function () {
    asPersona(Member::factory()->category(Category::Donor)->create());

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
    asPersona($member);

    $this->get('/directory')->assertOk();
})->with(['superTier', 'operator']);

it('leaves the Limited and Full tiers ungated', function (Category $category) {
    asPersona(Member::factory()->category($category)->create());

    $this->get('/directory')->assertOk();
})->with([Category::Admin, Category::Security, Category::Volunteer, Category::Active]);

it('shows a tier None Member only the pages they can open in the navigation', function () {
    $member = Member::factory()->category(Category::Donor)->create();
    $group = Group::factory()->create(['slug' => 'docents', 'name' => 'Docents']);
    Group::factory()->create(['slug' => 'archaeology', 'name' => 'Archaeology']);
    GroupMember::factory()->status(MembershipStatus::Full)->create(['member_id' => $member->id, 'group_id' => $group->id]);
    asPersona($member);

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
    asPersona(Member::factory()->category(Category::Volunteer)->create());

    $this->get('/calendar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->count('chromeNav.destinations', 5));
});

// The page gate and Set password (#1176, #1177): a tier None Member who signed in with the
// First sign-in has no password, so EnsurePasswordIsChosen holds them on Set password. The gate
// runs first and must let Set password through, or they could never leave it. Until #1179 lets
// a Donor sign in, EnsureMemberIsCurrent signs them out, so these tests lift it to stand in for
// that; the Persona switch cannot, since EnsurePasswordIsChosen leaves an operator alone.

it('lets a tier None Member with no password reach and save Set password', function () {
    $member = Member::factory()->category(Category::Donor)->firstSignIn()->create();
    $this->withoutMiddleware(EnsureMemberIsCurrent::class)->actingAs($member);

    $this->get('/set-password')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/SetPassword'));

    $this->put('/set-password', ['password' => 'a-long-new-password', 'password_confirmation' => 'a-long-new-password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($member->fresh()->hasChosenPassword())->toBeTrue();
});

it('sends a tier None Member with no password from the Calendar and Dashboard to Set password', function () {
    $this->withoutMiddleware(EnsureMemberIsCurrent::class)
        ->actingAs(Member::factory()->category(Category::Donor)->firstSignIn()->create());

    $this->get('/calendar')->assertRedirect('/set-password');
    $this->get('/dashboard')->assertRedirect('/calendar');
});
