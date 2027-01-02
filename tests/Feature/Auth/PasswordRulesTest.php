<?php

use App\Models\Member;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Every v2 password (Set password, reset, Account settings) needs at least 8 characters and
 * nothing else: no composition rules and no breach-list check (ADR-0035 §7, #1277).
 */

beforeEach(fn () => Http::fake());

function rulesFirstTimer(): Member
{
    $member = Member::factory()->firstSignIn()->create(['membership_number' => 'R0012345']);
    test()->post(route('login'), ['email' => $member->email, 'password' => '2345']);

    return $member;
}

/**
 * Ask for a reset link and post the new password with its token.
 */
function resetPasswordTo(Member $member, string $password): TestResponse
{
    Notification::fake();
    test()->post(route('password.email'), ['email' => $member->email]);

    $token = null;
    Notification::assertSentTo($member, ResetPassword::class, function (ResetPassword $notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    return test()->post(route('password.store'), [
        'token' => $token,
        'email' => $member->email,
        'password' => $password,
        'password_confirmation' => $password,
    ]);
}

/**
 * Post the Account settings password form in English or French, from the page itself.
 *
 * @param  array<string, string>  $fields
 */
function changePasswordIn(string $locale, array $fields): TestResponse
{
    $url = $locale === 'fr' ? '/fr/parametres/mot-de-passe' : '/settings/password';
    $response = null;

    test()->withLocaleRoutes($locale, function () use ($url, $fields, &$response) {
        $response = test()->from($url)->put($url, $fields);
    });

    return $response;
}

it('accepts a commonly used password on Set password, without asking a breach service', function () {
    $member = rulesFirstTimer();

    $this->put(route('set-password.update'), ['password' => 'password123', 'password_confirmation' => 'password123'])
        ->assertSessionHasNoErrors();

    expect(Hash::check('password123', $member->fresh()->password))->toBeTrue();
    Http::assertNothingSent();
});

it('accepts a commonly used password on reset, without asking a breach service', function () {
    $member = Member::factory()->create();

    resetPasswordTo($member, 'password123')->assertSessionHasNoErrors();

    expect(Hash::check('password123', $member->fresh()->password))->toBeTrue();
    Http::assertNothingSent();
});

it('accepts a commonly used password on Account settings, without asking a breach service', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->put(route('settings.password.update'), [
            'current_password' => 'password',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
        ->assertSessionHasNoErrors();

    expect(Hash::check('password123', $member->fresh()->password))->toBeTrue();
    Http::assertNothingSent();
});

it('accepts a password of exactly 8 characters with no special characters', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->put(route('settings.password.update'), [
            'current_password' => 'password',
            'password' => 'kestrels',
            'password_confirmation' => 'kestrels',
        ])
        ->assertSessionHasNoErrors();

    expect(Hash::check('kestrels', $member->fresh()->password))->toBeTrue();
});

it('refuses a password shorter than 8 characters on reset', function () {
    $member = Member::factory()->create();

    resetPasswordTo($member, 'kestrel')
        ->assertSessionHasErrors(['password' => 'The password field must be at least 8 characters.']);

    expect(Hash::check('kestrel', $member->fresh()->password))->toBeFalse();
});

it('refuses a password shorter than 8 characters on Account settings', function () {
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->from(route('settings.password'))
        ->put(route('settings.password.update'), [
            'current_password' => 'password',
            'password' => 'kestrel',
            'password_confirmation' => 'kestrel',
        ])
        ->assertSessionHasErrors(['password' => 'Your password must be at least 8 characters.']);

    expect(Hash::check('kestrel', $member->fresh()->password))->toBeFalse();
});

it('refuses a password shorter than 8 characters on the French Account settings', function () {
    $member = Member::factory()->create();

    $this->actingAs($member);
    $this->withLocaleRoutes('fr', function () {
        $this->from('/fr/parametres/mot-de-passe')
            ->put('/fr/parametres/mot-de-passe', [
                'current_password' => 'password',
                'password' => 'kestrel',
                'password_confirmation' => 'kestrel',
            ])
            ->assertSessionHasErrors(['password' => 'Votre mot de passe doit comporter au moins 8 caractères.']);
    });

    expect(Hash::check('kestrel', $member->fresh()->password))->toBeFalse();
});

it('gives the reset page the minimum length for the hint', function () {
    $this->get(route('password.reset', ['token' => 'a-token', 'email' => 'someone@example.test']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('auth/ResetPassword')
            ->where('passwordMin', 8));
});

it('gives the Account settings page the minimum length for the hint', function () {
    $this->actingAs(Member::factory()->create())
        ->get(route('settings.password'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/Password')
            ->where('passwordMin', 8));
});

it('asks for a new password in the page\'s language on Account settings', function (string $locale, string $message) {
    $this->actingAs(Member::factory()->create());

    changePasswordIn($locale, [
        'current_password' => 'password',
        'password' => '',
        'password_confirmation' => '',
    ])->assertSessionHasErrors(['password' => $message]);
})->with([
    'English' => ['en', 'Enter a new password.'],
    'French' => ['fr', 'Entrez un nouveau mot de passe.'],
]);

it('says the two new passwords don’t match in the page\'s language on Account settings', function (string $locale, string $message) {
    $member = Member::factory()->create();
    $this->actingAs($member);

    changePasswordIn($locale, [
        'current_password' => 'password',
        'password' => 'kestrels',
        'password_confirmation' => 'falcons1',
    ])->assertSessionHasErrors(['password' => $message]);

    expect(Hash::check('kestrels', $member->fresh()->password))->toBeFalse();
})->with([
    'English' => ['en', 'The two passwords don’t match.'],
    'French' => ['fr', 'Les deux mots de passe ne correspondent pas.'],
]);

it('asks for the current password in the page\'s language on Account settings', function (string $locale, string $message) {
    $member = Member::factory()->create();
    $this->actingAs($member);

    changePasswordIn($locale, [
        'current_password' => '',
        'password' => 'kestrels',
        'password_confirmation' => 'kestrels',
    ])->assertSessionHasErrors(['current_password' => $message]);

    expect(Hash::check('kestrels', $member->fresh()->password))->toBeFalse();
})->with([
    'English' => ['en', 'Enter your current password.'],
    'French' => ['fr', 'Entrez votre mot de passe actuel.'],
]);

it('refuses a wrong current password in the page\'s language on Account settings', function (string $locale, string $message) {
    $member = Member::factory()->create();
    $this->actingAs($member);

    changePasswordIn($locale, [
        'current_password' => 'not-my-password',
        'password' => 'kestrels',
        'password_confirmation' => 'kestrels',
    ])->assertSessionHasErrors(['current_password' => $message]);

    expect(Hash::check('kestrels', $member->fresh()->password))->toBeFalse();
})->with([
    'English' => ['en', 'Your current password is incorrect.'],
    'French' => ['fr', 'Votre mot de passe actuel est incorrect.'],
]);
