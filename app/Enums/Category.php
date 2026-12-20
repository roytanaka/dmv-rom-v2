<?php

namespace App\Enums;

/**
 * A Member's DMV-wide standing — their organisation-level category, distinct
 * from the per-Group standing carried by a membership (see MembershipStatus,
 * landed in a later spine slice).
 *
 * Backed string enum: the stored value is the snake_case case value. The
 * legacy-value mapping is deliberately out of spine scope (migration work);
 * resolution to an access tier and the sign-up floor lands here per ADR-0017.
 */
enum Category: string
{
    case Active = 'active';
    case PreActive = 'pre_active';
    case Provisional = 'provisional';
    case Sustaining = 'sustaining';
    case Honourary = 'honourary';
    case Loa = 'loa';
    case Withdrawn = 'withdrawn';
    case Resigned = 'resigned';
    case Deceased = 'deceased';
    case Donor = 'donor';
    case Guest = 'guest';
    case Volunteer = 'volunteer';
    case Admin = 'admin';
    case Security = 'security';

    /**
     * The breadth-of-access tier this DMV-wide Category resolves to (ADR-0017).
     * Independent of the sign-up floor: LOA keeps Full view while barred from
     * signing up (see canSignUp()). The non-member standings follow the Legacy app
     * (ADR-0038 §4, amended 2026-12-19, #1117): Admin is Full, Security and Volunteer Limited,
     * Donor and Guest None.
     */
    public function accessTier(): AccessTier
    {
        return match ($this) {
            self::Active, self::Honourary, self::Sustaining, self::Loa, self::Admin => AccessTier::Full,
            self::Provisional, self::PreActive, self::Security, self::Volunteer => AccessTier::Limited,
            self::Withdrawn, self::Resigned, self::Deceased,
            self::Donor, self::Guest => AccessTier::None,
        };
    }

    /**
     * Whether this DMV-wide standing lists the Member in the org-wide Directory —
     * the root DMV Group's Roster. Active, Honourary, Sustaining, and LOA qualify
     * (present, full-view standing); the departed (Resigned / Withdrawn / Deceased),
     * the not-yet-activated (PreActive / Provisional) and the non-member standings
     * (Donor / Guest / Volunteer / Admin / Security) do not. This is the single
     * resolution the Directory ({@see Member::scopeInDirectory()}) and the My Groups
     * root DMV node (ADR-0020 §B) both key off — membership in the root is derived
     * from standing, never a stored row.
     */
    public function grantsDirectoryListing(): bool
    {
        return match ($this) {
            self::Active, self::Honourary, self::Sustaining, self::Loa => true,
            self::PreActive, self::Provisional, self::Withdrawn, self::Resigned, self::Deceased,
            self::Donor, self::Guest, self::Volunteer, self::Admin, self::Security => false,
        };
    }

    /**
     * Whether a Member in this standing may be a Guest on an Invitation (ADR-0034 §3): the
     * Directory standings and Provisional (#960). A Host picks them, the Drain mails them,
     * and the Reminder reaches them.
     */
    public function canBeGuest(): bool
    {
        return $this->grantsDirectoryListing() || $this === self::Provisional;
    }

    /**
     * Whether a Member in this Category may sign in and stay signed in: whoever can sign in to the
     * Legacy app (ADR-0035 §7, amended 2026-12-19, #1117; #1179). Every Category but Resigned, Withdrawn and
     * Deceased. Sign-in, the reset link, the session gate, the Sign-in log and the Remember me
     * rotation all key off this; Flash Messages keep their Current-only rule.
     */
    public function canSignIn(): bool
    {
        return match ($this) {
            self::Withdrawn, self::Resigned, self::Deceased => false,
            self::Active, self::PreActive, self::Provisional, self::Sustaining, self::Honourary, self::Loa,
            self::Donor, self::Guest, self::Volunteer, self::Admin, self::Security => true,
        };
    }

    /**
     * The Categories that can sign in ({@see canSignIn()}).
     *
     * @return list<self>
     */
    public static function signingIn(): array
    {
        return array_values(array_filter(self::cases(), fn (self $category) => $category->canSignIn()));
    }

    /**
     * Whether members in this Category may sign up for shifts — the floor the
     * sign-up gate checks before any role check. Orthogonal to accessTier():
     * LOA has Full view but cannot sign up.
     */
    public function canSignUp(): bool
    {
        return match ($this) {
            self::Active, self::Honourary, self::Sustaining,
            self::Provisional, self::PreActive => true,
            self::Loa, self::Withdrawn, self::Resigned, self::Deceased,
            self::Donor, self::Guest, self::Volunteer, self::Admin, self::Security => false,
        };
    }

    /**
     * The Categories of one Category group.
     *
     * @return list<self>
     */
    public static function inGroup(CategoryGroup $group): array
    {
        return array_values(array_filter(self::cases(), fn (self $category) => $category->group() === $group));
    }

    /**
     * The "All Members" set: the Current Category group, without LOA unless `withLoa` ("All
     * Members and on leave"). The one definition of who "every Member" is, shared by the Email
     * Audience (AudienceResolver) and a meeting with DMV as a Participant Group (ADR-0044 §2). Not
     * "any access tier": Admin, Security and Volunteer have one, and are not Members.
     *
     * @return list<self>
     */
    public static function allMembers(bool $withLoa = false): array
    {
        return array_values(array_filter(
            self::inGroup(CategoryGroup::Current),
            fn (self $category): bool => $withLoa || $category !== self::Loa,
        ));
    }

    /**
     * The departed Categories: the Resigned and Deceased groups, the ones Remove personal data
     * reaches and Past is made of (ADR-0038 §4, §6).
     *
     * @return list<self>
     */
    public static function departed(): array
    {
        return array_values(array_filter(self::cases(), fn (self $category) => $category->isDeparted()));
    }

    /** Whether this Category is in the Resigned or Deceased group. */
    public function isDeparted(): bool
    {
        return in_array($this->group(), [CategoryGroup::Resigned, CategoryGroup::Deceased], true);
    }

    /**
     * The Category group the Records office lists and filters by (ADR-0038 §4).
     */
    public function group(): CategoryGroup
    {
        return match ($this) {
            self::Active, self::Provisional, self::Honourary,
            self::Sustaining, self::Loa, self::PreActive => CategoryGroup::Current,
            self::Resigned, self::Withdrawn => CategoryGroup::Resigned,
            self::Deceased => CategoryGroup::Deceased,
            self::Admin => CategoryGroup::Admin,
            self::Donor, self::Guest, self::Volunteer => CategoryGroup::NonMember,
            self::Security => CategoryGroup::Security,
        };
    }
}
