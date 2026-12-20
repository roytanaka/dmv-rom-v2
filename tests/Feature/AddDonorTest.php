<?php

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Enums\StewardshipFunction;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupStewardship;
use App\Models\Member;
use App\Support\Flags\Rollout;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * Add donor on a Friends Group roster (#1210, spec #1205, ADR-0038 §16): the Group's Secretary,
 * Chair or a parent officer creates a new Donor, or edits a Donor they alone manage. Asserted from
 * outside: HTTP responses, Inertia props, rows, and the First sign-in.
 */

beforeEach(function () {
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => true]);
});

function addDonorGroup(array $attributes = []): Group
{
    return Group::factory()->create(['takes_donors' => true, ...$attributes]);
}

function addDonorOfficer(Group $group, Role $role = Role::Secretary): Member
{
    $member = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id])
        ->roles()->create(['role' => $role]);

    return $member;
}

it('creates a new Donor with a Donor membership and a Category history entry', function () {
    $group = addDonorGroup();
    $secretary = addDonorOfficer($group);

    $this->actingAs($secretary)
        ->post(route('group-donors.store', ['group' => $group]), [
            'first_name' => 'Dora',
            'last_name' => 'Donor',
            'email' => 'dora@example.test',
            'phone' => '416-555-0100',
            'alternate_phone' => '416-555-0101',
            'business_phone' => '416-555-0102',
            'membership_number' => 'ROM123456',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $donor = Member::where('email', 'dora@example.test')->sole();

    expect($donor->category)->toBe(Category::Donor)
        ->and($donor->first_name)->toBe('Dora')
        ->and($donor->phone)->toBe('416-555-0100')
        ->and($donor->membership_number)->toBe('ROM123456')
        ->and($donor->hasChosenPassword())->toBeFalse()
        ->and($donor->created_by)->toBe($secretary->id)
        ->and($donor->categoryChanges()->sole()->category)->toBe(Category::Donor->value)
        ->and($donor->memberships()->sole()->group_id)->toBe($group->id)
        ->and($donor->memberships()->sole()->status)->toBe(MembershipStatus::Donor);
});

/** A new Donor's form with only the names, merged with the given fields. */
function newDonorFields(array $fields = []): array
{
    return ['first_name' => 'Dora', 'last_name' => 'Donor', ...$fields];
}

it('lets the new Donor do the First sign-in with their membership number', function () {
    $group = addDonorGroup();

    $this->actingAs(addDonorOfficer($group))
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields(['email' => 'dora@example.test', 'membership_number' => 'ROM123456']));
    auth()->logout();

    $this->post(route('login'), ['email' => 'dora@example.test', 'password' => '3456']);

    $this->assertAuthenticatedAs(Member::where('email', 'dora@example.test')->sole());
});

it('lists the new Donor on the Donors Member list', function () {
    $group = addDonorGroup();

    $this->actingAs(addDonorOfficer($group))
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields());

    $donor = Member::where('last_name', 'Donor')->sole();
    $records = Group::factory()->create();
    GroupStewardship::factory()->stewarding(StewardshipFunction::MemberAdmin)->create(['group_id' => $records->id]);
    $admin = Member::factory()->create(['category' => Category::Active]);
    $records->memberships()->create(['member_id' => $admin->id, 'status' => MembershipStatus::Full]);

    $this->actingAs($admin)
        ->get('/officer/members/donors')
        ->assertInertia(fn (Assert $page) => $page
            ->where('members.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$donor->id]));
});

it('needs only the first and last name', function () {
    $group = addDonorGroup();

    $this->actingAs(addDonorOfficer($group))
        ->post(route('group-donors.store', ['group' => $group]), ['email' => 'dora@example.test'])
        ->assertSessionHasErrors(['first_name', 'last_name']);

    $this->actingAs(addDonorOfficer($group))
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields())
        ->assertSessionHasNoErrors();

    expect(Member::where('last_name', 'Donor')->sole()->email)->toBeNull();
});

it('refuses an email another Member holds, in any letter case', function () {
    $group = addDonorGroup();
    Member::factory()->create(['email' => 'taken@example.test']);

    $this->actingAs(addDonorOfficer($group))
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields(['email' => 'Taken@Example.test']))
        ->assertSessionHasErrors('email');

    expect(Member::where('last_name', 'Donor')->exists())->toBeFalse();
});

