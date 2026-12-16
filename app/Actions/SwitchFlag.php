<?php

namespace App\Actions;

use App\Enums\FlagScope;
use App\Enums\FlagSwitchChannel;
use App\Models\FlagSwitch;
use App\Models\Group;
use App\Models\Member;
use App\Support\Flags\Flags;
use App\Support\Flags\FlagTarget;
use App\Support\Flags\Rollout;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Laravel\Pennant\Feature;

/**
 * The one code path for switching a Feature flag (ADR-0042 §11). The `flags:switch` command
 * and the MCP tool both call it, so the two can't drift. The {@see FlagTarget} says whom for:
 * everyone (off for everyone also clears the named Members and Groups), the Members with
 * these emails, or the Members of the Groups with these names (#1087). Each switch writes one
 * switch-log row in the same transaction.
 *
 * Refuses an unknown flag, an email that is no Member's, or a Group name that is no Group's
 * (or more than one), with a message fit to show the caller. Callers authorize first.
 */
class SwitchFlag
{
    /**
     * @throws InvalidArgumentException
     */
    public function handle(string $flag, bool $on, FlagTarget $target, string $actor, FlagSwitchChannel $channel): FlagSwitch
    {
        if (! Flags::exists($flag)) {
            throw new InvalidArgumentException("No flag named \"{$flag}\".");
        }

        $before = Rollout::of($flag);
        $after = match ($target->scope) {
            FlagScope::Everyone => $before->forEveryone($on),
            FlagScope::Members => $before->forMembers($this->memberIds($target->names), $on),
            FlagScope::Groups => $before->forGroups($this->groupIds($target->names), $on),
        };

        $switch = DB::transaction(function () use ($flag, $on, $target, $actor, $channel, $before, $after) {
            Feature::for(Rollout::SCOPE)->activate($flag, $after->toArray());

            return FlagSwitch::create([
                'flag' => $flag,
                'scope' => $target->scope->value,
                'emails' => $target->emails(),
                'groups' => $target->groupNames(),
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
