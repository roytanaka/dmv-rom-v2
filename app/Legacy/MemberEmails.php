<?php

namespace App\Legacy;

use Illuminate\Support\Str;

/**
 * The email rules for Legacy Member rows (spec #1114 § Members and emails, #1181). Only sign-in
 * rows (Category_Group C, A, S, N) need a unique, real address; past rows (R, X, D) do not sign
 * in to v2. `legacy:audit-emails` lists what still breaks these rules, and the Members
 * importer applies them.
 *
 * Rows are Legacy `Members` rows as {@see LegacyDatabase::rows()} gives them: objects with at
 * least MemberID, First_Name, Category_Group and EMail.
 */
final class MemberEmails
{
    /**
     * The Category_Groups that sign in, highest claim on a shared address first: Current, Admin,
     * Security and Non-member (Donor, Guest, Volunteer).
     */
    public const SIGN_IN_GROUPS = ['C', 'A', 'S', 'N'];

    /** Legacy's stand-in for "this Member has no email". */
    public const PLACEHOLDER_DOMAIN = '@noemail.com';

    public static function isSignIn(object $row): bool
    {
        return in_array(strtoupper(trim((string) $row->Category_Group)), self::SIGN_IN_GROUPS, true);
    }

    /** The address as v2 compares it: trimmed and lowercase, or null when there is none. */
    public static function normalize(?string $email): ?string
    {
        $email = strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }

    public static function isPlaceholder(string $email): bool
    {
        return str_ends_with(self::normalize($email) ?? '', self::PLACEHOLDER_DOMAIN);
    }

    public static function isMalformed(string $email): bool
    {
        return filter_var(self::normalize($email), FILTER_VALIDATE_EMAIL) === false;
    }

    /**
     * Whether rows that share an address are one person with several Legacy records (a Member
     * who is also a Donor), not a household: they have the same first name.
     *
     * @param  list<object>  $rows
     */
    public static function samePerson(array $rows): bool
    {
        return count(array_unique(array_map(fn (object $row) => strtolower(trim((string) $row->First_Name)), $rows))) <= 1;
    }

    /**
     * The address each row imports with: v2 allows an address once. Keyed by MemberID.
     *
     * - No address, or a `@noemail.com` placeholder: none.
     * - An address only one row has: that row's.
     * - A shared address goes to the highest-ranked row (C > A > S > N, then the past groups; in
     *   one group, the lowest MemberID), the row Legacy's own sign-in picks. The others import
     *   with none. So one person's Member row keeps the address their Donor row shares, and a
     *   sign-in row keeps the address it shares with a past row.
     * - Two sign-in rows of different people on one address (a household, a Member and another
     *   person's Donor row): the import does not guess. Every row on that address imports with
     *   none, and the address is in `conflicts` with its sign-in rows' MemberIDs, for the run to
     *   report as an error. The audit lists the same rows for Records to fix.
     *
     * @param  iterable<object>  $rows
     * @return array{emails: array<int, ?string>, conflicts: array<string, list<int>>}
     */
    public static function assign(iterable $rows): array
    {
        $emails = [];
        $byAddress = [];

        foreach ($rows as $row) {
            $email = self::normalize($row->EMail);
            $emails[(int) $row->MemberID] = null;

            // v2's unique index compares without accents: "zoé@" and "zoe@" are one address to it.
            if ($email !== null && ! self::isPlaceholder($email)) {
                $byAddress[Str::ascii($email)][] = $row;
            }
        }

        $conflicts = [];

        foreach ($byAddress as $sharers) {
            $signIn = array_values(array_filter($sharers, self::isSignIn(...)));
            $email = self::normalize($sharers[0]->EMail);

            if (count($signIn) > 1 && ! self::samePerson($signIn)) {
                $conflicts[$email] = array_map(fn (object $row) => (int) $row->MemberID, $signIn);

                continue;
            }

            usort($sharers, fn (object $a, object $b) => [self::rank($a), $a->MemberID] <=> [self::rank($b), $b->MemberID]);
            $emails[(int) $sharers[0]->MemberID] = self::normalize($sharers[0]->EMail);
        }

        return ['emails' => $emails, 'conflicts' => $conflicts];
    }

    /** A row's claim on a shared address: lower wins. */
    private static function rank(object $row): int
    {
        $rank = array_search(strtoupper(trim((string) $row->Category_Group)), self::SIGN_IN_GROUPS, true);

        return $rank === false ? count(self::SIGN_IN_GROUPS) : $rank;
    }

    /**
     * What still blocks sign-in among the sign-in rows, each list in MemberID order:
     * - `shared`: an address shared by sign-in rows with different first names (a household),
     *   grouped by address. The import's rules settle a same-person duplicate, not these.
     * - `missing`: no address.
     * - `malformed`: an address that is not an email.
     * - `placeholders`: a `@noemail.com` address, imported as "no email".
     *
     * @param  iterable<object>  $rows
     * @return array{shared: list<object>, missing: list<object>, malformed: list<object>, placeholders: list<object>}
     */
    public static function audit(iterable $rows): array
    {
        $lists = ['shared' => [], 'missing' => [], 'malformed' => [], 'placeholders' => []];
        $byAddress = [];

        foreach ($rows as $row) {
            if (! self::isSignIn($row)) {
                continue;
            }

            $email = self::normalize($row->EMail);

            match (true) {
                $email === null => $lists['missing'][] = $row,
                self::isPlaceholder($email) => $lists['placeholders'][] = $row,
                self::isMalformed($email) => $lists['malformed'][] = $row,
                default => $byAddress[Str::ascii($email)][] = $row,
            };
        }

        ksort($byAddress);
        foreach ($byAddress as $sharers) {
            if (! self::samePerson($sharers)) {
                array_push($lists['shared'], ...$sharers);
            }
        }

        foreach (['missing', 'malformed', 'placeholders'] as $list) {
            usort($lists[$list], fn (object $a, object $b) => $a->MemberID <=> $b->MemberID);
        }

        return $lists;
    }
}
