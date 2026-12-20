<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Donation;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;

/**
 * Who reads and edits Donations (#1212, ADR-0038 §16): the Group's Secretary or Chair, a parent
 * officer (all through {@see Member::administersOrOversees()}), its Treasurer (Chair-implication
 * does not reach Treasurer, so the Chair passes through the first check), and member
 * administration. The membership's own Member also reads their own. Nobody else sees them.
 *
 * Whether the Group takes donors is a fact about the Group, not an authority question: the Form
 * Requests check it outside the Gate, so the super-tier is refused on a Group that doesn't too.
 */
class DonationPolicy
{
    /** Who reads the roster's Last donation column and the Donation lists on a Group. */
    public function viewAny(Member $actor, Group $group): bool
    {
        return $this->keeps($actor, $group);
    }

    /** Who reads one Donation: those who keep the Group's Donations, and the Member it is from. */
    public function view(Member $actor, Donation $donation): bool
    {
        return $donation->membership->member_id === $actor->id
            || $this->keeps($actor, $donation->membership->group);
    }

    /** Who records a Donation on a membership. */
    public function create(Member $actor, GroupMember $membership): bool
    {
        return $this->keeps($actor, $membership->group);
    }

    public function update(Member $actor, Donation $donation): bool
    {
        return $this->keeps($actor, $donation->membership->group);
    }

    public function delete(Member $actor, Donation $donation): bool
    {
        return $this->keeps($actor, $donation->membership->group);
    }

    private function keeps(Member $actor, Group $group): bool
    {
        return $actor->administersOrOversees($group)
            || $actor->canActAs(Role::Treasurer, $group)
            || $actor->hasMemberAdminAuthority();
    }
}
