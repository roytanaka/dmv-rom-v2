<?php

namespace App\Support\Mail;

use App\Enums\BroadcastKind;
use App\Enums\DeliveryKind;
use App\Enums\DeliveryState;
use App\Models\Applicant;
use App\Models\Broadcast;
use App\Models\Delivery;
use App\Models\Member;
use App\Support\Audiences\ResolvedAudience;

/**
 * Writes a Broadcast sent record and its queue (ADR-0024 §4, §6): the record, one Broadcast
 * {@see Delivery} per resolved recipient, and the one sender-copy Delivery. Nothing sends here;
 * the every-minute Drain empties the queue under the throttle. Shared by the composer's send
 * path and a Post's "Also email it" (#983, ADR-0040), so both write the same rows. The caller
 * resolves the Audience (the picker rule and the no-email skip) and wraps the call in its
 * transaction.
 *
 * On Beta every composer send is held (ADR-0043 §7, extending ADR-0035 §6): with the
 * {@see BetaMailSwitch} on, the record is written but no Delivery is queued, so the Drain sends
 * nothing for it. Invitation mail is not a composer send and delivers as before (spec #1158).
 */
class BroadcastWriter
{
    /**
     * @param  array<string, mixed>  $attributes  the record's own fields: kind, group, links, Audience key, subject, body, attachments
     */
    public function write(array $attributes, ResolvedAudience $resolved, Member $sender): Broadcast
    {
        $broadcast = Broadcast::create([
            ...$attributes,
            'sender_id' => $sender->getKey(),
            'audience_label' => $resolved->label,
            'edited' => $resolved->edited,
            'recipient_count' => $resolved->recipients->count(),
            'queued_at' => now(),
        ]);

        if ($this->holds($broadcast->kind)) {
            return $broadcast;
        }

        $this->writeRecipientDeliveries($broadcast, $resolved);
        $this->writeSenderCopy($broadcast, $sender);

        return $broadcast;
    }

    /**
     * Whether a send of this kind is held on Beta: every composer send while the switch is on,
     * never an Invitation.
     */
    public function holds(BroadcastKind $kind): bool
    {
        return $kind !== BroadcastKind::Invitation && BetaMailSwitch::on();
    }

    /**
     * One Broadcast Delivery per recipient, snapshotting the address at write time. An address
     * that fails validation here is a permanent failure written failed at once (ADR-0024 §4), so
     * the row still exists to be named in the sender's copy but is never handed to the transport.
     * An Applicant (#929) is no Member: its row carries no Member, and the payload names it for
     * the sender's copy and takes the sender's language for the Drain.
     */
    private function writeRecipientDeliveries(Broadcast $broadcast, ResolvedAudience $resolved): void
    {
        foreach ($resolved->recipients as $recipient) {
            $valid = filter_var($recipient->email, FILTER_VALIDATE_EMAIL) !== false;
            $applicant = $recipient instanceof Applicant;

            $broadcast->deliveries()->create([
                'kind' => $broadcast->kind->deliveryKind(),
                'member_id' => $applicant ? null : $recipient->getKey(),
                'payload' => $applicant ? ['name' => $recipient->fullName(), 'locale' => app()->getLocale()] : null,
                // An imported Applicant or Member may have no address: the row is written failed.
                'email' => $recipient->email ?? '',
                'state' => $valid ? DeliveryState::Pending : DeliveryState::Failed,
                'attempts' => $valid ? 0 : 1,
                'next_attempt_at' => now(),
                'failed_at' => $valid ? null : now(),
                'last_error' => $valid ? null : __('validation.email', ['attribute' => 'email']),
            ]);
        }
    }

    /**
     * The one sender-copy Delivery — the done signal, sent last, only once every sibling is
     * terminal (ADR-0024 §4). It is a peer row on the same Broadcast, its own kind.
     */
    private function writeSenderCopy(Broadcast $broadcast, Member $sender): void
    {
        $broadcast->deliveries()->create([
            'kind' => DeliveryKind::SenderCopy,
            'member_id' => $sender->getKey(),
            'email' => $sender->email,
            'state' => DeliveryState::Pending,
            'next_attempt_at' => now(),
        ]);
    }
}