it('lets the Chair and a parent officer add a donor', function () {
    $parent = Group::factory()->create();
    $group = addDonorGroup(['parent_id' => $parent->id]);

    $this->actingAs(addDonorOfficer($group, Role::Chair))
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields(['last_name' => 'One']))
        ->assertSessionHasNoErrors();
    $this->actingAs(addDonorOfficer($parent, Role::Chair))
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields(['last_name' => 'Two']))
        ->assertSessionHasNoErrors();

    expect($group->memberships()->where('status', MembershipStatus::Donor)->count())->toBe(2);
});

it('refuses an ordinary member and an officer of another Group', function () {
    $group = addDonorGroup();
    $ordinary = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $ordinary->id]);

    $this->actingAs($ordinary)
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields())
        ->assertForbidden();
    $this->actingAs(addDonorOfficer(addDonorGroup()))
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields())
        ->assertForbidden();

    expect(Member::where('last_name', 'Donor')->exists())->toBeFalse();
});

it('refuses a Group that does not take donors, the super-tier too', function () {
    $group = Group::factory()->create(['takes_donors' => false]);

    $this->actingAs(addDonorOfficer($group))
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields())
        ->assertForbidden();
    $this->actingAs(Member::factory()->superTier()->create())
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields())
        ->assertForbidden();
});

it('refuses Add donor and Edit donor on an archived Friends Group, the super-tier too', function () {
    $group = Group::factory()->archived()->create(['takes_donors' => true]);
    $membership = donorIn($group);

    foreach ([addDonorOfficer($group), Member::factory()->superTier()->create()] as $actor) {
        $this->actingAs($actor)
            ->post(route('group-donors.store', ['group' => $group]), newDonorFields())
            ->assertForbidden();
        $this->actingAs($actor)
            ->patch(route('group-donors.update', ['membership' => $membership]), newDonorFields(['first_name' => 'Changed']))
            ->assertForbidden();
    }

    expect($membership->member->fresh()->first_name)->not->toBe('Changed');
});

it('answers 404 with the flag off', function () {
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => false]);
    $group = addDonorGroup();
    $donor = Member::factory()->category(Category::Donor)->create();
    $membership = GroupMember::factory()->status(MembershipStatus::Donor)->create(['group_id' => $group->id, 'member_id' => $donor->id]);
    $secretary = addDonorOfficer($group);

    $this->actingAs($secretary)
        ->post(route('group-donors.store', ['group' => $group]), newDonorFields())
        ->assertNotFound();
    $this->actingAs($secretary)
        ->patch(route('group-donors.update', ['membership' => $membership]), newDonorFields())
        ->assertNotFound();
});

/**
 * A Donor (Category Donor) with Donor standing in each Group, returning the first membership. Like
 * a Donor Add donor made, they have not signed in yet: no password.
 */
function donorIn(Group ...$groups): GroupMember
{
    $donor = Member::factory()->category(Category::Donor)->firstSignIn()->create(['email' => 'donor@example.test']);
    $memberships = array_map(
        fn (Group $group) => GroupMember::factory()->status(MembershipStatus::Donor)->create(['group_id' => $group->id, 'member_id' => $donor->id]),
        $groups,
    );

    return $memberships[0];
}

