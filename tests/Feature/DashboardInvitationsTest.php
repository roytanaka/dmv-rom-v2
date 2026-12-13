<?php

use App\Enums\InvitationState;
use App\Enums\Reply;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\Member;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Dashboard's Invitations panel (#1027, spec #814): the Invitations where the signed-in
 * Member is a Guest with No reply and the Invitation is taking replies, soonest first.
 * Read-only here; Accept and Decline come with #1028. Checks the Dashboard's Inertia props.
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
