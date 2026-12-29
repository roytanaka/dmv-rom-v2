<?php

use App\Enums\MembershipStatus;
use App\Models\FlashMessage;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Personas\PersonaCatalogue;
use App\Support\Flags\Rollout;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * Reading Flash Messages (#1162, spec #1158, ADR-0043 §5): the Member's live, unhidden messages
 * ride the first page of a visit (a sign-in or a Remember me restore) as the `flashMessages`
 * shared prop, and Don't show again / Undo record the Member's hidden row. Asserted at the HTTP
 * seam: shared props and what is stored.
 */

beforeEach(function () {
    Feature::for(Rollout::SCOPE)->activate('communications', ['everyone' => true]);
    // 14:00 in Toronto on 18 December 2026.
    Date::setTestNow('2026-12-18 19:00:00');
});

/** Sign in through the login form, as a Member does. */
function flashSignIn(Member $member): void
{
    test()->post('/login', ['email' => $member->email, 'password' => 'password'])->assertRedirect();
}

/** The ids in the `flashMessages` prop of the Dashboard. */
function flashShownIds(): array
{
    $ids = [];

    test()->get('/dashboard')->assertOk()->assertInertia(function (Assert $page) use (&$ids) {
        $ids = collect($page->toArray()['props']['flashMessages'] ?? [])->pluck('id')->all();
    });

    return $ids;
}

it('shares the live messages on the first page after a sign-in, and not on the next', function () {
    $member = Member::factory()->create();
    $message = FlashMessage::factory()->create(['body' => '<p>Holiday shifts are posted.</p>']);

    flashSignIn($member);

    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->has('flashMessages', 1)
        ->where('flashMessages.0.id', $message->id)
        ->where('flashMessages.0.body', '<p>Holiday shifts are posted.</p>')
        ->where('flashMessages.0.from', $message->author->fullName()));

    expect(flashShownIds())->toBe([]);
});

it('shares them on the first page of a visit restored from Remember me', function () {
    $member = Member::factory()->create();
    $member->forceFill(['remember_token' => 'remembered-token'])->save();
    $message = FlashMessage::factory()->create();
    $recaller = $member->id.'|remembered-token|'.$member->getAuthPassword();

    $this->withCookie(Auth::guard('web')->getRecallerName(), $recaller)->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('flashMessages.0.id', $message->id));

    expect(flashShownIds())->toBe([]);
});

it('shares nothing while impersonating, and leaves the visit for after', function () {
    $operator = Member::factory()->create();
    $operator->forceFill(['support_operator' => true])->save();
    $chair = Member::factory()->create(['email' => PersonaCatalogue::CHAIR_EMAIL]);
    $message = FlashMessage::factory()->create();

    flashSignIn($operator);
    $this->post(route('impersonation.start'), ['email' => $chair->email]);
    $this->assertAuthenticatedAs($chair);
    expect(flashShownIds())->toBe([]);

    $this->delete(route('impersonation.stop'));
    $this->assertAuthenticatedAs($operator);
    expect(flashShownIds())->toBe([$message->id]);
});

it('shows a Group message only to that Group’s readers', function () {
    $group = Group::factory()->create();
    $reader = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $reader->id]);
    $departed = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $departed->id, 'status' => MembershipStatus::Resigned]);
    $outsider = Member::factory()->create();
    $message = FlashMessage::factory()->forGroup($group)->create();

    flashSignIn($reader);
    expect(flashShownIds())->toBe([$message->id]);

    foreach ([$departed, $outsider] as $member) {
        auth()->logout();
        flashSignIn($member);
        expect(flashShownIds())->toBe([]);
    }
});

it('never shows an ended, expired or hidden message', function () {
    $member = Member::factory()->create();
    FlashMessage::factory()->ended()->create();
    FlashMessage::factory()->expired()->create();
    FlashMessage::factory()->create()->hiddenBy()->attach($member->id, ['created_at' => now()]);
    $live = FlashMessage::factory()->create();

    flashSignIn($member);

    expect(flashShownIds())->toBe([$live->id]);
});

it('shows a message ending today', function () {
    $member = Member::factory()->create();
    $message = FlashMessage::factory()->create(['ends_on' => '2026-12-18']);

    flashSignIn($member);

    expect(flashShownIds())->toBe([$message->id]);
});

it('records Don’t show again and takes it back with Undo', function () {
    $member = Member::factory()->create();
    $message = FlashMessage::factory()->create();

    $this->actingAs($member)->post(route('flash-messages.hide', $message))->assertRedirect();
    expect($message->hiddenBy()->pluck('members.id')->all())->toBe([$member->id]);

    // Pressing it twice keeps one row.
    $this->post(route('flash-messages.hide', $message))->assertRedirect();
    expect($message->hiddenBy()->count())->toBe(1);

    $this->delete(route('flash-messages.unhide', $message))->assertRedirect();
    expect($message->hiddenBy()->count())->toBe(0);
});

it('keeps a hidden message hidden on later visits', function () {
    $member = Member::factory()->create();
    $message = FlashMessage::factory()->create();

    flashSignIn($member);
    expect(flashShownIds())->toBe([$message->id]);
    $this->post(route('flash-messages.hide', $message));

    auth()->logout();
    flashSignIn($member);
    expect(flashShownIds())->toBe([]);
});

it('shows a message again on the next visit after Close', function () {
    $member = Member::factory()->create();
    $message = FlashMessage::factory()->create();

    flashSignIn($member);
    expect(flashShownIds())->toBe([$message->id]);

    auth()->logout();
    flashSignIn($member);
    expect(flashShownIds())->toBe([$message->id]);
});

it('refuses to hide a Group message the Member does not read', function () {
    $member = Member::factory()->create();
    $message = FlashMessage::factory()->forGroup(Group::factory()->create())->create();

    $this->actingAs($member)->post(route('flash-messages.hide', $message))->assertForbidden();

    expect($message->hiddenBy()->count())->toBe(0);
});

it('shares nothing and refuses hiding with the flag off', function () {
    Feature::for(Rollout::SCOPE)->activate('communications', ['everyone' => false]);
    $member = Member::factory()->create();
    $message = FlashMessage::factory()->create();

    flashSignIn($member);
    expect(flashShownIds())->toBe([]);

    $this->post(route('flash-messages.hide', $message))->assertNotFound();
});

it('shares nothing when there are no messages', function () {
    flashSignIn(Member::factory()->create());

    expect(flashShownIds())->toBe([]);
});

it('signs an imported message with no author as the DMV', function (string $locale, string $dashboard) {
    $member = Member::factory()->create();
    $message = FlashMessage::factory()->create(['author_id' => null]);

    flashSignIn($member);

    $this->withLocaleRoutes($locale, fn () => $this->get($dashboard)->assertInertia(fn (Assert $page) => $page
        ->where('locale', $locale)
        ->where('flashMessages.0.id', $message->id)
        ->where('flashMessages.0.from', 'DMV')));
})->with([['en', '/dashboard'], ['fr', '/fr/tableau-de-bord']]);
