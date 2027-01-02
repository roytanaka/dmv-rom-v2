<?php

use App\Models\Member;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Sign in, Forgot password and Reset password in French (#1284, ADR-0008 §5): each page has a
 * French address, speaks the page's language, links to its twin, and keeps a Member in French
 * from a signed-out visit through a reset back to the sign-in.
 */

/** The message a key gives in one language, whatever language the last request left set. */
function inLocale(string $locale, string $key, array $replace = []): string
{
    return trans($key, $replace, $locale);
}

/**
 * The link a reset email carries, built while the current locale's routes are registered.
 */
function resetLinkOf(ResetPassword $notification, Member $member): string
{
    return $notification->toMail($member)->actionUrl;
}

// ─── The pages at both addresses ────────────────────────────────────────────

it('serves each page at its English address in English, with a link to the French twin', function (string $path, string $component, string $twin) {
    $this->get($path)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component($component)
            ->where('locale', 'en')
            ->where('localeSwitcher.options.1.code', 'fr')
            ->where('localeSwitcher.options.1.url', url($twin)));
})->with([
    'sign in' => ['/login', 'auth/Login', '/fr/connexion'],
    'forgot password' => ['/forgot-password', 'auth/ForgotPassword', '/fr/mot-de-passe-oublie'],
]);

it('serves each page at its French address in French, with a link to the English twin', function (string $path, string $component, string $twin) {
    $this->withLocaleRoutes('fr', function () use ($path, $component, $twin) {
        $this->get($path)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component($component)
                ->where('locale', 'fr')
                ->where('localeSwitcher.options.0.code', 'en')
                ->where('localeSwitcher.options.0.url', url($twin)));
    });
})->with([
    'sign in' => ['/fr/connexion', 'auth/Login', '/login'],
    'forgot password' => ['/fr/mot-de-passe-oublie', 'auth/ForgotPassword', '/forgot-password'],
]);

it('keeps the token and the email in the Reset password page’s language link', function () {
    $this->get('/reset-password/abc123?email=ada%40example.com')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ResetPassword')
            ->where('locale', 'en')
            ->where('token', 'abc123')
            ->where('email', 'ada@example.com')
            ->where('localeSwitcher.options.1.url', url('/fr/reinitialiser-mot-de-passe/abc123?email=ada%40example.com')));

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/reinitialiser-mot-de-passe/abc123?email=ada%40example.com')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/ResetPassword')
                ->where('locale', 'fr')
                ->where('token', 'abc123')
                ->where('email', 'ada@example.com')
                ->where('localeSwitcher.options.0.url', url('/reset-password/abc123?email=ada%40example.com')));
    });
});

it('keeps the route names, so route() gives each language its own address', function () {
    expect(route('login', absolute: false))->toBe('/login')
        ->and(route('password.request', absolute: false))->toBe('/forgot-password')
        ->and(route('password.reset', 'abc', false))->toBe('/reset-password/abc');

    $this->withLocaleRoutes('fr', function () {
        expect(route('login', absolute: false))->toBe('/fr/connexion')
            ->and(route('password.request', absolute: false))->toBe('/fr/mot-de-passe-oublie')
            ->and(route('password.reset', 'abc', false))->toBe('/fr/reinitialiser-mot-de-passe/abc');
    });
});

// ─── A signed-out visit ─────────────────────────────────────────────────────

it('sends a signed-out visit to the sign-in in the page’s language', function () {
    $this->get('/dashboard')->assertRedirect(url('/login'));

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/tableau-de-bord')->assertRedirect(url('/fr/connexion'));
    });
});

it('signs in from the French page and lands on the French page the Member asked for', function () {
    $member = Member::factory()->create();

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->get('/fr/calendrier')->assertRedirect(url('/fr/connexion'));

        $this->post('/fr/connexion', ['email' => $member->email, 'password' => 'password'])
            ->assertRedirect(url('/fr/calendrier'));
    });

    $this->assertAuthenticatedAs($member);
});

