<?php

namespace App\Http\Requests\Settings;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Changing your own password on Account settings (#1279). The rules Set password and reset
 * use, plus the current password, with messages in the page's language.
 */
class PasswordUpdateRequest extends FormRequest
{
    /**
     * Any signed-in Member; the route's auth middleware makes sure there is one.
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
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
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
