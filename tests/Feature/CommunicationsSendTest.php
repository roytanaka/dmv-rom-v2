<?php

use App\Enums\BroadcastKind;
use App\Enums\DeliveryKind;
use App\Enums\PostAudience;
use App\Enums\Role;
use App\Models\Broadcast;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\Post;
use App\Support\Flags\Rollout;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * Communications › Post or email (#1160, spec #1158, ADR-0043 §2): one message to an org-wide
 * Audience, as a Post on News (All Members only), a Broadcast, or both. Asserted at the HTTP
 * seam: the page's To options, the send's refusals, and the Posts and Broadcasts it writes.
 * Prior art: BroadcastSendTest, PostEmailTest, NewsFeedTest.
 */

beforeEach(function () {
    Feature::for(Rollout::SCOPE)->activate('communications', ['everyone' => true]);
    Mail::fake();
    Storage::fake('local');

    // An org-wide sender: the Chair of an active Group.
    $this->sender = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => Group::factory()->create()->id, 'member_id' => $this->sender->id]);
    GroupMemberRole::factory()->role(Role::Chair)->create(['group_member_id' => $membership->id]);

    $this->reader = Member::factory()->create();
});

/** A well-formed send: All Members, both ticks. */
function communicationsPayload(array $overrides = []): array
{
    return array_merge([
        'audience' => 'all_members',
        'news' => true,
        'email' => true,
        'subject' => 'Seasonal Celebration',
        'body' => '<p>RSVP by December 1.</p>',
    ], $overrides);
}

it('offers the org-wide Audiences the Directory composer offers, without the hand-pick', function () {
    $this->actingAs($this->sender)
        ->get('/officer/communications')
        ->assertInertia(fn (Assert $page) => $page
            ->where('audiences.0', ['key' => 'all_members', 'parameter' => null, 'label' => 'All members'])
            ->where('audiences', fn ($audiences) => ! collect($audiences)->contains('key', 'hand_picked')
                && collect($audiences)->contains('key', 'board_of_directors')
                && collect($audiences)->contains('key', 'all_members_on_leave')));
});

it('posts to News only: one All Members Post and no Broadcast', function () {
    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload(['email' => false]))
        ->assertSessionHasNoErrors()->assertRedirect();

    $post = Post::sole();
    expect($post->audience)->toBe(PostAudience::AllMembers)
        ->and($post->group_id)->toBeNull()
        ->and($post->author_id)->toBe($this->sender->id)
        ->and($post->title)->toBe('Seasonal Celebration')
        ->and($post->body)->toBe('<p>RSVP by December 1.</p>')
        ->and(Broadcast::count())->toBe(0);

    $this->actingAs($this->reader)->get('/news')
        ->assertInertia(fn (Assert $page) => $page->where('posts.0.title', 'Seasonal Celebration'));
});

it('emails only: one Broadcast to the Audience and no Post', function () {
    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload(['news' => false, 'audience' => 'all_members_on_leave']))
        ->assertSessionHasNoErrors()->assertRedirect();

    $broadcast = Broadcast::sole();
    expect(Post::count())->toBe(0)
        ->and($broadcast->kind)->toBe(BroadcastKind::Broadcast)
        ->and($broadcast->sender_id)->toBe($this->sender->id)
        ->and($broadcast->group_id)->toBeNull()
        ->and($broadcast->post_id)->toBeNull()
        ->and($broadcast->audience_key)->toBe('all_members_on_leave')
        ->and($broadcast->subject)->toBe('Seasonal Celebration')
        ->and($broadcast->deliveries()->where('kind', DeliveryKind::Broadcast)->where('member_id', $this->reader->id)->exists())->toBeTrue()
        ->and($broadcast->deliveries()->where('kind', DeliveryKind::SenderCopy)->sole()->member_id)->toBe($this->sender->id);

    Mail::assertNothingSent();
});

it('posts and emails: one Post and one Broadcast linked to it', function () {
    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload())
        ->assertSessionHasNoErrors()->assertRedirect();

    $post = Post::sole();
    $broadcast = Broadcast::sole();
    expect($broadcast->post_id)->toBe($post->id)
        ->and($broadcast->audience_key)->toBe('all_members')
        ->and($broadcast->deliveries()->where('member_id', $this->reader->id)->exists())->toBeTrue();
});