it('signs in from the French page straight to the French Dashboard', function () {
    $member = Member::factory()->create();

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->post('/fr/connexion', ['email' => $member->email, 'password' => 'password'])
            ->assertRedirect('/fr/tableau-de-bord');
    });

    $this->assertAuthenticatedAs($member);
});

// ─── Refusals on Sign in ────────────────────────────────────────────────────

/**
 * Run the callback against the routes of the given language.
 */
function inLanguage(string $locale, callable $callback): void
{
    if ($locale === 'en') {
        $callback();

        return;
    }

    test()->withLocaleRoutes($locale, $callback);
}

it('refuses an empty or malformed sign-in in the page’s language', function (string $locale) {
    inLanguage($locale, function () use ($locale) {
        $this->post(route('login'), ['email' => '', 'password' => ''])
            ->assertSessionHasErrors([
                'email' => inLocale($locale, 'auth.errors.email_required'),
                'password' => inLocale($locale, 'auth.errors.password_required'),
            ]);

        $this->post(route('login'), ['email' => 'not-an-email', 'password' => 'x'])
            ->assertSessionHasErrors(['email' => inLocale($locale, 'auth.errors.email_invalid')]);

        $this->post(route('login'), ['email' => 'nobody@example.com', 'password' => 'wrong-password'])
            ->assertSessionHasErrors(['email' => inLocale($locale, 'auth.failed')]);
    });
})->with(['en', 'fr']);

it('throttles sign-in from the French page, in French', function () {
    $member = Member::factory()->create();

    $this->withLocaleRoutes('fr', function () use ($member) {
        foreach (range(1, 5) as $try) {
            $this->post('/fr/connexion', ['email' => $member->email, 'password' => 'wrong-password']);
        }

        $this->post('/fr/connexion', ['email' => $member->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email');

        expect(session('errors')->first('email'))->toStartWith('Trop de tentatives de connexion.');
    });

    $this->assertGuest();
});

it('lets the First sign-in in from the French page and sends it to the French Set password', function () {
    $member = Member::factory()->firstSignIn()->create(['membership_number' => 'R0012345']);

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->post('/fr/connexion', ['email' => $member->email, 'password' => '2345'])
            ->assertRedirect('/fr/tableau-de-bord');

        $this->get('/fr/tableau-de-bord')->assertRedirect(url('/fr/definir-mot-de-passe'));
    });

    $this->assertAuthenticatedAs($member);
});

it('locks the First sign-in after 10 wrong tries from the French page', function () {
    $member = Member::factory()->firstSignIn()->create(['membership_number' => 'R0012345']);

    $this->withLocaleRoutes('fr', function () use ($member) {
        foreach (range(1, 10) as $network) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$network}"])
                ->post('/fr/connexion', ['email' => $member->email, 'password' => '9999']);
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.50'])
            ->post('/fr/connexion', ['email' => $member->email, 'password' => '2345'])
            ->assertSessionHasErrors(['email' => inLocale('fr', 'auth.failed')]);
    });

    $this->assertGuest();
});

// ─── Forgot password ────────────────────────────────────────────────────────

it('refuses an empty or malformed email on Forgot password in the page’s language', function (string $locale) {
    Notification::fake();

    inLanguage($locale, function () use ($locale) {
        $this->post(route('password.email'), ['email' => ''])
            ->assertSessionHasErrors(['email' => inLocale($locale, 'auth.errors.email_required')]);

        $this->post(route('password.email'), ['email' => 'not-an-email'])
            ->assertSessionHasErrors(['email' => inLocale($locale, 'auth.errors.email_invalid')]);
    });

    Notification::assertNothingSent();
})->with(['en', 'fr']);

it('gives the same answer whether or not the account exists, in the page’s language', function (string $locale) {
    Notification::fake();
    $member = Member::factory()->create();

    inLanguage($locale, function () use ($locale, $member) {
        $this->post(route('password.email'), ['email' => $member->email])
            ->assertSessionHas('status', inLocale($locale, 'auth.forgot_password.sent'));

        $this->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertSessionHas('status', inLocale($locale, 'auth.forgot_password.sent'));
    });

    Notification::assertSentTo($member, ResetPassword::class);
})->with(['en', 'fr']);

