<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Set password (#1177, ADR-0035 §7): a Member who signed in with the First sign-in chooses their
 * v2 password here. Only a Member with no password uses it; anyone else goes to the Dashboard, so
 * the page can never change a password without the current one.
 */
class SetPasswordController extends Controller
{
    public function edit(Request $request): Response|RedirectResponse
    {
        /** @var Member $member */
        $member = $request->user();

        if ($member->hasChosenPassword()) {
            return to_route('dashboard');
        }

        return Inertia::render('auth/SetPassword', [
            'firstName' => $member->first_name,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var Member $member */
        $member = $request->user();

        if ($member->hasChosenPassword()) {
            return to_route('dashboard');
        }

        // The reset form's rules (NewPasswordController), with messages in the page's language.
        $validated = $request->validate([
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'password.required' => __('auth.set_password.errors.required'),
            'password.confirmed' => __('auth.set_password.errors.confirmed'),
            'password.min' => __('auth.set_password.errors.min'),
        ]);

        $member->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
            // A chosen password ends the First sign-in, so its wrong-try count and lock go too (#1180).
            'first_sign_in_failures' => 0,
            'first_sign_in_locked_at' => null,
        ])->save();

        $request->session()->regenerate();

        return to_route('dashboard');
    }
}
