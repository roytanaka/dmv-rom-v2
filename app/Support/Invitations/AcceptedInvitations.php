<?php

namespace App\Support\Invitations;

use App\Enums\InvitationState;
use App\Enums\Reply;
use App\Models\Invitation;
use App\Models\Member;
use App\Support\OrgTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The Invitations a Member has accepted (spec #898, ticket #1046): they are a Guest with an
 * Accepted Reply and the Invitation is Open, so a Closed one (Open, date passed) stays and a
 * Draft never shows. Dates and times are wall clock at the museum, so the window is a span of
 * museum dates. Soonest first, with the Host and this Member's Guest row and chosen Options
 * eager-loaded. {@see WaitingInvitations} answers the No reply side.
 */
final class AcceptedInvitations
{
    /**
     * The accepted Invitations dated in [$from, $until), past or not. The bounds are read as
     * dates on the museum's clock.
     *
     * @return Collection<int, Invitation>
     */
    public static function between(Member $member, CarbonImmutable $from, CarbonImmutable $until): Collection
    {
        return self::query($member)
            ->whereDate('date', '>=', OrgTime::toLocal($from)->toDateString())
            ->whereDate('date', '<', OrgTime::toLocal($until)->toDateString())
            ->with(['host', 'guests' => fn ($guests) => $guests
                ->where('member_id', $member->id)
                ->with(['options' => fn ($options) => $options->orderBy('options.id')])])
            ->get();
    }

    /**
     * Whether any accepted Invitation is still to start.
     */
    public static function hasUpcoming(Member $member): bool
    {
        return self::query($member)
            ->whereDate('date', '>=', OrgTime::today()->toDateString())
            ->get()
            ->contains(fn (Invitation $invitation) => $invitation->startsAt()->isFuture());
    }

    /** @return Builder<Invitation> */
    private static function query(Member $member): Builder
    {
        return Invitation::query()
            ->where('state', InvitationState::Open)
            ->whereHas('guests', fn ($query) => $query
                ->where('member_id', $member->id)
                ->where('reply', Reply::Accepted))
            ->orderBy('date')
            ->orderBy('start_time')
            ->orderBy('id');
    }
}
