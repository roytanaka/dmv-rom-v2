<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Changing your own password on Account settings (#1279). The new-password rules of Set
 * password and reset, plus the current password. Messages are in the page's language; the
 * new password's share Set password's wording, so the two screens say the same thing.
 */
class PasswordUpdateRequest extends FormRequest
{
    /**
     * Authorize against the MemberPolicy's self branch (ADR-0017), as the other Settings
     * requests do: explicit, not a blind `return true`.
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->user());
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'current_password.required' => __('settings.password.errors.current_password_required'),
            'current_password.current_password' => __('settings.password.errors.current_password_wrong'),
            'password.required' => __('auth.set_password.errors.required'),
            'password.confirmed' => __('auth.set_password.errors.confirmed'),
            'password.min' => __('auth.set_password.errors.min'),
        ];
    }
}
