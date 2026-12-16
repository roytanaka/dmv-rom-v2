<?php

namespace App\Support\Flags;

use App\Models\Member;
use Laravel\Pennant\Feature;

/**
 * Who a Feature flag is on for (ADR-0042 §10): everyone, or a list of named Members. Stored by
 * Pennant as the flag's value under the rollout scope, and copied into the switch log as the
 * before and after of each switch.
 */
final readonly class Rollout
{
    /** The Pennant scope a flag's Rollout is stored under. */
    public const SCOPE = 'rollout';

    /**
     * @param  list<int>  $members  Member ids
     */
    public function __construct(
        public bool $everyone = false,
        public array $members = [],
    ) {}

    /** The Rollout of a flag no one has switched: on for everyone on staging, off elsewhere. */
    public static function default(): self
    {
        return new self(everyone: app()->environment('staging'));
    }

    /** The stored Rollout of the flag with this name. */
    public static function of(string $flag): self
    {
        return self::fromArray(Feature::for(self::SCOPE)->value($flag));
    }

    /** @param  array<string, mixed>  $value */
    public static function fromArray(array $value): self
    {
        return new self(
            everyone: (bool) ($value['everyone'] ?? false),
            members: array_values(array_map('intval', $value['members'] ?? [])),
        );
    }

    /** @return array{everyone: bool, members: list<int>} */
    public function toArray(): array
    {
        return ['everyone' => $this->everyone, 'members' => $this->members];
    }

    public function includes(Member $member): bool
    {
        return $this->everyone || in_array($member->id, $this->members, true);
    }

    /** On for everyone; or off for everyone, which also clears the named Members. */
    public function forEveryone(bool $on): self
    {
        return $on ? new self(true, $this->members) : new self(false, []);
    }

    /**
     * On or off for these Members, leaving everyone else as they were.
     *
     * @param  list<int>  $ids
     */
    public function forMembers(array $ids, bool $on): self
    {
        $members = $on
            ? array_values(array_unique([...$this->members, ...$ids]))
            : array_values(array_diff($this->members, $ids));

        sort($members);

        return new self($this->everyone, $members);
    }
}
