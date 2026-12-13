<?php

use App\Models\Member;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/*
 * Staging keeps people signed in across a redeploy (#1022). Every staging deploy runs
 * `migrate:fresh --seed`, which gives every Member a new remember_token. The deploy saves
 * the tokens by email in the feedback database first and puts them back after, so a
 * "Remember me" cookie still works. A token only goes back to the Member with the same email.
 */

beforeEach(function () {
    $this->migrateFeedbackDatabase();
});

/** Run a token command as the staging deploy does; HTTP requests stay in testing (CSRF off). */
function keepSignInRunOnStaging(string $command): void
{
    app()->detectEnvironment(fn () => 'staging');
    test()->artisan($command)->assertSuccessful()->run();
    app()->detectEnvironment(fn () => 'testing');
}

function keepSignInRecallerName(): string
{
    return Auth::guard('web')->getRecallerName();
}

/** Sign in with Remember me ticked and return the plain recaller cookie value. */
function keepSignInRemembered(Member $member): string
{
    return test()->post('/login', [
        'email' => $member->email,
        'password' => 'password',
        'remember' => true,
    ])->getCookie(keepSignInRecallerName())->getValue();
}

/** Drop the server session and the guard's cached user, as closing the browser would. */
function keepSignInCloseBrowser(): void
{
    test()->flushSession();
    Auth::forgetGuards();
}

it('keeps a Remember me sign-in across a reseed', function () {
    $member = Member::factory()->create(['email' => 'tester@dmv.test']);
    $recaller = keepSignInRemembered($member);
    keepSignInCloseBrowser();

    keepSignInRunOnStaging('remember-tokens:save');
    // The reseed rebuilds the Member under the same id, with a fresh token and a fresh hash
    // of the same password (the remember cookie also checks the hash).
    $member->forceFill(['remember_token' => 'reseeded-token', 'password' => Hash::make('password')])->save();
    keepSignInRunOnStaging('remember-tokens:restore');

    $this->withCookie(keepSignInRecallerName(), $recaller)
        ->get(route('dashboard'))
        ->assertOk();
    $this->assertAuthenticatedAs($member);
});

it('signs nobody in when the reseed gives that email a different id', function () {
    $member = Member::factory()->create(['email' => 'tester@dmv.test']);
    $oldId = $member->id;
    $recaller = keepSignInRemembered($member);
    keepSignInCloseBrowser();

    keepSignInRunOnStaging('remember-tokens:save');
    // The reseed puts someone else at the old id and the tester at a new one.
    $member->delete();
    $someoneElse = Member::factory()->create(['email' => 'someone-else@dmv.test']);
    $someoneElse->forceFill(['id' => $oldId])->save();
    $tester = Member::factory()->create(['email' => 'tester@dmv.test']);
    keepSignInRunOnStaging('remember-tokens:restore');

    expect($tester->id)->not->toBe($oldId);
    $this->withCookie(keepSignInRecallerName(), $recaller)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
    $this->assertGuest();
});

it('matches a saved token by email, ignoring case and spaces', function () {
    $member = Member::factory()->create(['email' => 'tester@dmv.test']);
    $member->forceFill(['remember_token' => 'saved-token'])->save();

    keepSignInRunOnStaging('remember-tokens:save');
    $member->forceFill(['email' => ' Tester@DMV.test ', 'remember_token' => 'reseeded-token'])->save();
    keepSignInRunOnStaging('remember-tokens:restore');

    expect($member->fresh()->remember_token)->toBe('saved-token');
});

it('keeps saved tokens when a reseed fails halfway and the next save finds no Members', function () {
    $member = Member::factory()->create(['email' => 'tester@dmv.test']);
    $member->forceFill(['remember_token' => 'saved-token'])->save();
    keepSignInRunOnStaging('remember-tokens:save');

    // The reseed failed after dropping the Members; the next deploy saves again first.
    $member->delete();
    keepSignInRunOnStaging('remember-tokens:save');
    $tester = Member::factory()->create(['email' => 'tester@dmv.test']);
    keepSignInRunOnStaging('remember-tokens:restore');

    expect($tester->fresh()->remember_token)->toBe('saved-token');
});

it('refuses to save or restore tokens in production', function (string $command) {
    $this->app->detectEnvironment(fn () => 'production');

    $this->artisan($command)->assertFailed();
})->with(['remember-tokens:save', 'remember-tokens:restore']);
