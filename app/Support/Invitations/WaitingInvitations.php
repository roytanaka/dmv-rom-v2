<?php

namespace App\Support\Invitations;

use App\Enums\Reply;
use App\Models\Invitation;
use App\Models\Member;
use Illuminate\Support\Collection;

/**
 * The Invitations waiting for a Member's reply (spec #814, ticket #1027): they are a Guest with
 * No reply and the Invitation is taking replies, so Drafts and Closed ones stay out. Soonest
 * first, Host eager-loaded, and `options_exists` set so a caller knows whether accepting needs a
 * choice of Options.
 */
final class WaitingInvitations
{
    /**
     * @return Collection<int, Invitation>
     */
    public static function for(Member $member): Collection
    {
        return Invitation::query()
            ->takingReplies()
            ->whereHas('guests', fn ($query) => $query
                ->where('member_id', $member->id)
                ->where('reply', Reply::NoReply))
            ->with('host')
            ->withExists('options')
            ->orderBy('date')
            ->orderBy('start_time')
            ->orderBy('id')
            ->get();
    }
}
