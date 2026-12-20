<?php

namespace App\Http\Requests;

use App\Enums\Category;
use App\Http\Requests\Concerns\ValidatesPersonFields;
use App\Models\GroupMember;
use App\Models\Member;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Editing a Donor's name, email, phones and membership number from a Friends Group roster (#1210,
 * ADR-0038 §16), through the GroupMemberPolicy's `updateDonor`: only a Donor whose every
 * Membership is in Groups the officer administers or oversees. Once the Donor has signed in (chosen
 * a password), their email and membership number are locked here, for everyone: Records changes
 * them on the Member record.
 */
class UpdateDonorRequest extends FormRequest
{
    use ValidatesPersonFields;

    /** The sign-in fields a signed-in Donor's Edit donor no longer changes. */
    public const SIGN_IN_FIELDS = ['email', 'membership_number'];

    /**
     * The fields Edit donor may not change for this Donor: the sign-in fields once they have
     * chosen a password, which only a Donor who signed in has (ADR-0035 §7).
     *
     * @return list<string>
     */
    public static function lockedFields(Member $donor): array
    {
        return $donor->hasChosenPassword() ? self::SIGN_IN_FIELDS : [];
    }

    public function authorize(): bool
    {
        /** @var GroupMember $membership */
        $membership = $this->route('membership');

        return $membership->group->takes_donors
            && $membership->member->category === Category::Donor
            && $this->user()->can('updateDonor', $membership);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->donorRules($this->route('membership')->member_id);
    }

    /**
     * Refuse a locked field sent changed. One sent as it is passes, so the dialog can send the
     * whole form. Email compares in any letter case, as stored emails are lowercased.
     *
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $donor = $this->route('membership')->member;

            foreach (self::lockedFields($donor) as $field) {
                if ($this->has($field)
                    && mb_strtolower(trim((string) $this->input($field))) !== mb_strtolower(trim((string) $donor->{$field}))) {
                    $validator->errors()->add($field, __('group.donor.signed_in_locked'));
                }
            }
        }];
    }
}