it('sends a parameterised Audience', function () {
    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload(['news' => false, 'audience' => 'one_category', 'parameter' => 'active']))
        ->assertSessionHasNoErrors();

    expect(Broadcast::sole()->audience_key)->toBe('one_category');
});

it('carries the attachments on the email', function () {
    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload([
            'attachments' => [
                UploadedFile::fake()->create('form.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->create('flyer.pdf', 100, 'application/pdf'),
                UploadedFile::fake()->create('map.pdf', 100, 'application/pdf'),
            ],
        ]))
        ->assertSessionHasNoErrors();

    expect(Broadcast::sole()->attachments)->toHaveCount(3);
});

it('refuses a send with neither tick', function () {
    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload(['news' => false, 'email' => false]))
        ->assertSessionHasErrors('news');

    expect(Post::count() + Broadcast::count())->toBe(0);
});

it('refuses Post to News for an Audience other than All Members', function () {
    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload(['audience' => 'board_of_directors']))
        ->assertSessionHasErrors('news');

    expect(Post::count() + Broadcast::count())->toBe(0);
});

it('refuses attachments when Email is not ticked', function () {
    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload([
            'email' => false,
            'attachments' => [UploadedFile::fake()->create('form.pdf', 100, 'application/pdf')],
        ]))
        ->assertSessionHasErrors('attachments');

    expect(Post::count())->toBe(0);
});

it('refuses attachments over 10 MB together', function () {
    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload([
            'attachments' => [
                UploadedFile::fake()->create('a.pdf', 6 * 1024, 'application/pdf'),
                UploadedFile::fake()->create('b.pdf', 6 * 1024, 'application/pdf'),
            ],
        ]))
        ->assertSessionHasErrors(['attachments' => 'Attachments may total 10 MB at most.']);

    expect(Broadcast::count())->toBe(0);
});

it('refuses an Audience the page does not offer', function (string $audience) {
    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload(['news' => false, 'audience' => $audience]))
        ->assertSessionHasErrors('audience');

    expect(Broadcast::count())->toBe(0);
})->with(['hand_picked', 'whole_group', 'no_such_audience']);

it('refuses a send from a Member who may not enter Communications', function () {
    $secretary = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => Group::factory()->create()->id, 'member_id' => $secretary->id]);
    GroupMemberRole::factory()->role(Role::Secretary)->create(['group_member_id' => $membership->id]);

    $this->actingAs($secretary)
        ->post(route('communications.store'), communicationsPayload())
        ->assertForbidden();

    expect(Post::count() + Broadcast::count())->toBe(0);
});

it('answers 404 to a send while the flag is off', function () {
    Feature::for(Rollout::SCOPE)->activate('communications', ['everyone' => false]);
    Feature::flushCache();

    $this->actingAs($this->sender)
        ->post(route('communications.store'), communicationsPayload())
        ->assertNotFound();
});

it('tells the sender what was sent', function () {
    $this->actingAs($this->sender)
        ->from('/officer/communications')
        ->post(route('communications.store'), communicationsPayload())
        ->assertRedirect('/officer/communications');

    $this->get('/officer/communications')
        ->assertInertia(fn (Assert $page) => $page
            ->where('sent.posted', true)
            ->where('sent.emailed', true)
            ->where('sent.queued', 2));
});

it('holds the email on Beta: the Post and the Broadcast record, no Delivery', function () {
    config(['mail.daily_pass_off' => true]);

    $this->actingAs($this->sender)
        ->from('/officer/communications')
        ->post(route('communications.store'), communicationsPayload())
        ->assertSessionHasNoErrors();

    expect(Post::count())->toBe(1)
        ->and(Broadcast::sole()->deliveries()->count())->toBe(0);

    $this->get('/officer/communications')
        ->assertInertia(fn (Assert $page) => $page->where('sent.held', true)->where('composerEmailHeld', true));
});
