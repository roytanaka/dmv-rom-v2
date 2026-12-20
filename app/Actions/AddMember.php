<?php

namespace App\Actions;

use App\Enums\Category;
use App\Models\Member;
use Illuminate\Support\Facades\DB;

/**
 * Add member (#1215, ADR-0038 §5): member administration creates a Member of any Category. The
 * Member starts with no password and signs in through Forgot password (or the First sign-in, once
 * a Membership number is on the record). The starting Category is the first Category history
 * entry, dated today, through {@see ChangeCategory::start()}, so no §4 side effect runs.
 */
class AddMember
{
    public function __construct(private ChangeCategory $changeCategory) {}

    /**
     * @param  array{first_name: string, last_name: string, email?: string|null}  $names
     */
    public function add(array $names, Category $category, Member $actor): Member
    {
        return DB::transaction(function () use ($names, $category, $actor): Member {
            $member = new Member;
            $member->forceFill([
                'first_name' => $names['first_name'],
                'last_name' => $names['last_name'],
                'email' => $names['email'] ?? null,
                'password' => null,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ])->save();
            // The row starts on the column default; the Category is ChangeCategory's alone to set.
            $member->refresh();

            $this->changeCategory->start($member, $category, $actor);

            return $member;
        });
    }
}
