<?php

namespace App\Actions;

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Features\PeopleRecords;
use App\Models\GroupMember;
use App\Models\Member;
use Illuminate\Support\Facades\DB;

/**
 * Remove a Donor from a Friends Group roster (#1211, ADR-0038 §16): the roster's hard-remove on a
 * Donor-standing membership. The membership goes, its Donations with it by the foreign key's
 * cascade. When the person has Category Donor, no other Memberships and nothing
 * {@see DeleteMember} refuses (an Hours record, a hosted Invitation), the Member goes too, through
 * DeleteMember: the narrow extra path ADR-0038 §6 allows here. Otherwise only the membership goes.
 */
class RemoveDonor
{
    public function __construct(private readonly DeleteMember $deleteMember) {}

    /**
     * Whether the roster's hard-remove of this membership is a Remove a Donor: the flag is on for
     * the viewer, the Group takes donors and the standing is Donor. Otherwise it is today's plain
     * hard-remove.
     */
    public static function appliesTo(GroupMember $membership, Member $viewer): bool
    {
        return $membership->status === MembershipStatus::Donor
            && $membership->group->takes_donors
            && PeopleRecords::isOnFor($viewer);
    }

    /**
     * Whether removing this membership also deletes the person.
     */
    public function deletesPerson(GroupMember $membership): bool
    {
        $member = $membership->member->loadMissing('memberships');

        return $member->category === Category::Donor
            && $member->memberships->every(fn (GroupMember $each) => $each->is($membership))
            && $this->deleteMember->refusal($member) === null;
    }

    public function remove(GroupMember $membership, Member $actor): void
    {
        DB::transaction(function () use ($membership, $actor): void {
            if ($this->deletesPerson($membership)) {
                // The Member's delete cascades to the membership and its Donations.
                $this->deleteMember->delete($membership->member, $actor);

                return;
            }

            $membership->delete();
        });
    }
}
