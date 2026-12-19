<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Saving the password chosen on Set password (#1177, ADR-0035 §7). The reset form's rules
 * (NewPasswordController), with messages in the page's language.
 */
class SetPasswordRequest extends FormRequest
{
    /**
     * Any signed-in Member; the controller sends one who already has a password to the Dashboard.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.required' => __('auth.set_password.errors.required'),
            'password.confirmed' => __('auth.set_password.errors.confirmed'),
            'password.min' => __('auth.set_password.errors.min'),
        ];
    }
}
