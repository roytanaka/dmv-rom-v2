<?php

use App\Models\Member;
use App\Models\SignIn;
use Illuminate\Support\Facades\Auth;

/*
 * The First sign-in (#1177, ADR-0035 §7): a Member who has never chosen a v2 password signs in on
 * the normal form with their email and the last 4 characters of their Membership number.
 */

function firstSignInMember(?string $membershipNumber = 'R0012345'): Member
{
    return Member::factory()->firstSignIn()->create(['membership_number' => $membershipNumber]);
}

it('signs a Member with no password in with the last 4 characters of their Membership number', function () {
    $member = firstSignInMember('R0012345');

    $this->post(route('login'), ['email' => $member->email, 'password' => '2345']);

    $this->assertAuthenticatedAs($member);
});

it('takes the 4 characters in any letter case', function (string $typed) {
    $member = firstSignInMember('R00123AB');

    $this->post(route('login'), ['email' => $member->email, 'password' => $typed]);

    $this->assertAuthenticatedAs($member);
})->with(['23AB', '23ab', '23aB']);

it('ignores spaces around the Membership number', function () {
    $member = firstSignInMember('  R0012345  ');

    $this->post(route('login'), ['email' => $member->email, 'password' => '2345']);

    $this->assertAuthenticatedAs($member);
});

it('fails wrong characters like a wrong password', function (string $typed) {
    $member = firstSignInMember('R0012345');

    $this->post(route('login'), ['email' => $member->email, 'password' => $typed])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
})->with(['wrong 4' => '9999', 'last 3' => '345', 'last 5' => '12345', 'whole number' => 'R0012345', 'padded' => ' 2345']);

it('cannot be used without a Membership number of at least 4 characters', function (?string $number, string $typed) {
    $member = firstSignInMember($number);

    $this->post(route('login'), ['email' => $member->email, 'password' => $typed])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
})->with([
    'no number' => [null, 'abcd'],
    'blank number' => ['    ', 'abcd'],
    'short number' => ['R12', 'R12'],
    'short number padded' => ['  R12  ', ' R12'],
]);

it('fails the 4 characters of a Member who has a password', function () {
    $member = Member::factory()->create(['membership_number' => 'R0012345']);

    $this->post(route('login'), ['email' => $member->email, 'password' => '2345'])
        ->assertSessionHasErrors(['email' => __('auth.failed')]);

    $this->assertGuest();
});

it('ignores Remember me', function () {
    $member = firstSignInMember('R0012345');

    $response = $this->post(route('login'), ['email' => $member->email, 'password' => '2345', 'remember' => true]);

    $this->assertAuthenticatedAs($member);
    $response->assertCookieMissing(Auth::guard('web')->getRecallerName());
});

it('writes a Sign-in log row', function () {
    $member = firstSignInMember('R0012345');

    $this->post(route('login'), ['email' => $member->email, 'password' => '2345']);

    expect(SignIn::where('member_id', $member->id)->count())->toBe(1);
});
