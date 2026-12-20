<?php

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Http\Controllers\ImpersonationController;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\HoursRecord;
use App\Models\Member;
use App\Models\Post;
use App\Support\Flags\Rollout;
use App\Support\OrgTime;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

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

it('opens the Dashboard to a tier None Member', function () {
    $this->actingAs(Member::factory()->category(Category::Donor)->create());

    $this->get('/dashboard')->assertOk();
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
    $this->get('/dashboard')->assertRedirect('/set-password');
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

// A Donor's Friends Groups (#1209, ADR-0038 §4 amended 2026-12-20): behind PeopleRecords, a
// Member with Category Donor also opens each Group that takes donors where they hold Donor
// standing — its Overview, its Documents and the extra-hours entry, and nothing else of it.

/** A Friends Group that takes donors and keeps Documents, with a Donor (Harriet) on it. */
function friendsGroupWithDonor(): array
{
    Storage::fake('local');
    $group = Group::factory()->create(['slug' => 'friends-of-textiles-costume', 'name' => 'Friends of Textiles & Costume', 'takes_donors' => true, 'has_documents' => true]);
    $donor = Member::factory()->category(Category::Donor)->create();
    GroupMember::factory()->status(MembershipStatus::Donor)->create(['member_id' => $donor->id, 'group_id' => $group->id]);

    return [$group, $donor];
}

function peopleRecordsOn(): void
{
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => true]);
}

it('opens a Donor’s Friends Group Overview, Documents and Hours, in English and French', function (string $path) {
    peopleRecordsOn();
    [, $donor] = friendsGroupWithDonor();
    $this->actingAs($donor);

    visit($path)->assertOk();
})->with([
    '/groups/friends-of-textiles-costume',
    '/groups/friends-of-textiles-costume/documents',
    '/groups/friends-of-textiles-costume/hours',
    '/fr/groupes/friends-of-textiles-costume',
    '/fr/groupes/friends-of-textiles-costume/documents',
    '/fr/groupes/friends-of-textiles-costume/heures',
]);

it('opens a Folder and downloads a Document of a Donor’s Friends Group', function () {
    peopleRecordsOn();
    [$group, $donor] = friendsGroupWithDonor();
    $folder = DocumentFolder::factory()->create(['group_id' => $group->id]);
    $document = Document::factory()->create(['group_id' => $group->id]);
    Storage::disk('local')->put($document->storage_path, 'file-bytes');
    $this->actingAs($donor);

    $this->get("/groups/friends-of-textiles-costume/documents/folders/{$folder->id}")->assertOk();
    $this->get("/documents/{$document->id}/download")->assertOk();
});

it('lets a Donor enter extra hours on their Friends Group', function () {
    peopleRecordsOn();
    [$group, $donor] = friendsGroupWithDonor();
    $this->actingAs($donor);

    $this->get('/groups/friends-of-textiles-costume/hours')
        ->assertInertia(fn (Assert $page) => $page->where('can.enterHours', true));

    $this->post('/groups/friends-of-textiles-costume/hours', ['year_month' => OrgTime::entryMonths()[0], 'hours' => 2])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(HoursRecord::where('member_id', $donor->id)->where('group_id', $group->id)->exists())->toBeTrue();
});

it('shows a Donor only the Overview, Documents and Hours tabs, and none of the roster', function () {
    peopleRecordsOn();
    [$group] = $setup = friendsGroupWithDonor();
    $peer = Member::factory()->create(['last_name' => 'Peerington']);
    GroupMember::factory()->status(MembershipStatus::Full)->create(['member_id' => $peer->id, 'group_id' => $group->id]);
    $this->actingAs($setup[1]);

    $this->get('/groups/friends-of-textiles-costume')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('openSections', ['overview', 'documents', 'hours'])
            ->where('email.roster', []));
});

