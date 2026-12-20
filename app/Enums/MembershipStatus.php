<?php

namespace App\Enums;

/**
 * A membership's within-Group standing — distinct from the Member's DMV-wide
 * Category (App\Enums\Category). A Member's standing is per-Group: on leave from
 * one Group doesn't touch another.
 *
 * Backed string enum: the stored value is the snake_case case value. `donor`
 * applies to Friends Groups only; enforcing that scoping is out of spine scope.
 */
enum MembershipStatus: string
{
    case Full = 'full';
    case Loa = 'loa';
    case Trainee = 'trainee';
    case Transitional = 'transitional';
    case Auxiliary = 'auxiliary';
    case Projects = 'projects';
    case Emeritus = 'emeritus';
    case Inactive = 'inactive';
    case Resigned = 'resigned';
    case Deceased = 'deceased';
    case Donor = 'donor';

    /**
     * Whether a membership in this within-Group standing may sign up for the Group's
     * Shifts — the per-Group floor the sign-up gate checks beside the DMV-wide
     * {@see Category::canSignUp()} (ADR-0021). Mirrors that method's shape: the four
     * standings that mean *gone or paused* — `loa`, `inactive`, `resigned`, `deceased`
     * — are barred; the other seven may sign up. `donor` is permitted deliberately: a
     * Friends Group's roster *is* donors, and excluding them would leave a Friends
     * Committee unable to staff its own Schedule.
     */
    public function canSignUp(): bool
    {
        return match ($this) {
            self::Full, self::Trainee, self::Transitional, self::Auxiliary,
            self::Projects, self::Emeritus, self::Donor => true,
            self::Loa, self::Inactive, self::Resigned, self::Deceased => false,
        };
    }

    /**
     * Whether a membership in this within-Group standing makes the Group the Member's own
     * — the rule My Groups and the Other Groups prune both read (ADR-0020, #635). A present
     * standing ({@see canSignUp()}) belongs, and so does `loa`: a Member on leave cannot
     * sign up, but the Group is still theirs. Only the departed standings — `inactive`,
     * `resigned`, `deceased` — do not belong.
     */
    public function countsAsBelonging(): bool
    {
        return $this->canSignUp() || $this === self::Loa;
    }

    /**
     * Whether a membership in this standing reads its Group's News Posts (ADR-0040): every
     * standing whose membership has not departed, on leave and inactive included. Wider than
     * {@see countsAsBelonging()} on purpose — an inactive member can catch up whenever they
     * sign in. Only Resigned and Deceased do not read.
     */
    public function readsGroupPosts(): bool
    {
        return ! $this->hasDeparted();
    }

    /**
     * Whether this standing means the Member has left the Group: Resigned or Deceased (#1011,
     * ADR-0011 §1). A departed membership confers nothing: no role, no steward power, and no
     * "member of the Group" read. Leaving removes its roles ({@see GroupMember}). On leave and
     * inactive have not departed and keep their roles.
     */
    public function hasDeparted(): bool
    {
        return in_array($this, [self::Resigned, self::Deceased], true);
    }

    /**
     * The stored values of every standing that {@see hasDeparted()}, for a query's `whereNotIn`.
     *
     * @return list<string>
     */
    public static function departedValues(): array
    {
        return [self::Resigned->value, self::Deceased->value];
    }

    /**
     * The stored values of every standing that {@see readsGroupPosts()}, for a query's `whereIn`.
     *
     * @return list<string>
     */
    public static function groupPostReaderValues(): array
    {
        return array_values(array_map(
            fn (self $status): string => $status->value,
            array_filter(self::cases(), fn (self $status): bool => $status->readsGroupPosts()),
        ));
    }

    /**
     * The stored values of every standing that {@see countsAsBelonging()}: a Group's active
     * roster, for a query's `whereIn`.
     *
     * @return list<string>
     */
    public static function belongingValues(): array
    {
        return array_values(array_map(
            fn (self $status): string => $status->value,
            array_filter(self::cases(), fn (self $status): bool => $status->countsAsBelonging()),
        ));
    }

    /**
     * The stored values of every present standing ({@see canSignUp()}): who a Group's roster
     * counts for the "Whole Group" Audience and for a Group picked as meeting Participants
     * (ADR-0024 §5, ADR-0044 §2), for a query's `whereIn`.
     *
     * @return list<string>
     */
    public static function presentValues(): array
    {
        return array_values(array_map(
            fn (self $status): string => $status->value,
            array_filter(self::cases(), fn (self $status): bool => $status->canSignUp()),
        ));
    }
}
