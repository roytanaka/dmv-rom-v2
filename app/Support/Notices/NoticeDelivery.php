<?php

namespace App\Support\Notices;

use App\Enums\DeliveryKind;
use App\Enums\DeliveryState;
use App\Models\Delivery;
use App\Models\Member;
use App\Support\Mail\BetaMailSwitch;

/**
 * The one place a Notice {@see Delivery} is written (#1281). Every Notice writer hands its row here,
 * so the Beta mail-off switch is checked once for all of them: while {@see BetaMailSwitch} is on,
 * nothing is written (ADR-0035 §6, ADR-0038 Beta: every Notice is off during Beta). Nothing is
 * queued and held either, so turning the switch off at Cutover sends nothing from Beta.
 *
 * The caller still decides who gets a Notice and checks the no-email flag.
 */
class NoticeDelivery
{
    /**
     * Queue one Notice to a Member's address.
     *
     * @param  array<string, mixed>  $payload  the Notice payload, `notice` discriminator included
     */
    public static function toMember(Member $member, array $payload): void
    {
        self::write($member->getKey(), $member->email, $payload);
    }

    /**
     * Queue one Notice to an address that is no Member (a Group copy address or an external
     * address of the Renewal settings). The row names its locale in the payload, as the Drain reads
     * a Member row's locale from the Member.
     *
     * @param  array<string, mixed>  $payload  the Notice payload, `notice` discriminator included
     */
    public static function toAddress(string $email, array $payload, ?string $locale = null): void
    {
        self::write(null, $email, [...$payload, 'locale' => $locale ?? config('app.locale')]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private static function write(?int $memberId, ?string $email, array $payload): void
    {
        if (BetaMailSwitch::on()) {
            return;
        }

        Delivery::create([
            'kind' => DeliveryKind::Notice,
            'member_id' => $memberId,
            'email' => $email,
            'payload' => $payload,
            'state' => DeliveryState::Pending,
            'next_attempt_at' => now(),
        ]);
    }
}
