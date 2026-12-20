<?php

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Enums\StewardshipFunction;
use App\Models\CategoryChange;
use App\Models\Group;
use App\Models\GroupStewardship;
use App\Models\Member;
use App\Support\Flags\Rollout;
use App\Support\OrgTime;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * Add member (#1215, spec #1205, ADR-0038 §5): member administration creates a Member of any
 * Category from the Current Member list. The starting Category is the first Category history
 * entry, dated today, with no ADR-0038 §4 side effects. Behind the PeopleRecords flag.
 */

beforeEach(function () {
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => true]);
});

function addMemberAdmin(): Member
{
    $records = Group::factory()->create();
    GroupStewardship::factory()->stewarding(StewardshipFunction::MemberAdmin)->create(['group_id' => $records->id]);
    $admin = Member::factory()->create(['first_name' => 'Rita', 'last_name' => 'Records']);
    $records->memberships()->create(['member_id' => $admin->id, 'status' => MembershipStatus::Full]);

    return $admin;
}

it('creates a Member in any kind of Category, with its first history entry, and opens the record', function (string $category) {
    $admin = addMemberAdmin();

    $response = $this->actingAs($admin)->post(route('members.store'), [
        'first_name' => 'Nora',
        'last_name' => 'Newcomer',
        'email' => 'nora@example.com',
        'category' => $category,
    ]);

    $member = Member::where('email', 'nora@example.com')->sole();
    $response->assertRedirect(route('officer.members.record', ['member' => $member->id]));

    expect($member->first_name)->toBe('Nora')
        ->and($member->last_name)->toBe('Newcomer')
        ->and($member->category)->toBe(Category::from($category))
        ->and($member->status_date->toDateString())->toBe(OrgTime::today()->toDateString())
        ->and($member->created_by)->toBe($admin->id);

    $change = CategoryChange::where('member_id', $member->id)->sole();
    expect($change->category)->toBe($category)
        ->and($change->date->toDateString())->toBe(OrgTime::today()->toDateString())
        ->and($change->created_by)->toBe($admin->id);
})->with(['active', 'security', 'guest', 'volunteer', 'donor']);

it('takes a Member with no email', function () {
    $this->actingAs(addMemberAdmin())
        ->post(route('members.store'), ['first_name' => 'Sam', 'last_name' => 'Desk', 'email' => '', 'category' => 'security'])
        ->assertRedirect();

    $member = Member::where('last_name', 'Desk')->sole();
    expect($member->email)->toBeNull()
        ->and($member->category)->toBe(Category::Security);
});

it('stores a mixed-case email in lowercase', function () {
    $this->actingAs(addMemberAdmin())
        ->post(route('members.store'), ['first_name' => 'Nora', 'last_name' => 'Newcomer', 'email' => ' Nora@Example.COM ', 'category' => 'guest'])
        ->assertSessionHasNoErrors();

    expect(Member::where('last_name', 'Newcomer')->sole()->email)->toBe('nora@example.com');
});

it('refuses an email that belongs to another Member, in any letter case', function () {
    Member::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs(addMemberAdmin())
        ->post(route('members.store'), ['first_name' => 'Nora', 'last_name' => 'Newcomer', 'email' => 'Taken@Example.com', 'category' => 'guest'])
        ->assertSessionHasErrors('email');

    expect(Member::where('last_name', 'Newcomer')->exists())->toBeFalse();
});

it('requires names and a real Category', function () {
    $this->actingAs(addMemberAdmin())
        ->post(route('members.store'), ['first_name' => '', 'last_name' => '', 'category' => 'emperor'])
        ->assertSessionHasErrors(['first_name', 'last_name', 'category']);
});

it('refuses a Member without member administration', function () {
    $this->actingAs(Member::factory()->create())
        ->post(route('members.store'), ['first_name' => 'Nora', 'last_name' => 'Newcomer', 'category' => 'guest'])
        ->assertForbidden();
});

/** The Add member search's matches for the viewer, through the partial reload the dialog makes. */
function addMemberMatches(Member $viewer, array $search, string $path = '/officer/members'): array
{
    $matches = null;
    test()->actingAs($viewer)
        ->get($path.'?'.http_build_query($search))
        // A whole closure, not `fn`: an arrow function would capture `$matches` by value.
        ->assertInertia(function (Assert $page) use (&$matches) {
            $page->missing('memberMatches')
                ->reloadOnly('memberMatches', function (Assert $reload) use (&$matches) {
                    $matches = $reload->toArray()['props']['memberMatches'];
                });
        });

    return $matches;
}

