<?php

namespace App\Http\Requests;

use App\Enums\Category;
use App\Http\Requests\Concerns\ValidatesPersonFields;
use App\Models\GroupMember;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Editing a Donor's name, email, phones and membership number from a Friends Group roster (#1210,
 * ADR-0038 §16), through the GroupMemberPolicy's `updateDonor`: only a Donor whose every
 * Membership is in Groups the officer administers or oversees.
 */
class UpdateDonorRequest extends FormRequest
{
    use ValidatesPersonFields;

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
}
