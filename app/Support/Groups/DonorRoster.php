<?php

namespace App\Support\Groups;

use App\Actions\AddDonor;
use App\Enums\Category;
use App\Features\PeopleRecords;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;

/**
 * What a Friends Group's roster sends for Add donor (#1210, ADR-0038 §16), behind the
 * `people-records` flag: whether the viewer may add a donor, each row's editable Donor fields, and
 * the Add donor search. UI hints and a read only; the Form Requests enforce every write.
 */
class DonorRoster
{
    /** How many matches the Add donor search returns. */
    private const MATCH_LIMIT = 20;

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
     * The people the Add donor search finds (ADR-0038 §16): every word in the first or last name,
     * or the exact email, so the search never reveals part of an address. Everyone but the Deceased and
     * those whose personal data was removed; anyone with a row on this roster is flagged. Empty for a
     * viewer without Add donor, or for fewer than 2 characters.
     *
     * @return list<array{id: int, first_name: string, last_name: string, on_roster: bool}>
     */
    public static function matches(Member $viewer, Group $group, string $search): array
    {
        $search = trim($search);

        if (mb_strlen($search) < 2 || ! self::canAdd($viewer, $group)) {
            return [];
        }

        $words = preg_split('/\s+/', $search);
        $onRoster = $group->memberships()->pluck('member_id')->all();

        return Member::query()
            ->where('category', '!=', Category::Deceased)
            ->whereNull('personal_data_removed_at')
            ->where(fn (Builder $query) => $query
                ->where(function (Builder $names) use ($words) {
                    foreach ($words as $word) {
                        $names->where(fn (Builder $name) => $name
                            ->where('first_name', 'like', "%{$word}%")
                            ->orWhere('last_name', 'like', "%{$word}%"));
                    }
                })
                ->orWhere('email', mb_strtolower($search)))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->limit(self::MATCH_LIMIT)
            ->get(['id', 'first_name', 'last_name'])
            ->map(fn (Member $member): array => [
                'id' => $member->id,
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
                'on_roster' => in_array($member->id, $onRoster, true),
            ])
            ->all();
    }
}
