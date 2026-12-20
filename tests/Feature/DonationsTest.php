<?php

use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Enums\StewardshipFunction;
use App\Models\Donation;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Support\Flags\Rollout;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * Donations on a Friends Group roster (#1212, spec #1205, ADR-0038 §16). Each membership in a
 * Group that takes donors carries a list of Donations: a date and an optional amount. The Group's
 * Secretary, Chair, Treasurer, parent officers and member administration read and edit them.
 * Asserted from outside: HTTP responses, Inertia props and stored rows.
 */

beforeEach(function () {
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => true]);
});

function friendsGroup(array $attributes = []): Group
{
    return Group::factory()->create(['takes_donors' => true, ...$attributes]);
}

/** A membership in the Group, optionally carrying a role. */
function donorsMembership(Group $group, MembershipStatus $status = MembershipStatus::Donor, ?Role $role = null): GroupMember
{
    $membership = GroupMember::factory()->status($status)->create([
        'group_id' => $group->id,
        'member_id' => Member::factory()->create()->id,
    ]);

    if ($role !== null) {
        $membership->roles()->create(['role' => $role]);
    }

    return $membership;
}

function donationsOfficerOf(Group $group, Role $role): Member
{
    return donorsMembership($group, MembershipStatus::Full, $role)->member;
}

it('lets the Secretary record a Donation with a date and an amount', function () {
    $group = friendsGroup();
    $donor = donorsMembership($group);
    $secretary = donationsOfficerOf($group, Role::Secretary);

    $this->actingAs($secretary)
        ->post(route('donations.store', ['membership' => $donor]), ['date' => '2026-11-02', 'amount' => '25.50'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $donation = Donation::sole();
    expect($donation->group_member_id)->toBe($donor->id)
        ->and($donation->date->toDateString())->toBe('2026-11-02')
        ->and($donation->amount)->toBe('25.50')
        ->and($donation->created_by)->toBe($secretary->id)
        ->and($donation->updated_by)->toBe($secretary->id);
});

function memberAdmin(): Member
{
    $records = Group::factory()->create();
    $records->stewardships()->create(['function' => StewardshipFunction::MemberAdmin]);

    return donorsMembership($records, MembershipStatus::Full)->member;
}

function donationOn(GroupMember $membership, string $date = '2026-10-01', ?string $amount = null): Donation
{
    return $membership->donations()->create(['date' => $date, 'amount' => $amount]);
}

it('lets each keeper of Donations add, change and delete them', function (string $keeper) {
    $group = friendsGroup();
    $donor = donorsMembership($group);
    $actor = match ($keeper) {
        'Secretary' => donationsOfficerOf($group, Role::Secretary),
        'Chair' => donationsOfficerOf($group, Role::Chair),
        'Treasurer' => donationsOfficerOf($group, Role::Treasurer),
        'parent officer' => (function () use ($group) {
            $parent = Group::factory()->create();
            $group->update(['parent_id' => $parent->id]);

            return donationsOfficerOf($parent, Role::Chair);
        })(),
        'member admin' => memberAdmin(),
    };

    $this->actingAs($actor)
        ->post(route('donations.store', ['membership' => $donor]), ['date' => '2026-10-01'])
        ->assertSessionHasNoErrors();
    $donation = Donation::sole();
    expect($donation->amount)->toBeNull();

    $this->actingAs($actor)
        ->patch(route('donations.update', ['donation' => $donation]), ['date' => '2026-10-02', 'amount' => '40'])
        ->assertSessionHasNoErrors();
    expect($donation->fresh()->date->toDateString())->toBe('2026-10-02')
        ->and($donation->fresh()->amount)->toBe('40.00')
        ->and($donation->fresh()->updated_by)->toBe($actor->id);

    $this->actingAs($actor)
        ->delete(route('donations.destroy', ['donation' => $donation]))
        ->assertRedirect();
    expect(Donation::count())->toBe(0);
})->with(['Secretary', 'Chair', 'Treasurer', 'parent officer', 'member admin']);

it('refuses everyone else, the donor included', function (string $outsider) {
    $group = friendsGroup();
    $donor = donorsMembership($group);
    $donation = donationOn($donor);
    $actor = match ($outsider) {
        'ordinary member' => donorsMembership($group, MembershipStatus::Full)->member,
        'the donor' => $donor->member,
        'officer of another Group' => donationsOfficerOf(friendsGroup(), Role::Secretary),
        'Statistician' => donationsOfficerOf($group, Role::Statistician),
    };

    $this->actingAs($actor)->post(route('donations.store', ['membership' => $donor]), ['date' => '2026-10-01'])->assertForbidden();
    $this->actingAs($actor)->patch(route('donations.update', ['donation' => $donation]), ['date' => '2026-10-02'])->assertForbidden();
    $this->actingAs($actor)->delete(route('donations.destroy', ['donation' => $donation]))->assertForbidden();

    expect(Donation::sole()->date->toDateString())->toBe('2026-10-01');
})->with(['ordinary member', 'the donor', 'officer of another Group', 'Statistician']);

it('refuses Donations on a Group that does not take donors, the super-tier too', function () {
    $group = Group::factory()->create(['takes_donors' => false]);
    $membership = donorsMembership($group, MembershipStatus::Full);
    $donation = donationOn($membership);

    foreach ([donationsOfficerOf($group, Role::Secretary), Member::factory()->superTier()->create()] as $actor) {
        $this->actingAs($actor)->post(route('donations.store', ['membership' => $membership]), ['date' => '2026-10-01'])->assertForbidden();
        $this->actingAs($actor)->patch(route('donations.update', ['donation' => $donation]), ['date' => '2026-10-02'])->assertForbidden();
        $this->actingAs($actor)->delete(route('donations.destroy', ['donation' => $donation]))->assertForbidden();
    }

    expect(Donation::count())->toBe(1);
});

it('accepts a Donation on a membership of any standing', function () {
    $group = friendsGroup();
    $full = donorsMembership($group, MembershipStatus::Full);

    $this->actingAs(donationsOfficerOf($group, Role::Secretary))
        ->post(route('donations.store', ['membership' => $full]), ['date' => '2026-10-01'])
        ->assertSessionHasNoErrors();

    expect(Donation::sole()->group_member_id)->toBe($full->id);
});

it('refuses a future date, a negative amount and more than two decimals', function (array $input, string $field) {
    $group = friendsGroup();
    $donor = donorsMembership($group);

    $this->travelTo('2026-12-20 12:00');
    $this->actingAs(donationsOfficerOf($group, Role::Secretary))
        ->post(route('donations.store', ['membership' => $donor]), $input)
        ->assertSessionHasErrors($field);

    expect(Donation::count())->toBe(0);
})->with([
    'future date' => [['date' => '2026-12-21'], 'date'],
    'no date' => [['amount' => '10'], 'date'],
    'negative amount' => [['date' => '2026-12-01', 'amount' => '-1'], 'amount'],
    'three decimals' => [['date' => '2026-12-01', 'amount' => '1.005'], 'amount'],
]);

it('answers a French page in French', function () {
    $group = friendsGroup();
    $donor = donorsMembership($group);

    $this->travelTo('2026-12-20 12:00');
    $this->actingAs(donationsOfficerOf($group, Role::Secretary))
        ->withHeader('referer', url('/fr/groupes/'.$group->slug))
        ->post(route('donations.store', ['membership' => $donor]), ['date' => '2026-12-21'])
        ->assertSessionHasErrors(['date' => 'La date du don ne peut pas être dans le futur.']);
});

it('accepts today and a zero amount', function () {
    $group = friendsGroup();
    $donor = donorsMembership($group);

    $this->travelTo('2026-12-20 12:00');
    $this->actingAs(donationsOfficerOf($group, Role::Secretary))
        ->post(route('donations.store', ['membership' => $donor]), ['date' => '2026-12-20', 'amount' => '0'])
        ->assertSessionHasNoErrors();

    expect(Donation::sole()->amount)->toBe('0.00');
});

it('deletes the Donations with their membership', function () {
    $group = friendsGroup();
    $donor = donorsMembership($group);
    donationOn($donor);
    donationOn($donor, '2026-11-01', '5.00');

    $donor->delete();

    expect(Donation::count())->toBe(0);
});

it('answers 404 on every Donation route with the flag off', function () {
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => false]);
    $group = friendsGroup();
    $donor = donorsMembership($group);
    $donation = donationOn($donor);
    $secretary = donationsOfficerOf($group, Role::Secretary);

    $this->actingAs($secretary)->post(route('donations.store', ['membership' => $donor]), ['date' => '2026-10-01'])->assertNotFound();
    $this->actingAs($secretary)->patch(route('donations.update', ['donation' => $donation]), ['date' => '2026-10-02'])->assertNotFound();
    $this->actingAs($secretary)->delete(route('donations.destroy', ['donation' => $donation]))->assertNotFound();
});

