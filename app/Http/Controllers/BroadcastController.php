<?php

namespace App\Http\Controllers;

use App\Enums\AudienceKey;
use App\Enums\BroadcastKind;
use App\Enums\ContextType;
use App\Enums\InvitationState;
use App\Http\Requests\SendBroadcastRequest;
use App\Models\Broadcast;
use App\Models\Delivery;
use App\Models\Member;
use App\Support\Audiences\AudienceContextFactory;
use App\Support\Audiences\AudienceResolver;
use App\Support\Mail\BroadcastAttachmentStorage;
use App\Support\Mail\BroadcastWriter;
use App\Support\Mail\HtmlSanitizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Broadcast send path (spec #479, ADR-0024 §4, §6) — the server side of the composer.
 * Nothing sends in the request: a send re-resolves its Audience from the Group model, applies
 * the picker's per-Member edits, drops the no-email flagged, sanitizes the body, holds the
 * attachments on the private disk, and writes the sent record plus one Broadcast
 * {@see Delivery} per recipient and one sender-copy Delivery. The every-minute
 * Drain empties the queue.
 *
 * It returns the queued count, whether the send is held on Beta (ADR-0043 §7: recorded, nothing
 * queued), and the names skipped for the no-email flag — the sender learns a
 * Member is unreachable only by trying to reach them (§9). A forbidden Audience is a 403 and an
 * out-of-bounds edit a 422, both raised inside {@see AudienceResolver::resolve()}.
 */
class BroadcastController extends Controller
{
    public function __construct(
        private readonly AudienceResolver $resolver,
        private readonly AudienceContextFactory $contexts,
        private readonly HtmlSanitizer $sanitizer,
        private readonly BroadcastAttachmentStorage $attachments,
        private readonly BroadcastWriter $writer,
    ) {}

    public function store(SendBroadcastRequest $request): JsonResponse
    {
        $actor = $request->user();
        $context = $this->contexts->fromRequest($request, 'context_subject');
        $key = AudienceKey::from($request->string('audience')->value());

        $resolved = $this->resolver->resolve(
            $actor,
            $context,
            $key,
            $request->filled('parameter') ? $request->string('parameter')->value() : null,
            $request->input('removed', []),
            $request->input('added', []),
        );

        $kind = match ($context->type) {
            ContextType::Member => BroadcastKind::DirectMessage,
            ContextType::Invitation => BroadcastKind::Invitation,
            default => BroadcastKind::Broadcast,
        };

        // A Direct message has one recipient and no silent-skip: where a Broadcast quietly drops a
        // flagged Member and reports them after the fact, a Direct message to one is refused outright
        // so nothing is written and the sender is told they cannot be reached (ADR-0024 §6, §9).
        if ($kind === BroadcastKind::DirectMessage && $resolved->recipients->isEmpty()) {
            throw ValidationException::withMessages([
                'audience' => __('broadcasts.direct.unreachable', ['name' => $context->subject->fullName()]),
            ]);
        }

        // A Draft's Send is the mail that opens it, and it goes once to every Guest (ADR-0034 §7).
        // Mail to Accepted Guests opens nothing, so it stays free.
        if ($kind === BroadcastKind::Invitation
            && $context->subject->state === InvitationState::Draft
            && ($key === AudienceKey::InvitationNoReply
                || ($key === AudienceKey::InvitationGuests && $request->input('removed', []) !== []))) {
            throw ValidationException::withMessages(['audience' => __('invitations.send.every_guest')]);
        }

        // A Draft opens only when a mail is written (ADR-0034 §7), so a send that reaches no
        // Guest changes nothing.
        if ($kind === BroadcastKind::Invitation && $resolved->recipients->isEmpty()) {
            throw ValidationException::withMessages(['audience' => __('invitations.send.unreachable')]);
        }

        $manifest = $this->attachments->store($this->uploadedFiles($request));

        $broadcast = DB::transaction(function () use ($actor, $context, $key, $kind, $resolved, $request, $manifest): Broadcast {
            $broadcast = $this->writer->write([
                'kind' => $kind,
                'group_id' => $context->owningGroup()?->getKey(),
                'invitation_id' => $kind === BroadcastKind::Invitation ? $context->subject->getKey() : null,
                'audience_key' => $key->value,
                'subject' => $request->string('subject')->value(),
                'body' => $this->sanitizer->sanitize($request->string('body')->value()),
                'attachments' => $manifest,
            ], $resolved, $actor);

            // Mailing Accepted Guests is the Host's door tool, and a Draft can hold Accepted
            // Replies, so that send opens nothing (#908).
            if ($kind === BroadcastKind::Invitation && $key !== AudienceKey::InvitationAccepted) {
                $context->subject->open();
            }

            return $broadcast;
        });

        return response()->json([
            'queued' => $broadcast->recipient_count,
            'held' => $this->writer->holds($kind),
            'skipped' => $resolved->skipped->map(fn (Member $member): string => $member->fullName())->values(),
        ]);
    }

    /**
     * The uploaded attachment files, as a plain list.
     *
     * @return list<UploadedFile>
     */
    private function uploadedFiles(SendBroadcastRequest $request): array
    {
        return array_values(array_filter(
            (array) $request->file('attachments', []),
            fn ($file): bool => $file instanceof UploadedFile,
        ));
    }
}
