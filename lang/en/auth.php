<?php

// Authentication chrome (English). The top three keys are Laravel's framework
// defaults — they MUST stay (login-failure, wrong-password, and throttle messages
// resolve through them; LoginRequest reads auth.failed / auth.throttle). The
// `login` array is the ROM split-login screen copy (#157); French lives in
// lang/fr/auth.php, mirrored key-for-key. The department name stays English in
// both locales, consistent with institutional.php (PRD #104).
return [

    // Framework auth messages — do not remove or rename.
    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',

    // ROM split-login screen.
    'login' => [
        'heading' => 'Sign in',
        'welcome' => 'Welcome back to the Department of Museum Volunteers.',

        'email' => 'Email',
        'password' => 'Password',
        'forgot' => 'Forgot your password?',
        'remember' => 'Remember me',
        'submit' => 'Sign in',

        // Shown after an expired session sends a member back to sign in.
        'session_expired' => 'Your session expired. Sign in again to continue.',

        // Accessible names for the password show/hide toggle.
        'show_password' => 'Show password',
        'hide_password' => 'Hide password',

        // Reception footer. `help_before` carries the phone (plain text, :phone)
        // and runs up to the mailto link; `help_email` is the link text; the
        // sentence-ending period is rendered in the template after the link.
        'help_before' => 'New to the Department of Museum Volunteers, or having trouble signing in? Call DMV Reception at :phone or',
        'help_email' => 'email the office',

        // Photo captions over the hero scrim.
        'photo_location' => 'Royal Ontario Museum · Toronto',
        'photo_credit' => 'Photo: Narciso Arellano / Unsplash',
    ],

    // The live hint under a new password field on Set password, reset and Account settings
    // (#1277, ADR-0035 §7). :min comes from the server's password rule.
    'password_length' => [
        'empty' => 'At least :min characters.',
        'count' => ':count of :min characters',
        'enough' => 'Long enough',
    ],

    // Set password (#1177, ADR-0035 §7): the one page a Member sees after the First sign-in,
    // until they save a v2 password.
    'set_password' => [
        'title' => 'Set password',
        'heading' => 'Welcome, :name',
        'intro' => 'Choose a new password. From now on you sign in with it instead of your membership number.',
        'password' => 'New password',
        'confirm' => 'Confirm new password',
        'submit' => 'Save password',
        'sign_out' => 'Sign out',
        'errors' => [
            'required' => 'Enter a new password.',
            'confirmed' => 'The two passwords don’t match.',
            'min' => 'Your password must be at least :min characters.',
        ],
    ],

    // Refusals on Sign in, Forgot password and Reset password (#1284).
    'errors' => [
        'email_required' => 'Enter your email address.',
        'email_invalid' => 'Enter a valid email address.',
        'password_required' => 'Enter your password.',
    ],

    // Forgot password (#1284).
    'forgot_password' => [
        'title' => 'Forgot password',
        'description' => 'Enter your email to receive a password reset link',
        'email' => 'Email address',
        'submit' => 'Email password reset link',
        // "Or, return to" then the link to Sign in.
        'return_before' => 'Or, return to',
        'return_link' => 'sign in',
        // The same answer whether or not the account exists, so the form leaks nothing.
        'sent' => 'A reset link will be sent if the account exists.',
    ],

    // Reset password (#1284): the page a reset link opens.
    'reset_password' => [
        'title' => 'Reset password',
        'description' => 'Please enter your new password below',
        'email' => 'Email',
        'password' => 'Password',
        'confirm' => 'Confirm password',
        'submit' => 'Reset password',
    ],
];
