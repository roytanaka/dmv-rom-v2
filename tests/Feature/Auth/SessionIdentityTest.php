<?php

use App\Models\Member;
use App\Personas\PersonaCatalogue;
use Illuminate\Support\Facades\Auth;

/*
 * A session survives a staging reseed (#1022), but the reseed can put a different person
 * under the same Member id. The session remembers who signed in by email, and a request
 * whose Member no longer has that email is signed out, never resumed as someone else. The
 * same holds for the support operator behind an impersonation.
 */

/** A real next request loads the Member fresh; the test app caches it on the guard. */
function sessionIdentityNextRequest(): void
{
    Auth::forgetGuards();
}

function sessionIdentitySignIn(Member $member): void
{
    test()->post('/login', ['email' => $member->email, 'password' => 'password']);
}

it('keeps the same Member signed in', function () {
    $member = Member::factory()->create();
    sessionIdentitySignIn($member);

    $this->get(route('dashboard'))->assertOk();
    $this->assertAuthenticatedAs($member);
});

it('signs the session out when a different person now holds the Member id', function () {
    $member = Member::factory()->create(['email' => 'tester@dmv.test']);
    sessionIdentitySignIn($member);

    // The reseed puts someone else under the same id.
    $member->forceFill(['email' => 'someone-else@dmv.test'])->save();
    sessionIdentityNextRequest();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('leaves the new person\'s own Remember me token alone when it signs the old session out', function () {
    $member = Member::factory()->create(['email' => 'tester@dmv.test']);
    sessionIdentitySignIn($member);

    $member->forceFill(['email' => 'someone-else@dmv.test', 'remember_token' => 'their-own-token'])->save();
    sessionIdentityNextRequest();
    $this->get(route('dashboard'))->assertRedirect(route('login'));

    expect($member->fresh()->remember_token)->toBe('their-own-token');
});

it('keeps a Member signed in after they change their own email', function () {
    $member = Member::factory()->create();
    sessionIdentitySignIn($member);

    $this->patch('/settings/profile', [
        'first_name' => $member->first_name,
        'last_name' => $member->last_name,
        'email' => 'new-address@dmv.test',
        'current_password' => 'password',
    ])->assertSessionHasNoErrors();
    sessionIdentityNextRequest();

    $this->get(route('dashboard'))->assertOk();
    $this->assertAuthenticatedAs($member);
});

it('keeps an impersonating operator on the same Persona', function () {
    $operator = Member::factory()->create(['email' => 'operator@dmv.test']);
    $operator->forceFill(['support_operator' => true])->save();
    $persona = Member::factory()->create(['email' => PersonaCatalogue::emails()[1]]);
    sessionIdentitySignIn($operator);

    $this->post(route('impersonation.start'), ['email' => $persona->email]);

    $this->get(route('dashboard'))->assertOk();
    $this->assertAuthenticatedAs($persona);
});

it('signs the session out when the impersonated Persona is now someone else', function () {
    $operator = Member::factory()->create(['email' => 'operator@dmv.test']);
    $operator->forceFill(['support_operator' => true])->save();
    $persona = Member::factory()->create(['email' => PersonaCatalogue::emails()[1]]);
    sessionIdentitySignIn($operator);
    $this->post(route('impersonation.start'), ['email' => $persona->email]);

    $persona->forceFill(['email' => 'someone-else@dmv.test'])->save();
    sessionIdentityNextRequest();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('signs the session out when the operator behind an impersonation is now someone else', function () {
    $operator = Member::factory()->create(['email' => 'operator@dmv.test']);
    $operator->forceFill(['support_operator' => true])->save();
    $persona = Member::factory()->create(['email' => PersonaCatalogue::emails()[1]]);
    sessionIdentitySignIn($operator);
    $this->post(route('impersonation.start'), ['email' => $persona->email]);

    $operator->forceFill(['email' => 'someone-else@dmv.test'])->save();
    sessionIdentityNextRequest();

    $this->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});
