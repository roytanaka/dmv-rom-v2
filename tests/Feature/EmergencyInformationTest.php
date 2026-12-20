<?php

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Enums\StewardshipFunction;
use App\Models\Group;
use App\Models\GroupStewardship;
use App\Models\Member;
use App\Support\Flags\Rollout;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * The Emergency information page (#1208, ADR-0038 §4): every Member in the Current Category
 * group with their phones and emergency contact, for Category Security and member
 * administration. Behind the PeopleRecords flag.
 */

beforeEach(function () {
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => true]);
});

function emergencySecurity(): Member
{
    return Member::factory()->create(['category' => Category::Security, 'last_name' => 'Zzdesk']);
}

function emergencyMemberAdmin(): Member
{
    $records = Group::factory()->create();
    GroupStewardship::factory()->stewarding(StewardshipFunction::MemberAdmin)->create(['group_id' => $records->id]);
    $admin = Member::factory()->create(['category' => Category::Active, 'last_name' => 'Zzrecords']);
    $records->memberships()->create(['member_id' => $admin->id, 'status' => MembershipStatus::Full]);

    return $admin;
}

it('shows Security each Current Member with phones and emergency contact', function () {
    $member = Member::factory()->create([
        'category' => Category::Active,
        'first_name' => 'Ada',
        'last_name' => 'Abara',
        'email' => 'ada@example.test',
        'phone' => '416-555-0100',
        'alternate_phone' => '416-555-0101',
        'business_phone' => '416-555-0102',
        'emergency_contact' => 'Obi Abara',
        'emergency_contact_number' => '416-555-0199',
        'notes' => 'Private note',
    ]);

    $this->actingAs(emergencySecurity())
        ->get('/officer/members/emergency')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('officer/members/EmergencyInformation')
            ->where('members', [[
                'id' => $member->id,
                'first_name' => 'Ada',
                'last_name' => 'Abara',
                'phone' => '416-555-0100',
                'alternate_phone' => '416-555-0101',
                'business_phone' => '416-555-0102',
                'emergency_contact' => 'Obi Abara',
                'emergency_contact_number' => '416-555-0199',
            ]]));
});

it('lists the Current group, Provisional and Pre-active included, sorted by last name', function () {
    $active = Member::factory()->create(['category' => Category::Active, 'last_name' => 'Petrov']);
    $provisional = Member::factory()->create(['category' => Category::Provisional, 'last_name' => 'Tremblay']);
    $preActive = Member::factory()->create(['category' => Category::PreActive, 'last_name' => 'Abara']);
    foreach ([Category::Withdrawn, Category::Resigned, Category::Deceased, Category::Guest, Category::Donor, Category::Volunteer, Category::Admin] as $category) {
        Member::factory()->create(['category' => $category]);
    }
    $admin = emergencyMemberAdmin();

    $this->actingAs($admin)
        ->get('/officer/members/emergency')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where(
            'members',
            fn ($rows) => collect($rows)->pluck('id')->all() === [$preActive->id, $active->id, $provisional->id, $admin->id],
        ));
});

it('keeps a Member with no emergency contact on the list', function () {
    $member = Member::factory()->create(['category' => Category::Active, 'emergency_contact' => null, 'emergency_contact_number' => null]);

    $this->actingAs(emergencySecurity())
        ->get('/officer/members/emergency')
        ->assertInertia(fn (Assert $page) => $page
            ->where('members.0.id', $member->id)
            ->where('members.0.emergency_contact', null));
});

it('gives Security and member administration a nav entry', function (Member $actor) {
    $this->actingAs($actor)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where(
            'rail.officer.items',
            fn ($items) => collect($items)->contains(fn ($item) => $item['key'] === 'emergency' && $item['href'] === '/officer/members/emergency'),
        ));
})->with([
    'Security' => fn () => emergencySecurity(),
    'member admin' => fn () => emergencyMemberAdmin(),
]);

function emergencyChair(): Member
{
    $group = Group::factory()->create();
    $chair = Member::factory()->create(['category' => Category::Active]);
    $membership = $group->memberships()->create(['member_id' => $chair->id, 'status' => MembershipStatus::Full]);
    $membership->roles()->create(['role' => Role::Chair]);

    return $chair;
}

it('refuses everyone else, and shows them no nav entry', function (Member $actor) {
    $this->actingAs($actor)->get('/officer/members/emergency')->assertForbidden();

    $this->actingAs($actor)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where(
            'rail',
            fn ($rail) => collect($rail['officer']['items'] ?? [])->doesntContain('key', 'emergency'),
        ));
})->with([
    'a Chair' => fn () => emergencyChair(),
    'an ordinary Member' => fn () => Member::factory()->create(['category' => Category::Active]),
    'a Donor' => fn () => Member::factory()->create(['category' => Category::Donor]),
    'a Guest' => fn () => Member::factory()->create(['category' => Category::Guest]),
]);

it('lets the super-tier in', function () {
    $this->actingAs(Member::factory()->superTier()->create())
        ->get('/officer/members/emergency')
        ->assertOk();
});

it('is a 404 with no nav entry while the flag is off', function () {
    Feature::for(Rollout::SCOPE)->forget('people-records');
    Feature::flushCache();
    $security = emergencySecurity();

    $this->actingAs($security)->get('/officer/members/emergency')->assertNotFound();

    $this->actingAs($security)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where(
            'rail',
            fn ($rail) => collect($rail['officer']['items'] ?? [])->doesntContain('key', 'emergency'),
        ));
});

it('serves the page at its French address', function () {
    $member = Member::factory()->create(['category' => Category::Active]);

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->actingAs(emergencySecurity())
            ->get('/fr/officier/membres/urgence')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'fr')
                ->where('members.0.id', $member->id)
                ->where('rail.officer.items', fn ($items) => collect($items)->contains('href', '/fr/officier/membres/urgence')));
    });
});
