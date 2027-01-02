<?php

use App\Models\Broadcast;
use App\Models\Delivery;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\Member;
use App\Models\Post;
use Database\Seeders\OrgTreeSeeder;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia;

/*
 * Composer email is held on Beta (#1159, ADR-0043 §7, extending ADR-0035 §6). With the Beta mail
 * switch (`mail.daily_pass_off`) on, every composer send (a Directory Broadcast, a Direct message,
 * a Post's "Also email it") still writes its Broadcast record but queues no Delivery, so the Drain
 * has nothing to send, and the send answers `held` so the sent step does not claim a queue.
 * Invitation mail is held the same way (#1281, ADR-0035 §6). Every page shares the switch so a
 * composer can say email is off on Beta.
 * Prior art: BroadcastSendTest, DirectMessageTest, PostEmailTest, InvitationSendTest.
 */

beforeEach(function () {
    $this->seed(OrgTreeSeeder::class);
    $this->president = Member::factory()->superTier()->create();
    $this->recipient = Member::where('email', OrgTreeSeeder::SCHEDULER_EMAIL)->firstOrFail();
});

/** Sends a Directory Broadcast to All Members as the President. */
function sendDirectoryBroadcast(): void
{
    test()->actingAs(test()->president)
        ->postJson(route('broadcasts.store'), [
            'context' => 'directory',
            'audience' => 'all_members',
            'subject' => 'Annual meeting',
            'body' => '<p>See you there.</p>',
        ])
        ->assertOk();
}

/** Sends a Direct message to the Scheduler as the President. */
function sendDirectMessage(): void
{
    test()->actingAs(test()->president)
        ->postJson(route('broadcasts.store'), [
            'context' => 'member',
            'context_subject' => (string) test()->recipient->id,
            'audience' => 'one_member',
            'subject' => 'A quick question',
            'body' => '<p>Are you on the desk Saturday?</p>',
        ])
        ->assertOk();
}

/** Posts to All Members with "Also email it" ticked, as the President. */
function sendPostEmail(): void
{
    test()->actingAs(test()->president)
        ->post(route('posts.store'), [
            'title' => 'Gallery closed Monday',
            'body' => '<p>The gallery is closed on Monday.</p>',
            'audience' => 'all_members',
            'email' => true,
        ])
        ->assertSessionHasNoErrors()->assertRedirect();
}

$sends = [
    'a Directory Broadcast' => fn () => sendDirectoryBroadcast(),
    'a Direct message' => fn () => sendDirectMessage(),
    'a Post\'s "Also email it"' => fn () => sendPostEmail(),
];

it('writes the Broadcast record but queues no Delivery when the switch is on', function (Closure $send) {
    config(['mail.daily_pass_off' => true]);
    Mail::fake();

    $send();

    expect(Broadcast::count())->toBe(1)
        ->and(Delivery::count())->toBe(0);

    $this->artisan('mail:drain')->assertSuccessful();
    Mail::assertNothingSent();
})->with($sends);

it('queues Deliveries as before when the switch is off', function (Closure $send) {
    config(['mail.daily_pass_off' => false]);

    $send();

    expect(Broadcast::sole()->deliveries()->count())->toBeGreaterThan(1);
})->with($sends);

it('still writes the Post when its email copy is held', function () {
    config(['mail.daily_pass_off' => true]);

    sendPostEmail();

    expect(Post::count())->toBe(1)
        ->and(Broadcast::sole()->post_id)->toBe(Post::sole()->id);
});

it('shares the switch with every page so a composer can show the Beta note', function (bool $on) {
    config(['mail.daily_pass_off' => $on]);

    $this->actingAs($this->president)
        ->get(route('directory'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('composerEmailHeld', $on));
})->with([true, false]);

it('answers held for a composer send when the switch is on', function (bool $on) {
    config(['mail.daily_pass_off' => $on]);

    $this->actingAs($this->president)
        ->postJson(route('broadcasts.store'), [
            'context' => 'directory',
            'audience' => 'all_members',
            'subject' => 'Annual meeting',
            'body' => '<p>See you there.</p>',
        ])
        ->assertOk()
        ->assertJson(['held' => $on]);
})->with([true, false]);

it('holds Invitation mail the same way when the switch is on (#1281)', function (bool $on) {
    config(['mail.daily_pass_off' => $on]);
    $invitation = Invitation::factory()->create();
    Guest::factory()->create(['invitation_id' => $invitation->id, 'member_id' => $this->recipient->id]);

    $this->actingAs($invitation->host)
        ->postJson(route('broadcasts.store'), [
            'context' => 'invitation',
            'context_subject' => (string) $invitation->id,
            'audience' => 'invitation_guests',
            'subject' => 'You are invited',
            'body' => '<p>Join us.</p>',
        ])
        ->assertOk()
        ->assertJson(['held' => $on]);

    // The Guest and the Invitation are untouched; only the email is held.
    expect(Broadcast::sole()->deliveries()->count())->toBe($on ? 0 : 2)
        ->and($invitation->guests()->count())->toBe(1);
})->with(['on' => true, 'off' => false]);
