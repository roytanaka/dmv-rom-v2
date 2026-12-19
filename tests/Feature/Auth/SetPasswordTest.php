<?php

use App\Http\Controllers\ImpersonationController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Set password (#1177, ADR-0035 §7): a Member signed in with the First sign-in is held on Set
 * password until they save a password; then the 4 characters stop working.
 */

function signInFirstTime(Member $member): void
{
    test()->post(route('login'), ['email' => $member->email, 'password' => '2345']);
}

it('sends a Member signed in with the 4 characters to Set password', function () {
    $member = Member::factory()->firstSignIn()->create(['first_name' => 'Margaret', 'membership_number' => 'R0012345']);

    $this->post(route('login'), ['email' => $member->email, 'password' => '2345'])
        ->assertRedirect(route('dashboard', absolute: false));

    $this->get(route('dashboard'))->assertRedirect(route('set-password'));

    $this->get(route('set-password'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/SetPassword')
            ->where('firstName', 'Margaret')
            ->where('passwordMin', 8));
});

function firstTimer(array $attributes = []): Member
{
    return Member::factory()->firstSignIn()->create(['membership_number' => 'R0012345', ...$attributes]);
}

it('sends every page to Set password, Inertia visits included', function () {
    signInFirstTime(firstTimer());

    $this->get(route('calendar'))->assertRedirect(route('set-password'));
    $this->get(route('settings.profile'))->assertRedirect(route('set-password'));

    $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(HandleInertiaRequests::class)->version(request())])
        ->get(route('calendar'))
        ->assertStatus(302)
        ->assertRedirect(route('set-password'));

    // A write answers 303, so Inertia follows it with a GET.
    $this->withHeaders(['X-Inertia' => 'true'])
        ->patch(route('settings.profile.update'), ['first_name' => 'X'])
        ->assertStatus(303)
        ->assertRedirect(route('set-password'));
});

it('leaves sign-out open', function () {
    signInFirstTime(firstTimer());

    $this->post(route('logout'))->assertRedirect('/');

    $this->assertGuest();
});

it('offers the French twin in the language switch and serves it in French', function () {
    $member = firstTimer(['first_name' => 'Margaret']);
    signInFirstTime($member);

    $this->get(route('set-password'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('localeSwitcher.options.1.code', 'fr')
            ->where('localeSwitcher.options.1.url', url('/fr/definir-mot-de-passe')));

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/tableau-de-bord')->assertRedirect(url('/fr/definir-mot-de-passe'));

        $this->get('/fr/definir-mot-de-passe')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('auth/SetPassword')
                ->where('locale', 'fr'));
    });
});

it('saves the password, regenerates the session and goes to the Dashboard', function () {
    $member = firstTimer();
    signInFirstTime($member);
    $sessionId = session()->getId();

    // Send the session cookie back, as a browser would, so the session carries over to the save.
    $this->withCookie(session()->getName(), $sessionId)
        ->put(route('set-password.update'), ['password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard'));

    expect(session()->getId())->not->toBe($sessionId);
    $this->get(route('dashboard'))->assertOk();
    $this->get(route('set-password'))->assertRedirect(route('dashboard'));
});

it('stops the 4 characters working once a password is saved', function () {
    $member = firstTimer();
    signInFirstTime($member);
    $this->put(route('set-password.update'), ['password' => 'a-new-password', 'password_confirmation' => 'a-new-password']);
    $this->post(route('logout'));

    $this->post(route('login'), ['email' => $member->email, 'password' => '2345'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();

    $this->post(route('login'), ['email' => $member->email, 'password' => 'a-new-password']);
    $this->assertAuthenticatedAs($member);
});

it('clears the First sign-in wrong-try count and lock when the password is saved', function () {
    $member = firstTimer();
    signInFirstTime($member);

    // Wrong tries can still come in from elsewhere while the Member is on Set password (#1180).
    $member->forceFill(['first_sign_in_failures' => Member::FIRST_SIGN_IN_TRIES, 'first_sign_in_locked_at' => now()])->save();
    $this->actingAs($member->fresh());

    $this->put(route('set-password.update'), ['password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
        ->assertSessionHasNoErrors();

    $member->refresh();
    expect($member->first_sign_in_failures)->toBe(0)
        ->and($member->first_sign_in_locked_at)->toBeNull();
});

it('shows a mismatch and the rules', function (array $input, string $message) {
    signInFirstTime(firstTimer());

    $this->from(route('set-password'))
        ->put(route('set-password.update'), $input)
        ->assertRedirect(route('set-password'))
        ->assertSessionHasErrors(['password' => $message]);

    $this->get(route('dashboard'))->assertRedirect(route('set-password'));
})->with([
    'mismatch' => [['password' => 'a-new-password', 'password_confirmation' => 'another-one'], 'The two passwords don’t match.'],
    'too short' => [['password' => 'short', 'password_confirmation' => 'short'], 'Your password must be at least 8 characters.'],
    'empty' => [['password' => '', 'password_confirmation' => ''], 'Enter a new password.'],
]);

it('shows the errors in French on the French page', function () {
    signInFirstTime(firstTimer());

    $this->withLocaleRoutes('fr', function () {
        $this->from('/fr/definir-mot-de-passe')
            ->put('/fr/definir-mot-de-passe', ['password' => 'short', 'password_confirmation' => 'other'])
            ->assertSessionHasErrors(['password' => 'Les deux mots de passe ne correspondent pas.']);

        $this->from('/fr/definir-mot-de-passe')
            ->put('/fr/definir-mot-de-passe', ['password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrors(['password' => 'Votre mot de passe doit comporter au moins 8 caractères.']);
    });
});

it('never changes the password of a Member who has one', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)->get(route('set-password'))->assertRedirect(route('dashboard'));
    $this->put(route('set-password.update'), ['password' => 'a-new-password', 'password_confirmation' => 'a-new-password'])
        ->assertRedirect(route('dashboard'));
    $this->post(route('logout'));

    $this->post(route('login'), ['email' => $member->email, 'password' => 'a-new-password']);
    $this->assertGuest();
});

it('leaves a support operator impersonating a Member with no password alone', function () {
    $operator = Member::factory()->operator()->create();

    $this->actingAs(firstTimer())
        ->withSession([ImpersonationController::OPERATOR_KEY => $operator->id])
        ->get(route('dashboard'))
        ->assertOk();
});
