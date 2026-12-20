<?php

namespace App\Http\Requests\Concerns;

use App\Models\Member;
use Illuminate\Validation\Rule;

/**
 * The Donor identity fields an officer sets from a Friends Group roster (#1210): names required,
 * everything else optional, and an email one other Member already holds refused (ADR-0001). The
 * email is lowercased first, as every stored email is.
 */
trait ValidatesDonorFields
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function donorRules(?int $ignoreMemberId): array
    {
        $line = ['nullable', 'string', 'max:255'];

        return [
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255', Rule::unique(Member::class)->ignore($ignoreMemberId)],
            'phone' => $line,
            'alternate_phone' => $line,
            'business_phone' => $line,
            'membership_number' => $line,
        ];
    }
}
