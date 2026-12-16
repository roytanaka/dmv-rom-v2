<?php

namespace App\Support\Flags;

use App\Models\Group;
use App\Models\Member;
use Laravel\Pennant\Feature;

/**
 * Who a Feature flag is on for (ADR-0042 §10): everyone, or named Members and the Members of
 * chosen Groups. A Member is in a Group by the Group model's own rule,
 * {@see Member::isMemberOf()}: a departed (Resigned or Deceased) membership counts as none. Stored by
 * Pennant as the flag's value under the rollout scope, and copied into the switch log as the
 * before and after of each switch.
 */
final readonly class Rollout
{
    /** The Pennant scope a flag's Rollout is stored under. */
    public const SCOPE = 'rollout';

    /**
     * @param  list<int>  $members  Member ids
     * @param  list<int>  $groups  Group ids
     */
    public function __construct(
        public bool $everyone = false,
        public array $members = [],
        public array $groups = [],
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
            groups: array_values(array_map('intval', $value['groups'] ?? [])),
        );
    }

    /** @return array{everyone: bool, members: list<int>, groups: list<int>} */
    public function toArray(): array
    {
        return ['everyone' => $this->everyone, 'members' => $this->members, 'groups' => $this->groups];
    }

    public function includes(Member $member): bool
    {
        if ($this->everyone || in_array($member->id, $this->members, true)) {
            return true;
        }

        return $this->groups !== []
            && Group::whereIn('id', $this->groups)->get()->contains(fn (Group $group) => $member->isMemberOf($group));
    }

    /** On for everyone; or off for everyone, which also clears the named Members and Groups. */
    public function forEveryone(bool $on): self
    {
        return $on ? new self(true, $this->members, $this->groups) : new self(false, [], []);
    }

    /**
     * On or off for these Members, leaving everyone else as they were.
     *
     * @param  list<int>  $ids
     */
    public function forMembers(array $ids, bool $on): self
    {
        return new self($this->everyone, self::merge($this->members, $ids, $on), $this->groups);
    }

    /**
     * On or off for the Members of these Groups, leaving everyone else as they were.
     *
     * @param  list<int>  $ids
     */
    public function forGroups(array $ids, bool $on): self
    {
        return new self($this->everyone, $this->members, self::merge($this->groups, $ids, $on));
    }

    /**
     * @param  list<int>  $current
     * @param  list<int>  $ids
     * @return list<int>
     */
    private static function merge(array $current, array $ids, bool $on): array
    {
        $merged = $on
            ? array_values(array_unique([...$current, ...$ids]))
            : array_values(array_diff($current, $ids));

        sort($merged);

        return $merged;
    }
}