it('lets the Secretary edit a Donor who belongs only to Groups they manage', function () {
    $group = addDonorGroup();
    $membership = donorIn($group);
    $secretary = addDonorOfficer($group);

    $this->actingAs($secretary)
        ->patch(route('group-donors.update', ['membership' => $membership]), newDonorFields([
            'first_name' => 'Dorothy',
            'email' => 'dorothy@example.test',
            'phone' => '416-555-0199',
            'membership_number' => 'ROM999',
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $donor = $membership->member->fresh();
    expect($donor->first_name)->toBe('Dorothy')
        ->and($donor->email)->toBe('dorothy@example.test')
        ->and($donor->phone)->toBe('416-555-0199')
        ->and($donor->membership_number)->toBe('ROM999')
        ->and($donor->updated_by)->toBe($secretary->id);
});

it('keeps the Donor their own email and refuses another Member\'s', function () {
    $group = addDonorGroup();
    $membership = donorIn($group);
    Member::factory()->create(['email' => 'taken@example.test']);
    $secretary = addDonorOfficer($group);

    $this->actingAs($secretary)
        ->patch(route('group-donors.update', ['membership' => $membership]), newDonorFields(['email' => 'donor@example.test']))
        ->assertSessionHasNoErrors();
    $this->actingAs($secretary)
        ->patch(route('group-donors.update', ['membership' => $membership]), newDonorFields(['email' => 'taken@example.test']))
        ->assertSessionHasErrors('email');
});

it('locks a signed-in Donor\'s email and membership number on Edit donor, the super-tier too', function () {
    $group = addDonorGroup();
    $membership = donorIn($group);
    $membership->member->update(['membership_number' => 'ROM42']);
    $membership->member->choosePassword('a-chosen-password');

    foreach ([addDonorOfficer($group), Member::factory()->superTier()->create()] as $actor) {
        $this->actingAs($actor)
            ->patch(route('group-donors.update', ['membership' => $membership]), newDonorFields([
                'email' => 'changed@example.test',
                'membership_number' => 'ROM99',
            ]))
            ->assertSessionHasErrors([
                'email' => __('group.donor.signed_in_locked'),
                'membership_number' => __('group.donor.signed_in_locked'),
            ]);
        $this->actingAs($actor)
            ->patch(route('group-donors.update', ['membership' => $membership]), newDonorFields(['email' => null, 'membership_number' => 'ROM42']))
            ->assertSessionHasErrors(['email']);
    }

    expect($membership->member->fresh()->only('email', 'membership_number'))
        ->toBe(['email' => 'donor@example.test', 'membership_number' => 'ROM42']);
});

it('still lets the officer change a signed-in Donor\'s names and phones', function () {
    $group = addDonorGroup();
    $membership = donorIn($group);
    $membership->member->update(['membership_number' => 'ROM42']);
    $membership->member->choosePassword('a-chosen-password');

    $this->actingAs(addDonorOfficer($group))
        ->patch(route('group-donors.update', ['membership' => $membership]), [
            'first_name' => 'Dorothy',
            'last_name' => 'Giver',
            'email' => 'DONOR@example.test',
            'phone' => '416-555-0199',
            'alternate_phone' => '416-555-0198',
            'business_phone' => '416-555-0197',
            'membership_number' => 'ROM42',
        ])
        ->assertSessionHasNoErrors();

    expect($membership->member->fresh()->only('first_name', 'last_name', 'email', 'phone', 'alternate_phone', 'business_phone', 'membership_number'))->toBe([
        'first_name' => 'Dorothy',
        'last_name' => 'Giver',
        'email' => 'donor@example.test',
        'phone' => '416-555-0199',
        'alternate_phone' => '416-555-0198',
        'business_phone' => '416-555-0197',
        'membership_number' => 'ROM42',
    ]);
});

it('leaves a signed-in Donor\'s email and membership number to Records on the Member record', function () {
    $membership = donorIn(addDonorGroup());
    $donor = $membership->member;
    $donor->choosePassword('a-chosen-password');
    $records = Group::factory()->create();
    GroupStewardship::factory()->stewarding(StewardshipFunction::MemberAdmin)->create(['group_id' => $records->id]);
    $admin = Member::factory()->create();
    $records->memberships()->create(['member_id' => $admin->id, 'status' => MembershipStatus::Full]);

    $this->actingAs($admin)
        ->patch("/members/{$donor->id}/record", [
            'first_name' => $donor->first_name,
            'last_name' => $donor->last_name,
            'email' => 'records-fixed@example.test',
            'membership_number' => 'ROM77',
        ])
        ->assertSessionHasNoErrors();

    expect($donor->fresh()->only('email', 'membership_number'))
        ->toBe(['email' => 'records-fixed@example.test', 'membership_number' => 'ROM77']);
});

it('refuses to edit a Donor who also belongs to a Group the Secretary does not manage', function () {
    $group = addDonorGroup();
    $membership = donorIn($group, addDonorGroup());

    $this->actingAs(addDonorOfficer($group))
        ->patch(route('group-donors.update', ['membership' => $membership]), newDonorFields(['first_name' => 'Changed']))
        ->assertForbidden();

    expect($membership->member->fresh()->first_name)->not->toBe('Changed');
});

it('refuses to edit a member whose Category is not Donor, and refuses an ordinary member', function () {
    $group = addDonorGroup();
    $volunteer = Member::factory()->create(['category' => Category::Active]);
    $membership = GroupMember::factory()->status(MembershipStatus::Donor)->create(['group_id' => $group->id, 'member_id' => $volunteer->id]);
    $ordinary = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $ordinary->id]);

    $this->actingAs(addDonorOfficer($group))
        ->patch(route('group-donors.update', ['membership' => $membership]), newDonorFields())
        ->assertForbidden();
    $this->actingAs($ordinary)
        ->patch(route('group-donors.update', ['membership' => donorIn($group)]), newDonorFields())
        ->assertForbidden();
});

it('adds an existing person with Donor standing and leaves their Category alone', function () {
    $group = addDonorGroup();
    $volunteer = Member::factory()->create(['category' => Category::Active]);

    $this->actingAs(addDonorOfficer($group))
        ->post(route('group-members.store', ['group' => $group]), ['member_ids' => [$volunteer->id], 'status' => MembershipStatus::Donor->value])
        ->assertSessionHasNoErrors();

    expect($volunteer->fresh()->category)->toBe(Category::Active)
        ->and($volunteer->memberships()->sole()->status)->toBe(MembershipStatus::Donor);
});

/** The roster's props for the viewer, as an array. */
function donorRosterPage(Member $viewer, Group $group, array $query = []): array
{
    return test()->actingAs($viewer)
        ->get(route('groups.show', ['group' => $group, 'section' => 'roster', ...$query]))
        ->assertOk()
        ->viewData('page')['props'];
}

it('offers Add donor to the Secretary of a Group that takes donors', function () {
    $group = addDonorGroup();

    expect(donorRosterPage(addDonorOfficer($group), $group)['can']['addDonor'])->toBeTrue();
});

it('offers no Add donor to an ordinary member, on a Group that takes no donors, or with the flag off', function () {
    $group = addDonorGroup();
    $ordinary = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $ordinary->id]);
    $plain = Group::factory()->create(['takes_donors' => false]);

    expect(donorRosterPage($ordinary, $group)['can']['addDonor'])->toBeFalse()
        ->and(donorRosterPage(addDonorOfficer($plain), $plain)['can']['addDonor'])->toBeFalse();

    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => false]);
    Feature::flushCache();

    expect(donorRosterPage(addDonorOfficer($group), $group)['can']['addDonor'])->toBeFalse();
});

