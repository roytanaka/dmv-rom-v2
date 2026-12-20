<?php

namespace App\Support\Groups;

use App\Actions\AddDonor;
use App\Actions\RemoveDonor;
use App\Enums\Category;
use App\Features\PeopleRecords;
use App\Http\Requests\UpdateDonorRequest;
use App\Models\Donation;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Support\PersonMatches;

/**
 * What a Friends Group's roster sends for Add donor (#1210, ADR-0038 §16), behind the
 * `people-records` flag, and its Donations (#1212): whether the viewer may add a donor or reads the
 * Donations, each row's editable Donor fields and Donations, and the Add donor search. Each check is
 * "flag on, Group takes donors, policy allows", kept here in one place. UI hints and a read only; the Form Requests enforce every write.
 */
class DonorRoster
{
    /**
     * Whether the viewer gets Add donor: the flag is on, the Group takes donors, and they may add
     * one. The root and Takes donors checks sit outside the Gate verdict, as StoreDonorRequest's do.
     */
    public static function canAdd(Member $viewer, Group $group): bool
    {
        return $group->takes_donors
            && ! $group->isRoot()
            && PeopleRecords::isOnFor($viewer)
            && $viewer->can('addDonor', [GroupMember::class, $group]);
    }

    /**
     * Whether the viewer reads this Group's Donations (#1212): the flag is on, the Group takes
     * donors, and the DonationPolicy lets them. The Group check sits outside the Gate, as the Form
     * Requests have it, so the super-tier sees no column on another Group either.
     */
    public static function viewsDonations(Member $viewer, Group $group): bool
    {
        return $group->takes_donors
            && PeopleRecords::isOnFor($viewer)
            && $viewer->can('viewAny', [Donation::class, $group]);
    }

    /**
     * A roster row's Donations (#1212): the Last donation (the newest date) for the column, and
     * the full list, newest first, for the Donations dialog. Call only when the viewer
     * {@see viewsDonations()}.
     *
     * @return array{last_donation: string|null, donations: list<array{id: int, date: string, amount: string|null}>}
     */
    public static function donationColumns(GroupMember $membership): array
    {
        $donations = $membership->donations
            ->sortBy([['date', 'desc'], ['id', 'desc']])
            ->map(fn (Donation $donation) => ['id' => $donation->id, ...$donation->row()])
            ->values()
            ->all();

        return [
            'last_donation' => $donations[0]['date'] ?? null,
            'donations' => $donations,
        ];
    }

    /**
     * The Donor's identity fields for the roster's Edit donor dialog, or null when the viewer may
     * not edit them. Only a Member whose Category is Donor.
     *
     * @return array<string, string|null>|null
     */
    public static function fields(Member $viewer, Group $group, GroupMember $membership): ?array
    {
        $donor = $membership->member;
        $membership->setRelation('group', $group);

        if ($donor->category !== Category::Donor
            || ! $group->takes_donors
            || ! PeopleRecords::isOnFor($viewer)
            || ! $viewer->can('updateDonor', $membership)) {
            return null;
        }

        return $donor->only(AddDonor::FIELDS);
    }

    /**
     * The Edit donor fields shown read-only: the sign-in fields once the Donor has signed in.
     * UI hint only; UpdateDonorRequest refuses them.
     *
     * @return list<string>
     */
    public static function lockedFields(GroupMember $membership): array
    {
        return UpdateDonorRequest::lockedFields($membership->member);
    }

    /**
     * What the roster's hard-remove of this row does as Remove a Donor (#1211), for its
     * confirmation: `person` when the Member goes too, `membership` when only the membership goes,
     * or null when the row is no Remove a Donor. Call only for a row the viewer may hard-remove.
     *
     * @return 'person'|'membership'|null
     */
    public static function removal(Member $viewer, Group $group, GroupMember $membership): ?string
    {
        $membership->setRelation('group', $group);

        if (! RemoveDonor::appliesTo($membership, $viewer)) {
            return null;
        }

        return app(RemoveDonor::class)->deletesPerson($membership) ? 'person' : 'membership';
    }

    /**
     * The people the Add donor search finds (ADR-0038 §16): {@see PersonMatches}, the same search
     * Add member runs, each flagged when they already have a row on this roster. Empty for a viewer
     * without Add donor.
     *
     * @return list<array{id: int, first_name: string, last_name: string, on_roster: bool}>
     */
    public static function matches(Member $viewer, Group $group, string $firstName, string $lastName, string $email): array
    {
        if (! self::canAdd($viewer, $group)) {
            return [];
        }

        $onRoster = $group->memberships()->pluck('member_id')->all();

        return PersonMatches::for($firstName, $lastName, $email)
            ->map(fn (Member $member): array => [
                'id' => $member->id,
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'on_roster' => in_array($member->id, $onRoster, true),
            ])
            ->values()
            ->all();
    }
}