it('offers the existing records that match the name or the email, each with its record link', function () {
    $byName = Member::factory()->create(['first_name' => 'Nora', 'last_name' => 'Newcomer', 'email' => 'old@example.com', 'category' => Category::Donor]);
    $byEmail = Member::factory()->create(['first_name' => 'Eleanor', 'last_name' => 'Smith', 'email' => 'nora@example.com', 'category' => Category::Resigned]);
    Member::factory()->create(['first_name' => 'Nora', 'last_name' => 'Elsewhere']);
    Member::factory()->create(['first_name' => 'Nora', 'last_name' => 'Newcomer', 'category' => Category::Deceased]);
    Member::factory()->create(['first_name' => 'Nora', 'last_name' => 'Newcomer', 'category' => Category::Resigned, 'personal_data_removed_at' => now()]);

    expect(addMemberMatches(addMemberAdmin(), ['match_first_name' => 'nora', 'match_last_name' => 'NEWCOMER', 'match_email' => 'Nora@Example.com']))
        ->toBe([
            [
                'id' => $byName->id,
                'first_name' => 'Nora',
                'last_name' => 'Newcomer',
                'email' => 'old@example.com',
                'standing' => 'donor',
                'href' => route('officer.members.record', ['member' => $byName->id], false),
            ],
            [
                'id' => $byEmail->id,
                'first_name' => 'Eleanor',
                'last_name' => 'Smith',
                'email' => 'nora@example.com',
                'standing' => 'resigned',
                'href' => route('officer.members.record', ['member' => $byEmail->id], false),
            ],
        ]);
});

it('offers nothing until both names or an email are given', function () {
    Member::factory()->create(['first_name' => 'Nora', 'last_name' => 'Newcomer']);

    expect(addMemberMatches(addMemberAdmin(), ['match_first_name' => '', 'match_last_name' => 'Newcomer']))->toBe([]);
});

it('offers no matches and no Categories where there is no Add member', function () {
    Member::factory()->create(['first_name' => 'Nora', 'last_name' => 'Newcomer']);
    $admin = addMemberAdmin();

    expect(addMemberMatches($admin, ['match_first_name' => 'Nora', 'match_last_name' => 'Newcomer'], '/officer/members/resigned'))->toBe([]);
    $this->actingAs($admin)->get('/officer/members/resigned')
        ->assertInertia(fn (Assert $page) => $page->where('categories', []));
    $this->actingAs($admin)->get('/officer/members')
        ->assertInertia(fn (Assert $page) => $page->has('categories', count(Category::cases())));
});

it('gives the Current list the Add member button for member administration only', function () {
    $admin = addMemberAdmin();

    $this->actingAs($admin)->get('/officer/members/resigned')
        ->assertInertia(fn (Assert $page) => $page->where('canAddMember', false));

    $this->actingAs($admin)->get('/officer/members')
        ->assertInertia(fn (Assert $page) => $page->where('canAddMember', true));

    $this->actingAs(Member::factory()->superTier()->create())->get('/officer/members')
        ->assertInertia(fn (Assert $page) => $page->where('canAddMember', true));
});

it('hides the button and answers 404 with the flag off', function () {
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => false]);
    $admin = addMemberAdmin();

    $this->actingAs($admin)->get('/officer/members')
        ->assertInertia(fn (Assert $page) => $page->where('canAddMember', false));

    $this->actingAs($admin)
        ->post(route('members.store'), ['first_name' => 'Nora', 'last_name' => 'Newcomer', 'category' => 'guest'])
        ->assertNotFound();
    expect(addMemberMatches($admin, ['match_first_name' => 'Nora', 'match_last_name' => 'Newcomer']))->toBe([]);
});

it('answers a French page in French: the record links and the new record', function () {
    $match = Member::factory()->create(['first_name' => 'Nora', 'last_name' => 'Newcomer']);
    $admin = addMemberAdmin();

    $this->withLocaleRoutes('fr', function () use ($admin, $match) {
        expect(addMemberMatches($admin, ['match_first_name' => 'Nora', 'match_last_name' => 'Newcomer'], '/fr/officier/membres')[0]['href'])
            ->toBe("/fr/officier/membres/dossiers/{$match->id}");
    });

    $response = $this->actingAs($admin)
        ->withHeader('referer', url('/fr/officier/membres'))
        ->post(route('members.store'), ['first_name' => 'Ana', 'last_name' => 'Nouvelle', 'category' => 'guest']);

    $response->assertRedirect('/fr/officier/membres/dossiers/'.Member::where('last_name', 'Nouvelle')->sole()->id);
});
