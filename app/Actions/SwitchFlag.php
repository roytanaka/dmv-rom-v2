<?php

namespace App\Actions;

use App\Enums\FlagSwitchChannel;
use App\Models\FlagSwitch;
use App\Models\Group;
use App\Models\Member;
use App\Support\Flags\Flags;
use App\Support\Flags\Rollout;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Laravel\Pennant\Feature;

/**
 * The one code path for switching a Feature flag (ADR-0042 §11). The `flags:switch` command
 * and the MCP tool both call it, so the two can't drift. With no emails and no Groups it
 * switches the flag for everyone (off for everyone also clears the named Members and Groups);
 * with emails, for those Members only; with Group names, for the Members of those Groups
 * (#1087). One switch names Members or Groups, not both. Each switch writes one switch-log
 * row in the same transaction.
 *
 * Refuses an unknown flag, an email that is no Member's, or a Group name that is no Group's
 * (or more than one), with a message fit to show the caller. Callers authorize first.
 */
class SwitchFlag
{
    /**
     * @param  list<string>  $emails
     * @param  list<string>  $groups  Group names
     *
     * @throws InvalidArgumentException
     */
    public function handle(string $flag, bool $on, array $emails, string $actor, FlagSwitchChannel $channel, array $groups = []): FlagSwitch
    {
        if (! Flags::exists($flag)) {
            throw new InvalidArgumentException("No flag named \"{$flag}\".");
        }

        if ($emails !== [] && $groups !== []) {
            throw new InvalidArgumentException('Switch for Members or for Groups, not both at once.');
        }

        $before = Rollout::of($flag);
        $after = match (true) {
            $emails !== [] => $before->forMembers($this->memberIds($emails), $on),
            $groups !== [] => $before->forGroups($this->groupIds($groups), $on),
            default => $before->forEveryone($on),
        };

        $switch = DB::transaction(function () use ($flag, $on, $emails, $groups, $actor, $channel, $before, $after) {
            Feature::for(Rollout::SCOPE)->activate($flag, $after->toArray());

            return FlagSwitch::create([
                'flag' => $flag,
                'scope' => match (true) {
                    $emails !== [] => 'members',
                    $groups !== [] => 'groups',
                    default => 'everyone',
                },
                'emails' => $emails === [] ? null : $emails,
                'groups' => $groups === [] ? null : $groups,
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

    /**
     * The ids of the Groups with these names. A name must match exactly one Group: Group
     * names are not unique, and a switch must not land on the wrong one.
     *
     * @param  list<string>  $names
     * @return list<int>
     */
    private function groupIds(array $names): array
    {
        $byName = Group::whereIn('name', $names)->get(['id', 'name'])
            ->groupBy(fn (Group $group) => mb_strtolower($group->name));

        $unknown = array_filter($names, fn (string $name) => ! $byName->has(mb_strtolower($name)));
        if ($unknown !== []) {
            throw new InvalidArgumentException('No Group named '.implode(', ', array_map(fn ($n) => "\"{$n}\"", $unknown)).'.');
        }

        $ambiguous = array_filter($names, fn (string $name) => $byName->get(mb_strtolower($name))->count() > 1);
        if ($ambiguous !== []) {
            throw new InvalidArgumentException('More than one Group is named '.implode(', ', array_map(fn ($n) => "\"{$n}\"", $ambiguous)).'.');
        }

        return $byName->map(fn ($groups) => $groups->sole()->id)->values()->all();
    }
}
