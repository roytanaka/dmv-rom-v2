<?php

namespace App\Http\Requests;

use App\Models\Donation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Changing a Donation's date or amount (#1212, ADR-0038 §16). Authorized through the
 * DonationPolicy's `update`, on a Group that still takes donors.
 */
class UpdateDonationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Donation $donation */
        $donation = $this->route('donation');

        return $donation->membership->group->takes_donors
            && $this->user()->can('update', $donation);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return StoreDonationRequest::fields();
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return StoreDonationRequest::fieldMessages();
    }
}
