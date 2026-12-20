<?php

use App\Models\Member;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;

/*
 * Every v2 password (Set password, reset, Account settings) needs at least 8 characters, has no
 * composition rules, and is refused when it appears in a known breach list (ADR-0035 §7, #1207).
 * The breach service is faked over HTTP in TestCase.
 */

function breachFirstTimer(): Member
{
    $member = Member::factory()->firstSignIn()->create(['membership_number' => 'R0012345']);
    test()->post(route('login'), ['email' => $member->email, 'password' => '2345']);

    return $member;
}

it('refuses a breached password on Set password', function () {
    $this->breachedPasswords('password123');
    breachFirstTimer();

    $this->from(route('set-password'))
        ->put(route('set-password.update'), ['password' => 'password123', 'password_confirmation' => 'password123'])
        ->assertRedirect(route('set-password'))
        ->assertSessionHasErrors(['password' => 'This password has appeared in a data breach. Choose a different one.']);

    $this->get(route('dashboard'))->assertRedirect(route('set-password'));
});

it('refuses a breached password on reset', function () {
    Notification::fake();
    $this->breachedPasswords('password123');
    $member = Member::factory()->create();

    $this->post(route('password.email'), ['email' => $member->email]);

    Notification::assertSentTo($member, ResetPassword::class, function (ResetPassword $notification) use ($member) {
        $this->post(route('password.store'), [
            'token' => $notification->token,
            'email' => $member->email,
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertSessionHasErrors(['password' => 'This password has appeared in a data breach. Choose a different one.']);

        expect(Hash::check('password123', $member->fresh()->password))->toBeFalse();

        return true;
    });
});

it('refuses a breached password on Account settings', function () {
    $this->breachedPasswords('password123');
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->from(route('settings.password'))
        ->put(route('settings.password.update'), [
            'current_password' => 'password',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
        ->assertSessionHasErrors(['password' => 'This password has appeared in a data breach. Choose a different one.']);

    expect(Hash::check('password123', $member->fresh()->password))->toBeFalse();
});

it('refuses a breached password in French', function () {
    $this->breachedPasswords('password123');
    breachFirstTimer();

    $this->withLocaleRoutes('fr', function () {
        $this->from('/fr/definir-mot-de-passe')
            ->put('/fr/definir-mot-de-passe', ['password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertSessionHasErrors(['password' => 'Ce mot de passe figure dans une fuite de données. Choisissez-en un autre.']);
    });
});

it('accepts a fresh 8-character password with no special characters', function () {
    $this->breachedPasswords('password123');
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->put(route('settings.password.update'), [
            'current_password' => 'password',
            'password' => 'kestrels',
            'password_confirmation' => 'kestrels',
        ])
        ->assertSessionHasNoErrors();

    expect(Hash::check('kestrels', $member->fresh()->password))->toBeTrue();
    Http::assertSent(fn ($request) => str_starts_with($request->url(), 'https://api.pwnedpasswords.com/range/'));
});

it('lets the password through when the breach lookup fails', function () {
    $this->breachedPasswords('password123');
    $this->failBreachLookup();
    $member = Member::factory()->create();

    $this->actingAs($member)
        ->put(route('settings.password.update'), [
            'current_password' => 'password',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])
        ->assertSessionHasNoErrors();

    expect(Hash::check('password123', $member->fresh()->password))->toBeTrue();
});
