<?php

namespace App\Http\Requests\Auth;

use App\Enums\Category;
use App\Models\Member;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * In the page's language (#1284).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.required' => __('auth.errors.email_required'),
            'email.email' => __('auth.errors.email_invalid'),
            'password.required' => __('auth.errors.password_required'),
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // Only a Member who can sign in may sign in (#1179, ADR-0035 §7): Resigned, Withdrawn and
        // Deceased fail exactly like a wrong password, so the form leaks nothing.
        $credentials = [
            ...$this->only('email', 'password'),
            fn (Builder $query) => $query->whereIn('category', Category::signingIn()),
        ];

        if (! Auth::attempt($credentials, $this->boolean('remember')) && ! $this->attemptFirstSignIn($credentials)) {
            RateLimiter::hit($this->throttleKey());

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * The First sign-in (#1177, ADR-0035 §7): a Member who has never chosen a v2 password signs in
     * with the last 4 characters of their Membership number. It ignores Remember me, so a
     * 4-character sign-in never outlives the session; Auth::login fires Login, so the Sign-in log
     * row is written as for any sign-in.
     *
     * @param  array<int|string, mixed>  $credentials
     */
    private function attemptFirstSignIn(array $credentials): bool
    {
        /** @var Member|null $member */
        $member = Auth::guard('web')->getProvider()->retrieveByCredentials($credentials);

        if ($member === null) {
            return false;
        }

        // Wrong tries count towards the lock (#1180); a right one starts the count again.
        if (! $member->passesFirstSignIn($this->string('password')->value())) {
            $member->recordFailedFirstSignIn();

            return false;
        }

        $member->clearFirstSignInFailures();

        Auth::guard('web')->login($member);

        return true;
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
