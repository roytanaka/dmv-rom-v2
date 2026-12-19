<?php

namespace App\Support\Posts;

use App\Enums\AudienceKey;
use App\Enums\BroadcastKind;
use App\Models\Broadcast;
use App\Models\Member;
use App\Models\Post;
use App\Support\Audiences\AudienceContext;
use App\Support\Audiences\AudienceResolver;
use App\Support\Mail\BroadcastAttachmentStorage;
use App\Support\Mail\BroadcastWriter;

/**
 * "Also email it" (#983, ADR-0040): a Post sent as a normal Broadcast from its author, through
 * the Broadcast pipeline: All Members for an All Members Post, the Group's Whole Group for a
 * Group Post, resolved under the picker rule and the no-email skip, then queued for the
 * throttled Drain with the sender's copy. The Broadcast links to the Post, and the mail links
 * to the Post page. Communications › Post or email (ADR-0043 §2) hands it the attachments the
 * sender added to the email; News has none.
 */
final class PostEmail
{
    public function __construct(
        private readonly AudienceResolver $audiences,
        private readonly BroadcastWriter $broadcasts,
    ) {}

    /**
     * @param  list<array{name: string, size: int, path: string}>  $attachments  held by {@see BroadcastAttachmentStorage}
     */
    public function send(Post $post, Member $author, array $attachments = []): Broadcast
    {
        $group = $post->group;

        [$context, $key] = $group === null
            ? [AudienceContext::directory(), AudienceKey::AllMembers]
            : [AudienceContext::group($group), AudienceKey::WholeGroup];

        return $this->broadcasts->write([
            'kind' => BroadcastKind::Broadcast,
            'group_id' => $group?->getKey(),
            'post_id' => $post->getKey(),
            'audience_key' => $key->value,
            'subject' => $post->title,
            'body' => $post->body,
            'attachments' => $attachments,
        ], $this->audiences->resolve($author, $context, $key), $author);
    }
}
