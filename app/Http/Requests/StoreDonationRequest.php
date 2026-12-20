<?php

namespace App\Http\Requests;

use App\Models\Donation;
use App\Models\GroupMember;
use App\Support\OrgTime;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Recording a Donation on a membership (#1212, ADR-0038 §16). Only a membership in a Group that
 * takes donors accepts one, any standing; that check sits outside the Gate so it holds for the
 * super-tier too. Authority is the DonationPolicy's `create`.
 */
class StoreDonationRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var GroupMember $membership */
        $membership = $this->route('membership');

        return $membership->group->takes_donors
            && $this->user()->can('create', [Donation::class, $membership]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return self::fields();
    }

    /**
     * A date no later than today and an optional amount, at least zero, in dollars and cents.
     * Shared with the update request.
     *
     * @return array<string, array<mixed>>
     */
    public static function fields(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.OrgTime::today()->toDateString()],
            'amount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'max:99999999.99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::fieldMessages();
    }

    /**
     * @return array<string, string>
     */
    public static function fieldMessages(): array
    {
        return [
            'date.before_or_equal' => trans('group.donations.future_date'),
        ];
    }
}