it('refuses a Donor the roster and every other tab of their Friends Group', function (string $path) {
    peopleRecordsOn();
    [, $donor] = friendsGroupWithDonor();
    $this->actingAs($donor);

    visit($path)->assertForbidden();
})->with([
    '/groups/friends-of-textiles-costume/roster',
    '/groups/friends-of-textiles-costume/meetings',
    '/groups/friends-of-textiles-costume/scheduling',
    '/groups/friends-of-textiles-costume/settings',
    '/groups/friends-of-textiles-costume/hours/report',
    '/fr/groupes/friends-of-textiles-costume/parametres',
]);

it('refuses a Donor a Friends Group where they hold no membership, and a Group that does not take donors', function () {
    peopleRecordsOn();
    [, $donor] = friendsGroupWithDonor();
    $other = Group::factory()->create(['slug' => 'friends-of-palaeontology', 'takes_donors' => true, 'has_documents' => true]);
    $plain = Group::factory()->create(['slug' => 'docents', 'has_documents' => true]);
    GroupMember::factory()->status(MembershipStatus::Donor)->create(['member_id' => $donor->id, 'group_id' => $plain->id]);
    $otherDocument = Document::factory()->create(['group_id' => $other->id]);
    $plainDocument = Document::factory()->create(['group_id' => $plain->id]);
    $this->actingAs($donor);

    $this->get('/groups/friends-of-palaeontology')->assertForbidden();
    $this->get('/groups/docents')->assertForbidden();
    $this->get('/groups/docents/documents')->assertForbidden();
    $this->get("/documents/{$otherDocument->id}/download")->assertForbidden();
    $this->get("/documents/{$plainDocument->id}/download")->assertForbidden();
    $this->post('/groups/docents/hours', ['year_month' => OrgTime::entryMonths()[0], 'hours' => 2])->assertForbidden();
});

it('leaves a Guest with Donor standing on a Friends Group unchanged', function () {
    peopleRecordsOn();
    [$group] = friendsGroupWithDonor();
    $guest = Member::factory()->category(Category::Guest)->create();
    GroupMember::factory()->status(MembershipStatus::Donor)->create(['member_id' => $guest->id, 'group_id' => $group->id]);
    $this->actingAs($guest);

    $this->get('/groups/friends-of-textiles-costume')->assertForbidden();
    $this->post('/groups/friends-of-textiles-costume/hours', ['year_month' => OrgTime::entryMonths()[0], 'hours' => 2])->assertForbidden();
    $this->get('/calendar')->assertInertia(fn (Assert $page) => $page->where('rail', []));
});

it('keeps today’s gate for a Donor while PeopleRecords is off', function () {
    [, $donor] = friendsGroupWithDonor();
    $this->actingAs($donor);

    $this->get('/groups/friends-of-textiles-costume')->assertForbidden();
    $this->get('/groups/friends-of-textiles-costume/documents')->assertForbidden();
    $this->post('/groups/friends-of-textiles-costume/hours', ['year_month' => OrgTime::entryMonths()[0], 'hours' => 2])->assertForbidden();
    $this->get('/calendar')->assertInertia(fn (Assert $page) => $page->where('rail', []));
});

it('shows a Donor’s Friends Groups under My Groups in the rail', function () {
    peopleRecordsOn();
    [, $donor] = friendsGroupWithDonor();
    $plain = Group::factory()->create(['slug' => 'docents', 'name' => 'Docents']);
    GroupMember::factory()->status(MembershipStatus::Full)->create(['member_id' => $donor->id, 'group_id' => $plain->id]);
    $this->actingAs($donor);

    $this->get('/calendar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('rail.myGroups.labelKey', 'nav.rail.my_groups')
            ->count('rail.myGroups.items', 1)
            ->where('rail.myGroups.items.0.name', 'Friends of Textiles & Costume')
            ->missing('rail.myGroups.items.0.children')
            ->missing('rail.otherGroups')
            ->missing('rail.officer'));
});
