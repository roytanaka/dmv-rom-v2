<?php

namespace App\Legacy;

/**
 * The email rules for Legacy Member rows (spec #1114 § Members and emails). Only sign-in rows
 * (Category_Group C, A, S) need a unique, real address; Donors (N) and past rows (R, X, D) do
 * not sign in to v2. `legacy:audit-emails` lists what still breaks these rules, and the Members
 * importer applies them.
 *
 * Rows are Legacy `Members` rows as {@see LegacyDatabase::rows()} gives them: objects with at
 * least MemberID, First_Name, Category_Group and EMail.
 */
final class MemberEmails
{
    /** The Category_Groups that sign in: Current, Admin, Security. */
    public const SIGN_IN_GROUPS = ['C', 'A', 'S'];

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
                default => $byAddress[$email][] = $row,
            };
        }

        ksort($byAddress);
        foreach ($byAddress as $sharers) {
            $firstNames = array_unique(array_map(fn (object $row) => strtolower(trim((string) $row->First_Name)), $sharers));
            if (count($firstNames) > 1) {
                array_push($lists['shared'], ...$sharers);
            }
        }

        foreach (['missing', 'malformed', 'placeholders'] as $list) {
            usort($lists[$list], fn (object $a, object $b) => $a->MemberID <=> $b->MemberID);
        }

        return $lists;
    }
}
