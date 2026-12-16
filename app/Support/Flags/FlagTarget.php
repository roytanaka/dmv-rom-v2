<?php

namespace App\Support\Flags;

use App\Actions\SwitchFlag;
use App\Enums\FlagScope;
use InvalidArgumentException;

/**
 * Whom one Feature flag switch is for (ADR-0042 §11): everyone, the Members with these emails,
 * or the Members of the Groups with these names. Never more than one, so a forgotten list
 * never switches everyone. The `flags:switch` command and the `switch_flag` MCP tool both build
 * one with {@see self::exactlyOne()} and hand it to {@see SwitchFlag}.
 */
final readonly class FlagTarget
{
    /**
     * @param  list<string>  $names  Member emails or Group names; empty for everyone
     */
    private function __construct(
        public FlagScope $scope,
        public array $names,
    ) {}

    public static function everyone(): self
    {
        return new self(FlagScope::Everyone, []);
    }

    /**
     * @param  list<string>  $emails
     */
    public static function members(array $emails): self
    {
        return new self(FlagScope::Members, self::nonEmpty($emails));
    }

    /**
     * @param  list<string>  $names  Group names
     */
    public static function groups(array $names): self
    {
        return new self(FlagScope::Groups, self::nonEmpty($names));
    }

    /**
     * The target a caller chose from its three inputs, refused unless exactly one is given.
     *
     * @param  list<string>  $emails
     * @param  list<string>  $groups  Group names
     *
     * @throws InvalidArgumentException
     */
    public static function exactlyOne(bool $everyone, array $emails, array $groups): self
    {
        if (count(array_filter([$everyone, $emails !== [], $groups !== []])) !== 1) {
            throw new InvalidArgumentException('Give exactly one of everyone, Member emails or Group names.');
        }

        return match (true) {
            $everyone => self::everyone(),
            $emails !== [] => self::members($emails),
            default => self::groups($groups),
        };
    }

    /**
     * The Member emails, when the target is Members.
     *
     * @return list<string>|null
     */
    public function emails(): ?array
    {
        return $this->scope === FlagScope::Members ? $this->names : null;
    }

    /**
     * The Group names, when the target is Groups.
     *
     * @return list<string>|null
     */
    public function groupNames(): ?array
    {
        return $this->scope === FlagScope::Groups ? $this->names : null;
    }

    /** The target in words, for a confirmation line: "everyone", "the Groups A, B" or "a@x, b@y". */
    public function describe(): string
    {
        return match ($this->scope) {
            FlagScope::Everyone => 'everyone',
            FlagScope::Groups => 'the Groups '.implode(', ', $this->names),
            FlagScope::Members => implode(', ', $this->names),
        };
    }

    /**
     * @param  list<string>  $names
     * @return list<string>
     */
    private static function nonEmpty(array $names): array
    {
        if ($names === []) {
            throw new InvalidArgumentException('Give at least one Member email or Group name.');
        }

        return array_values($names);
    }
}