function rosterPage(Member $viewer, Group $group)
{
    return test()->actingAs($viewer)->get(route('groups.show', ['group' => $group, 'section' => 'roster']));
}

it('shows a keeper each row Last donation, the newest date, and its Donation list', function () {
    $group = friendsGroup();
    $donor = donorsMembership($group);
    donationOn($donor, '2025-03-01', '10.00');
    $newest = donationOn($donor, '2026-06-15', '25.50');
    donationOn($donor, '2026-01-10');
    $none = donorsMembership($group, MembershipStatus::Full);

    rosterPage(donationsOfficerOf($group, Role::Treasurer), $group)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.viewDonations', true)
            ->where('roster', function (Collection $roster) use ($donor, $none, $newest) {
                $row = $roster->firstWhere('membership_id', $donor->id);
                $empty = $roster->firstWhere('membership_id', $none->id);

                return $row['last_donation'] === '2026-06-15'
                    && $row['donations'][0] === ['id' => $newest->id, 'date' => '2026-06-15', 'amount' => '25.50']
                    && collect($row['donations'])->pluck('date')->all() === ['2026-06-15', '2026-01-10', '2025-03-01']
                    && $empty['last_donation'] === null
                    && $empty['donations'] === [];
            }));
});

it('hides the Last donation column and lists from everyone else', function () {
    $group = friendsGroup();
    $donor = donorsMembership($group);
    donationOn($donor);

    rosterPage($donor->member, $group)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.viewDonations', false)
            ->where('roster', fn (Collection $roster) => $roster->every(
                fn (array $row) => ! array_key_exists('last_donation', $row) && ! array_key_exists('donations', $row),
            )));
});

it('shows no Donations on a Group that does not take donors', function () {
    $group = Group::factory()->create(['takes_donors' => false]);

    rosterPage(donationsOfficerOf($group, Role::Secretary), $group)
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.viewDonations', false)
            ->where('roster', fn (Collection $roster) => ! array_key_exists('last_donation', $roster->first())));
});

it('shows no Donations on the roster with the flag off', function () {
    Feature::for(Rollout::SCOPE)->activate('people-records', ['everyone' => false]);
    $group = friendsGroup();
    donationOn(donorsMembership($group));

    rosterPage(donationsOfficerOf($group, Role::Secretary), $group)
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.viewDonations', false)
            ->where('roster', fn (Collection $roster) => ! array_key_exists('last_donation', $roster->first())));
});