it('gives a row the Donor fields only when the viewer may edit that Donor', function () {
    $group = addDonorGroup();
    $own = donorIn($group);
    $shared = GroupMember::factory()->status(MembershipStatus::Donor)->create([
        'group_id' => $group->id,
        'member_id' => Member::factory()->category(Category::Donor)->create()->id,
    ]);
    GroupMember::factory()->status(MembershipStatus::Donor)->create(['group_id' => addDonorGroup()->id, 'member_id' => $shared->member_id]);
    $own->member->update(['membership_number' => 'ROM42']);

    $rows = collect(donorRosterPage(addDonorOfficer($group), $group)['roster'])->keyBy('membership_id');

    expect($rows[$own->id]['donor_fields'])->toMatchArray([
        'first_name' => $own->member->first_name,
        'email' => 'donor@example.test',
        'membership_number' => 'ROM42',
    ])
        ->and($rows[$own->id]['donor_locked'])->toBe([])
        ->and($rows[$shared->id]['donor_fields'])->toBeNull();

    $own->member->choosePassword('a-chosen-password');
    $rows = collect(donorRosterPage(addDonorOfficer($group), $group)['roster'])->keyBy('membership_id');

    expect($rows[$own->id]['donor_locked'])->toBe(['email', 'membership_number']);
});

