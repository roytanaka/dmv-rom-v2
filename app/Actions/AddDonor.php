<?php

namespace App\Actions;

use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use Illuminate\Support\Facades\DB;

/**
 * Add a new Donor to a Group that takes donors (#1210, ADR-0038 §16): a Member with Category
 * Donor, its Category history entry (Donor, today), the given names, email, phones and
 * membership number, no password and its author, plus the Donor membership, in one transaction.
 * With no password they sign in through the First sign-in (ADR-0035 §7). The Donor entry is the first
 * Category history entry, through {@see ChangeCategory::start()}, so no §4 side effect runs.
 */
class AddDonor
{
    /** The fields the roster form sets on a new Donor. */
    public const FIELDS = ['first_name', 'last_name', 'email', 'phone', 'alternate_phone', 'business_phone', 'membership_number'];

    public function __construct(private ChangeCategory $changeCategory) {}

    /**
     * @param  array<string, string|null>  $fields  the validated {@see FIELDS}
     */
    public function add(Group $group, array $fields, Member $actor): GroupMember
    {
        return DB::transaction(function () use ($group, $fields, $actor): GroupMember {
            $member = new Member;
            $member->forceFill([
                ...array_intersect_key($fields, array_flip(self::FIELDS)),
                'password' => null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();
            // The row starts on the column default; the Category is ChangeCategory's alone to set.
            $member->refresh();

            $this->changeCategory->start($member, Category::Donor, $actor);

            return $group->memberships()->create([
                'member_id' => $member->id,
                'status' => MembershipStatus::Donor,
            ]);
        });
    }
}
