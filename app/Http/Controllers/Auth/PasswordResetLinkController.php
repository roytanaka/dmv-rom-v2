<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Category;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\PasswordResetLinkRequest;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    /**
     * Show the password reset link request page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Handle an incoming password reset link request. The link is built in the page's language,
     * so a reset asked for in French emails the French Reset password page (#1284).
     */
    public function store(PasswordResetLinkRequest $request): RedirectResponse
    {
        // A link goes only to a Member who can sign in (#1179, ADR-0035 §7); the message below is
        // the same either way, so the form leaks nothing.
        Password::sendResetLink([
            ...$request->only('email'),
            fn (Builder $query) => $query->whereIn('category', Category::signingIn()),
        ]);

        return back()->with('status', __('auth.forgot_password.sent'));
    }
}
