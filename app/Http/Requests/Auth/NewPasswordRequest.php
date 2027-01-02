<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Reset password (#1284): the new password from a reset link. The new password's messages share
 * Set password's wording, as Account settings does (#1279); all are in the page's language.
 */
class NewPasswordRequest extends FormRequest
{
    /**
     * A guest page: the token is the proof, and Password::reset checks it.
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
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'token.required' => __('passwords.token'),
            'email.required' => __('auth.errors.email_required'),
            'email.email' => __('auth.errors.email_invalid'),
            'password.required' => __('auth.set_password.errors.required'),
            'password.confirmed' => __('auth.set_password.errors.confirmed'),
            'password.min' => __('auth.set_password.errors.min'),
        ];
    }
}
