<?php

use App\Enums\Category;
use App\Models\Member;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Notification;

/*
 * The First sign-in lock (#1180, ADR-0035 §7): after 10 wrong tries the First sign-in stops working
 * for that Member, from any network, until they use "Forgot password". No time-out, no unlock.
 */

function lockableMember(): Member
{
    return Member::factory()->firstSignIn()->create(['membership_number' => 'R0012345']);
}

/**
 * Post a sign-in from its own network, so the 5-per-email-and-IP throttle never steps in.
 */
function signInFrom(int $network, Member $member, string $password)
{
    return test()->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$network}"])
        ->post(route('login'), ['email' => $member->email, 'password' => $password]);
}

function wrongTries(Member $member, int $tries, int $firstNetwork = 1): void
{
    foreach (range($firstNetwork, $firstNetwork + $tries - 1) as $network) {
        signInFrom($network, $member, '9999');
    }
}

it('stops the First sign-in after 10 wrong tries, from any network', function () {
    $member = lockableMember();

    wrongTries($member, 10);

    signInFrom(50, $member, '2345')->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
});

it('still lets the right characters in after 9 wrong tries', function () {
    $member = lockableMember();

    wrongTries($member, 9);

    signInFrom(50, $member, '2345');

    $this->assertAuthenticatedAs($member);
});

it('starts the count again after a right First sign-in', function () {
    $member = lockableMember();

    wrongTries($member, 9);
    signInFrom(50, $member, '2345');
    $this->post(route('logout'));

    wrongTries($member, 9, firstNetwork: 100);
    signInFrom(150, $member, '2345');

    $this->assertAuthenticatedAs($member);
});

it('clears the lock and the count with a completed password reset', function () {
    Notification::fake();
    $member = lockableMember();
    wrongTries($member, 10);

    $this->post(route('password.email'), ['email' => $member->email]);
    Notification::assertSentTo($member, ResetPassword::class, function (ResetPassword $notification) use ($member) {
        $this->post(route('password.store'), [
            'token' => $notification->token,
            'email' => $member->email,
            'password' => 'a-new-password',
            'password_confirmation' => 'a-new-password',
        ])->assertSessionHasNoErrors();

        return true;
    });

    // Once reset, the Member has a password and never meets the challenge again, so no request can
    // show the cleared lock: the stored row is the result.
    expect($member->fresh())
        ->first_sign_in_failures->toBe(0)
        ->first_sign_in_locked_at->toBeNull();

    signInFrom(50, $member, 'a-new-password');
    $this->assertAuthenticatedAs($member);
});

it('keeps the 5-per-email-and-network throttle in front, and a throttled try is not counted', function () {
    $member = lockableMember();

    foreach (range(1, 5) as $try) {
        signInFrom(1, $member, '9999');
    }

    foreach (range(1, 5) as $try) {
        signInFrom(1, $member, '2345')->assertSessionHasErrors(['email']);
        expect(session('errors')->first('email'))->toStartWith('Too many login attempts.');
    }

    $this->assertGuest();

    wrongTries($member, 4, firstNetwork: 100);
    signInFrom(150, $member, '2345');

    $this->assertAuthenticatedAs($member);
});

it('shows the same message for every failure', function (string $failure) {
    $locked = lockableMember();
    wrongTries($locked, 10);

    $response = match ($failure) {
        'unknown email' => signInFrom(50, Member::factory()->make(), '2345'),
        'wrong password' => signInFrom(50, Member::factory()->create(), 'not-the-password'),
        'wrong characters' => signInFrom(50, lockableMember(), '9999'),
        'locked First sign-in' => signInFrom(50, $locked, '2345'),
        'cannot sign in' => signInFrom(50, Member::factory()->firstSignIn()->create([
            'membership_number' => 'R0012345',
            'category' => Category::Resigned,
        ]), '2345'),
    };

    $response->assertSessionHasErrors(['email' => __('auth.failed')]);
    $this->assertGuest();
})->with(['unknown email', 'wrong password', 'wrong characters', 'locked First sign-in', 'cannot sign in']);
