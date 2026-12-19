<?php

namespace App\Support\Communications;

use App\Enums\BroadcastKind;
use App\Enums\PostAudience;
use App\Models\Broadcast;
use App\Models\Member;
use App\Models\Post;
use App\Support\Audiences\AudienceContext;
use App\Support\Audiences\AudienceResolver;
use App\Support\Mail\BroadcastAttachmentStorage;
use App\Support\Mail\BroadcastWriter;
use App\Support\Posts\PostEmail;
use Illuminate\Support\Facades\DB;

/**
 * Sends one Communications › Post or email message (ADR-0043 §2) through the paths that already
 * exist: a Post is the News Post an All Members post makes; Post and email is that Post with its
 * email copy ({@see PostEmail}); email alone is the Directory composer's Broadcast to the
 * Audience ({@see BroadcastWriter}). The caller has validated the ticks and the Audience.
 */
final class CommunicationSender
{
    public function __construct(
        private readonly AudienceResolver $audiences,
        private readonly BroadcastWriter $broadcasts,
        private readonly BroadcastAttachmentStorage $attachments,
        private readonly PostEmail $postEmail,
    ) {}

    /**
     * @return array{posted: bool, emailed: bool, held: bool, queued: int}
     */
    public function send(Member $sender, Communication $message): array
    {
        $manifest = $message->email ? $this->attachments->store($message->attachments) : [];

        $broadcast = DB::transaction(function () use ($sender, $message, $manifest): ?Broadcast {
            if ($message->post) {
                $created = Post::create([
                    'author_id' => $sender->getKey(),
                    'audience' => PostAudience::AllMembers,
                    'group_id' => null,
                    'title' => $message->subject,
                    'body' => $message->body,
                ]);

                return $message->email ? $this->postEmail->send($created, $sender, $manifest) : null;
            }

            $context = AudienceContext::directory();

            return $this->broadcasts->write([
                'kind' => BroadcastKind::Broadcast,
                'group_id' => null,
                'audience_key' => $message->audience->value,
                'subject' => $message->subject,
                'body' => $message->body,
                'attachments' => $manifest,
            ], $this->audiences->resolve($sender, $context, $message->audience, $message->parameter), $sender);
        });

        return [
            'posted' => $message->post,
            'emailed' => $message->email,
            'held' => $message->email && $this->broadcasts->holds(BroadcastKind::Broadcast),
            'queued' => $broadcast?->recipient_count ?? 0,
        ];
    }
}
