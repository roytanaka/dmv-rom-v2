<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesPersonFields;
use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Creating a new Donor on a Friends Group roster (#1210, ADR-0038 §16). Authorized through the
 * GroupMemberPolicy's `addDonor`; the Takes donors and root checks sit here too, outside the Gate
 * verdict, so the super-tier's short-circuit can't add a Donor to any other Group. Only the names
 * are required, as in v1; a taken email is refused (ADR-0001).
 */
class StoreDonorRequest extends FormRequest
{
    use ValidatesPersonFields;

    public function authorize(): bool
    {
        /** @var Group $group */
        $group = $this->route('group');

        return $group->takes_donors
            && ! $group->isRoot()
            && $this->user()->can('addDonor', [GroupMember::class, $group]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->donorRules(null);
    }
}
