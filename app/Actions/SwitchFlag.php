<?php

namespace App\Actions;

use App\Enums\FlagSwitchChannel;
use App\Models\FlagSwitch;
use App\Models\Member;
use App\Support\Flags\Flags;
use App\Support\Flags\Rollout;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Laravel\Pennant\Feature;

/**
 * The one code path for switching a Feature flag (ADR-0042 §11). The `flags:switch` command
 * and the MCP tool both call it, so the two can't drift. With no emails it switches the flag
 * for everyone (off for everyone also clears the named Members); with emails, for those
 * Members only. Each switch writes one switch-log row in the same transaction.
 *
 * Refuses an unknown flag or an email that is no Member's, with a message fit to show the
 * caller. Callers authorize first.
 */
class SwitchFlag
{
    /**
     * @param  list<string>  $emails
     *
     * @throws InvalidArgumentException
     */
    public function handle(string $flag, bool $on, array $emails, string $actor, FlagSwitchChannel $channel): FlagSwitch
    {
        if (! Flags::exists($flag)) {
            throw new InvalidArgumentException("No flag named \"{$flag}\".");
        }

        $ids = $this->memberIds($emails);
        $before = Rollout::of($flag);
        $after = $emails === [] ? $before->forEveryone($on) : $before->forMembers($ids, $on);

        $switch = DB::transaction(function () use ($flag, $on, $emails, $actor, $channel, $before, $after) {
            Feature::for(Rollout::SCOPE)->activate($flag, $after->toArray());

            return FlagSwitch::create([
                'flag' => $flag,
                'scope' => $emails === [] ? 'everyone' : 'members',
                'emails' => $emails === [] ? null : $emails,
                'on' => $on,
                'before' => $before->toArray(),
                'after' => $after->toArray(),
                'actor' => $actor,
                'channel' => $channel,
            ]);
        });

        // Members' answers are cached for the request; drop them so the switch shows at once.
        Feature::flushCache();

        return $switch;
    }

    /**
     * @param  list<string>  $emails
     * @return list<int>
     */
    private function memberIds(array $emails): array
    {
        $members = Member::whereIn('email', $emails)->get(['id', 'email']);
        $found = $members->pluck('email')->map(fn (string $email) => mb_strtolower($email));
        $unknown = array_filter($emails, fn (string $email) => ! $found->contains(mb_strtolower($email)));

        if ($unknown !== []) {
            throw new InvalidArgumentException('No Member with email '.implode(', ', array_map(fn ($e) => "\"{$e}\"", $unknown)).'.');
        }

        return $members->pluck('id')->all();
    }
}
