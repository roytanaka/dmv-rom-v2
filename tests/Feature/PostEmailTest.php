<?php

use App\Enums\BroadcastKind;
use App\Enums\DeliveryKind;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Mail\BroadcastMail;
use App\Mail\BroadcastSenderCopy;
use App\Models\Broadcast;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\Post;
use Illuminate\Support\Facades\Mail;

/*
 * "Also email it" (ADR-0040, spec #980, ticket #983). Creating a Post with the box ticked also
 * sends a normal Broadcast through the existing pipeline to the matching Audience: All Members
 * for an All Members Post, the Group's Whole Group for a Group Post. The Broadcast links to its
 * Post, the mail links to the Post page, and editing never sends. Prior art: BroadcastSendTest
 * for the send path, InvitationDrainTest for the Drain. Uses NewsTest's global helpers.
 */

$content = ['title' => 'Gallery closed Monday', 'body' => '<p>The gallery is closed on Monday.</p>'];

it('sends an All Members Post as one Broadcast to All Members, linked to the Post', function () use ($content) {
    Mail::fake();
    $president = Member::factory()->superTier()->create();
    $reader = Member::factory()->create();

    $this->actingAs($president)
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members', 'email' => true])
        ->assertSessionHasNoErrors()->assertRedirect();

    $post = Post::sole();
    $broadcast = Broadcast::sole();

    expect($broadcast->post_id)->toBe($post->id)
        ->and($broadcast->kind)->toBe(BroadcastKind::Broadcast)
        ->and($broadcast->sender_id)->toBe($president->id)
        ->and($broadcast->group_id)->toBeNull()
        ->and($broadcast->audience_key)->toBe('all_members')
        ->and($broadcast->subject)->toBe('Gallery closed Monday')
        ->and($broadcast->body)->toBe('<p>The gallery is closed on Monday.</p>');

    expect($broadcast->deliveries()->where('kind', DeliveryKind::Broadcast)->where('member_id', $reader->id)->exists())->toBeTrue()
        ->and($broadcast->deliveries()->where('kind', DeliveryKind::SenderCopy)->sole()->member_id)->toBe($president->id);

    Mail::assertNothingSent();
});

/** A Member in the Group with the given standing and roles. */
function postEmailMemberOf(Group $group, array $roles = [], MembershipStatus $status = MembershipStatus::Full): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id, 'status' => $status]);

    foreach ($roles as $role) {
        GroupMemberRole::factory()->role($role)->create(['group_member_id' => $membership->id]);
    }

    return $member->fresh();
}

it('sends a Group Post to the Group\'s Whole Group, skipping the no-email flagged', function () use ($content) {
    Mail::fake();
    $docents = Group::factory()->create(['name' => 'Docents']);
    $secretary = postEmailMemberOf($docents, [Role::Secretary]);
    $member = postEmailMemberOf($docents);
    $flagged = postEmailMemberOf($docents);
    $flagged->forceFill(['no_email' => true])->save();
    $outsider = Member::factory()->create();

    $this->actingAs($secretary)
        ->post(route('posts.store'), [...$content, 'audience' => 'group', 'group_id' => $docents->id, 'email' => true])
        ->assertSessionHasNoErrors()->assertRedirect();

    $broadcast = Broadcast::sole();
    $recipients = $broadcast->deliveries()->where('kind', DeliveryKind::Broadcast)->pluck('member_id')->sort()->values()->all();

    expect($broadcast->post_id)->toBe(Post::sole()->id)
        ->and($broadcast->group_id)->toBe($docents->id)
        ->and($broadcast->audience_key)->toBe('whole_group')
        ->and($recipients)->toBe(collect([$secretary->id, $member->id])->sort()->values()->all())
        ->and($recipients)->not->toContain($flagged->id)
        ->and($recipients)->not->toContain($outsider->id);
});

it('sends nothing when the box is not ticked', function () use ($content) {
    $president = Member::factory()->superTier()->create();

    $this->actingAs($president)
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $this->actingAs($president)
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members', 'email' => false])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(Post::count())->toBe(2)
        ->and(Broadcast::count())->toBe(0);
});

it('mails the Post from its author: title as subject, the body, and a link to the Post page in the reader\'s language', function (string $locale, string $link, string $label) use ($content) {
    Mail::fake();
    $author = Member::factory()->superTier()->create(['first_name' => 'Ada', 'last_name' => 'Author']);
    $reader = Member::factory()->create(['locale' => $locale]);

    $this->actingAs($author)
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members', 'email' => true])
        ->assertSessionHasNoErrors();
    $post = Post::sole();

    $this->artisan('mail:drain')->assertSuccessful();

    Mail::assertSent(BroadcastMail::class, function (BroadcastMail $mail) use ($reader, $author, $post, $link, $label): bool {
        if (! $mail->hasTo($reader->email)) {
            return false;
        }

        $mail->assertSeeInHtml('<p>The gallery is closed on Monday.</p>', false);
        $mail->assertSeeInHtml($link.$post->id, false);
        $mail->assertSeeInHtml($label);

        return $mail->hasReplyTo($author->email, 'Ada Author')
            && $mail->hasSubject('Gallery closed Monday');
    });
})->with([
    'English' => ['en', '/news/', 'Read it on News'],
    'French' => ['fr', '/fr/nouvelles/', 'La lire dans les Nouvelles'],
]);

it('gives the author a sender copy with the same link once the queue drains', function () use ($content) {
    Mail::fake();
    $author = Member::factory()->superTier()->create();

    $this->actingAs($author)
        ->post(route('posts.store'), [...$content, 'audience' => 'all_members', 'email' => true])
        ->assertSessionHasNoErrors();
    $post = Post::sole();

    // The author is in All Members too, so the first pass sends the recipient copies and the
    // second the sender copy, held until every sibling is terminal.
    $this->artisan('mail:drain')->assertSuccessful();
    $this->artisan('mail:drain')->assertSuccessful();

    Mail::assertSent(BroadcastSenderCopy::class, function (BroadcastSenderCopy $mail) use ($author, $post): bool {
        $mail->assertSeeInHtml('/news/'.$post->id, false);

        return $mail->hasTo($author->email);
    });
});

it('never sends on an edit, even with the box ticked', function () use ($content) {
    $president = Member::factory()->superTier()->create();
    $post = Post::factory()->create(['author_id' => $president->id]);

    $this->actingAs($president)
        ->patch(route('posts.update', $post), [...$content, 'email' => true])
        ->assertSessionHasNoErrors()->assertRedirect();

    expect(Broadcast::count())->toBe(0)
        ->and($post->fresh()->title)->toBe('Gallery closed Monday');
});