// ─── A reset from end to end ────────────────────────────────────────────────

it('emails a French link for a reset asked for in French, and ends on the French sign-in', function () {
    Notification::fake();
    $member = Member::factory()->create(['email' => 'ada@example.com']);

    $this->withLocaleRoutes('fr', function () use ($member) {
        $this->post('/fr/mot-de-passe-oublie', ['email' => $member->email]);

        Notification::assertSentTo($member, ResetPassword::class, function (ResetPassword $notification) use ($member) {
            $link = resetLinkOf($notification, $member);

            expect($link)->toBe(url('/fr/reinitialiser-mot-de-passe/'.$notification->token.'?email=ada%40example.com'));

            $this->get($link)
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page
                    ->component('auth/ResetPassword')
                    ->where('locale', 'fr')
                    ->where('token', $notification->token)
                    ->where('email', 'ada@example.com'));

            $this->post('/fr/reinitialiser-mot-de-passe', [
                'token' => $notification->token,
                'email' => $member->email,
                'password' => 'a-new-password',
                'password_confirmation' => 'a-new-password',
            ])
                ->assertSessionHasNoErrors()
                ->assertRedirect(url('/fr/connexion'))
                ->assertSessionHas('status', inLocale('fr', 'passwords.reset'));

            return true;
        });
    });

    expect(Hash::check('a-new-password', $member->fresh()->password))->toBeTrue();
});

it('emails an English link for a reset asked for in English', function () {
    Notification::fake();
    $member = Member::factory()->create(['email' => 'ada@example.com']);

    $this->post('/forgot-password', ['email' => $member->email]);

    Notification::assertSentTo($member, ResetPassword::class, function (ResetPassword $notification) use ($member) {
        expect(resetLinkOf($notification, $member))
            ->toBe(url('/reset-password/'.$notification->token.'?email=ada%40example.com'));

        return true;
    });
});

it('still takes a reset from an English link with today’s address', function () {
    $member = Member::factory()->create();
    $token = Password::createToken($member);

    $this->get('/reset-password/'.$token.'?email='.urlencode($member->email))->assertOk();

    $this->post('/reset-password', [
        'token' => $token,
        'email' => $member->email,
        'password' => 'a-new-password',
        'password_confirmation' => 'a-new-password',
    ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(url('/login'))
        ->assertSessionHas('status', inLocale('en', 'passwords.reset'));
});

// ─── Refusals on Reset password ─────────────────────────────────────────────

it('refuses each bad reset in the page’s language', function (string $locale) {
    $member = Member::factory()->create();
    $token = Password::createToken($member);

    inLanguage($locale, function () use ($locale, $member, $token) {
        $reset = fn (array $fields) => $this->post(route('password.store'), [
            'token' => $token,
            'email' => $member->email,
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
            ...$fields,
        ]);

        $reset(['password' => '', 'password_confirmation' => ''])
            ->assertSessionHasErrors(['password' => inLocale($locale, 'auth.set_password.errors.required')]);

        $reset(['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors(['password' => inLocale($locale, 'auth.set_password.errors.min', ['min' => 8])]);

        $reset(['password_confirmation' => 'something-else'])
            ->assertSessionHasErrors(['password' => inLocale($locale, 'auth.set_password.errors.confirmed')]);

        $reset(['email' => ''])
            ->assertSessionHasErrors(['email' => inLocale($locale, 'auth.errors.email_required')]);

        $reset(['email' => 'not-an-email'])
            ->assertSessionHasErrors(['email' => inLocale($locale, 'auth.errors.email_invalid')]);

        $reset(['token' => 'a-token-that-expired'])
            ->assertSessionHasErrors(['email' => inLocale($locale, 'passwords.token')]);

        $reset(['email' => 'nobody@example.com'])
            ->assertSessionHasErrors(['email' => inLocale($locale, 'passwords.user')]);
    });

    expect(Hash::check('a-new-password', $member->fresh()->password))->toBeFalse();
})->with(['en', 'fr']);
