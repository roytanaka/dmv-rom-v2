<?php

namespace App\Http\Requests;

use App\Models\Donation;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Deleting a Donation recorded in error (#1212, ADR-0038 §16). Authorized through the
 * DonationPolicy's `delete`, on a Group that still takes donors.
 */
class DeleteDonationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Donation $donation */
        $donation = $this->route('donation');

        return $donation->membership->group->takes_donors
            && $this->user()->can('delete', $donation);
    }

    /**
     * No input.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }
}