/** The Add donor search's matches for the viewer, through the partial reload the dialog makes. */
function donorMatches(Member $viewer, Group $group, array $search): array
{
    $matches = null;
    test()->actingAs($viewer)
        ->get(route('groups.show', ['group' => $group, 'section' => 'roster', ...$search]))
        // A whole closure, not `fn`: an arrow function would capture `$matches` by value.
        ->assertInertia(function (Assert $page) use (&$matches) {
            $page->missing('donorMatches')
                ->reloadOnly('donorMatches', function (Assert $reload) use (&$matches) {
                    $matches = $reload->toArray()['props']['donorMatches'];
                });
        });

    return $matches;
}

it('searches people by name and email for Add donor, flagging those already on the roster', function () {
    $group = addDonorGroup();
    $secretary = addDonorOfficer($group);
    $onRoster = Member::factory()->create(['first_name' => 'Harriet', 'last_name' => 'Osei', 'email' => 'harriet@example.test']);
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $onRoster->id]);
    $resigned = Member::factory()->create(['first_name' => 'Harold', 'last_name' => 'Osei', 'category' => Category::Resigned]);
    Member::factory()->create(['first_name' => 'Hank', 'last_name' => 'Osei', 'category' => Category::Deceased]);
    Member::factory()->create(['first_name' => 'Hugo', 'last_name' => 'Osei', 'category' => Category::Resigned, 'personal_data_removed_at' => now()]);

    $matches = fn (array $search) => donorMatches($secretary, $group, $search);

    expect($matches(['donor_first_name' => 'harriet', 'donor_last_name' => 'OSEI']))->toBe([
        ['id' => $onRoster->id, 'first_name' => 'Harriet', 'last_name' => 'Osei', 'on_roster' => true],
    ])
        ->and($matches(['donor_first_name' => 'Harold', 'donor_last_name' => 'Osei']))->toBe([
            ['id' => $resigned->id, 'first_name' => 'Harold', 'last_name' => 'Osei', 'on_roster' => false],
        ])
        ->and($matches(['donor_first_name' => 'Hank', 'donor_last_name' => 'Osei']))->toBe([])
        ->and($matches(['donor_first_name' => 'Hugo', 'donor_last_name' => 'Osei']))->toBe([])
        ->and(collect($matches(['donor_email' => 'HARRIET@example.test']))->pluck('id')->all())->toBe([$onRoster->id]);
});

it('gives no Add donor matches to an ordinary member', function () {
    $group = addDonorGroup();
    $ordinary = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $ordinary->id]);
    Member::factory()->create(['first_name' => 'Ann', 'last_name' => 'Osei']);

    expect(donorMatches($ordinary, $group, ['donor_first_name' => 'Ann', 'donor_last_name' => 'Osei']))->toBe([]);
});
