<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SetPasswordRequest;
use App\Models\Member;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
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
            // The shortest password the rules take, for the hint, so it never drifts from them.
            'passwordMin' => Password::defaults()->appliedRules()['min'],
        ]);
    }

    public function update(SetPasswordRequest $request): RedirectResponse
    {
        /** @var Member $member */
        $member = $request->user();

        if ($member->hasChosenPassword()) {
            return to_route('dashboard');
        }

        $member->choosePassword($request->validated('password'));

        $request->session()->regenerate();

        return to_route('dashboard');
    }
}
