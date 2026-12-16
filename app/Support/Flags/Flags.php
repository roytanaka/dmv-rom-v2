<?php

namespace App\Support\Flags;

use App\Models\Group;
use App\Models\Member;
use Laravel\Pennant\Feature;

/**
 * The defined Feature flags (ADR-0042 §10): their names, which are on for a Member, and each
 * one's state for the list command and the Flag status page. Pennant discovers the flag classes
 * in `app/Features` at boot.
 */
final class Flags
{
    /** @return list<string> */
    public static function names(): array
    {
        $names = Feature::defined();
        sort($names);

        return $names;
    }

    public static function exists(string $name): bool
    {
        return in_array($name, self::names(), true);
    }

    /**
     * The names of the flags on for this Member, for the shared `flags` prop. None for a guest.
     *
     * @return list<string>
     */
    public static function activeFor(?Member $member): array
    {
        if ($member === null) {
            return [];
        }

        return array_values(array_filter(self::names(), fn (string $name) => Feature::for($member)->active($name)));
    }

    /**
     * Each flag's name, cleanup issue and Rollout, with the named Members as emails and the
     * chosen Groups as names.
     *
     * @return list<array{name: string, cleanupIssue: ?int, everyone: bool, members: list<string>, groups: list<string>}>
     */
    public static function states(): array
    {
        $classes = Feature::nameMap();

        return array_map(function (string $name) use ($classes) {
            $rollout = Rollout::of($name);

            return [
                'name' => $name,
                'cleanupIssue' => $classes[$name]::CLEANUP_ISSUE,
                'everyone' => $rollout->everyone,
                'members' => Member::whereIn('id', $rollout->members)->orderBy('email')->pluck('email')->all(),
                'groups' => Group::whereIn('id', $rollout->groups)->orderBy('name')->pluck('name')->all(),
            ];
        }, self::names());
    }
}
