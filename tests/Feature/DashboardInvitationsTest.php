<?php

use App\Enums\InvitationState;
use App\Enums\Reply;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\Member;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Dashboard's Invitations panel (#1027, spec #814): the Invitations where the signed-in
 * Member is a Guest with No reply and the Invitation is taking replies, soonest first.
 * Accept and Decline reply in place through the Invitation Reply endpoint (#1028, ADR-0034
 * §9, §10) and return to the Dashboard. Checks the Dashboard's Inertia props and the database.
 */

/**
 * An Invitation the Member is a Guest on, with the given state and Reply.
 *
 * @param  array<string, mixed>  $attributes
 */
function dashboardInvitationFor(Member $member, array $attributes = [], InvitationState $state = InvitationState::Open, Reply $reply = Reply::NoReply): Invitation
{
    $invitation = Invitation::factory()->create($attributes);
    $invitation->state = $state;
    $invitation->save();

    $guest = Guest::factory()->create(['invitation_id' => $invitation->id, 'member_id' => $member->id]);
    $guest->reply = $reply;
    $guest->save();

    return $invitation;
}

test('a waiting Guest sees the Invitation with its name, date, times, Host and Options flag', function () {
    $member = Member::factory()->create();
    $host = Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Lovelace']);
    $invitation = dashboardInvitationFor($member, [
        'host_id' => $host->id,
        'name' => 'Curators lunch',
        'date' => '2027-06-10',
        'start_time' => '11:30',
        'end_time' => '13:00',
    ]);
    $invitation->options()->create(['name' => 'Lunch']);
    $this->travelTo('2027-06-01 12:00:00');

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->has('invitations', 1)
            ->where('invitations.0', [
                'id' => $invitation->id,
                'name' => 'Curators lunch',
                'date' => '2027-06-10',
                'start_time' => '11:30',
                'end_time' => '13:00',
                'host' => $host->fullName(),
                'has_options' => true,
            ]));
});

test('an Invitation without Options says so', function () {
    $member = Member::factory()->create();
    dashboardInvitationFor($member);

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('invitations.0.has_options', false));
});

test('a Guest who already replied does not see the Invitation', function (Reply $reply) {
    $member = Member::factory()->create();
    dashboardInvitationFor($member, reply: $reply);

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
})->with([Reply::Accepted, Reply::Declined]);

test('a Draft is left out', function () {
    $member = Member::factory()->create();
    dashboardInvitationFor($member, state: InvitationState::Draft);

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
});

test('a Closed Invitation is left out, but one on today\'s date still shows', function () {
    $member = Member::factory()->create();
    dashboardInvitationFor($member, ['date' => '2027-05-31', 'name' => 'Yesterday']);
    dashboardInvitationFor($member, ['date' => '2027-06-01', 'name' => 'Today']);
    $this->travelTo('2027-06-01 12:00:00');

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('invitations', 1)
            ->where('invitations.0.name', 'Today'));
});

test('another Member\'s Invitations are left out', function () {
    $member = Member::factory()->create();
    dashboardInvitationFor(Member::factory()->create());

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
});

test('the soonest Invitation comes first', function () {
    $member = Member::factory()->create();
    dashboardInvitationFor($member, ['date' => '2027-07-01', 'name' => 'July']);
    dashboardInvitationFor($member, ['date' => '2027-06-10', 'start_time' => '14:00', 'end_time' => '15:00', 'name' => 'June afternoon']);
    dashboardInvitationFor($member, ['date' => '2027-06-10', 'start_time' => '09:00', 'end_time' => '10:00', 'name' => 'June morning']);
    $this->travelTo('2027-06-01 12:00:00');

    $this->actingAs($member)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->has('invitations', 3)
            ->where('invitations.0.name', 'June morning')
            ->where('invitations.1.name', 'June afternoon')
            ->where('invitations.2.name', 'July'));
});

test('a Member with nothing waiting gets an empty list', function () {
    $this->actingAs(Member::factory()->create())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
});

// --- Accept and Decline in place (#1028) ---------------------------------------

/**
 * A Reply sent from the Dashboard's Invitations panel.
 *
 * @param  array<string, mixed>  $data
 */
function replyFromDashboard(Member $member, Invitation $invitation, array $data): TestResponse
{
    return test()->actingAs($member)
        ->from(route('dashboard'))
        ->put(route('invitations.reply', ['invitation' => $invitation->id]), ['from' => 'dashboard', ...$data]);
}

test('accepting from the Dashboard records the Reply, returns to the Dashboard and leaves the panel', function () {
    $member = Member::factory()->create();
    $invitation = dashboardInvitationFor($member);

    replyFromDashboard($member, $invitation, ['reply' => 'accepted'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard'));

    expect($invitation->guestFor($member)->reply)->toBe(Reply::Accepted);
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
});

test('declining from the Dashboard records the Reply, returns to the Dashboard and leaves the panel', function () {
    $member = Member::factory()->create();
    $invitation = dashboardInvitationFor($member);

    replyFromDashboard($member, $invitation, ['reply' => 'declined'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard'));

    expect($invitation->guestFor($member)->reply)->toBe(Reply::Declined);
    $this->get('/dashboard')->assertInertia(fn (Assert $page) => $page->has('invitations', 0));
});

test('a full Invitation refuses the Accept from the Dashboard with the Invitation page\'s message', function () {
    $member = Member::factory()->create();
    $invitation = dashboardInvitationFor($member, ['guest_limit' => 1]);
    Guest::factory()->create(['invitation_id' => $invitation->id, 'reply' => Reply::Accepted]);

    replyFromDashboard($member, $invitation, ['reply' => 'accepted'])
        ->assertRedirect(route('dashboard'))
        ->assertSessionHasErrors(['reply' => __('invitations.show.full')]);

    expect($invitation->guestFor($member)->reply)->toBe(Reply::NoReply);
});

test('an Invitation with Options can be declined in place from the Dashboard', function () {
    $member = Member::factory()->create();
    $invitation = dashboardInvitationFor($member);
    $invitation->options()->create(['name' => 'Lunch']);

    replyFromDashboard($member, $invitation, ['reply' => 'declined'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard'));

    expect($invitation->guestFor($member)->reply)->toBe(Reply::Declined);
});

test('a Reply without the Dashboard flag still returns to the Invitation page', function () {
    $member = Member::factory()->create();
    $invitation = dashboardInvitationFor($member);

    $this->actingAs($member)
        ->put(route('invitations.reply', ['invitation' => $invitation->id]), ['reply' => 'accepted'])
        ->assertRedirect(route('invitations.show', ['invitation' => $invitation->id]));
});

test('the return flag takes only the Dashboard, never another place', function (string $from) {
    $member = Member::factory()->create();
    $invitation = dashboardInvitationFor($member);

    replyFromDashboard($member, $invitation, ['reply' => 'accepted', 'from' => $from])
        ->assertSessionHasErrors('from');

    expect($invitation->guestFor($member)->reply)->toBe(Reply::NoReply);
})->with(['https://example.com', '/members', 'invitations']);
