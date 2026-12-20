<?php

namespace App\Support;

use App\Enums\Category;
use App\Models\Member;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The search run before a person is added (spec #1205): the existing Members with the same first
 * and last name, or the same email, in any letter case. Every Category counts, non-members and
 * Resigned included, except the Deceased and those whose personal data was removed. Both names
 * are needed for a name match; a lone last name finds too many. Sorted by last name.
 */
final class PersonMatches
{
    private const LIMIT = 20;

    /** @return Collection<int, Member> */
    public static function for(?string $firstName, ?string $lastName, ?string $email): Collection
    {
        $first = trim((string) $firstName);
        $last = trim((string) $lastName);
        $email = trim((string) $email);
        $byName = $first !== '' && $last !== '';

        if (! $byName && $email === '') {
            return collect();
        }

        return Member::query()
            ->where('category', '!=', Category::Deceased)
            ->whereNull('personal_data_removed_at')
            ->where(function (Builder $query) use ($byName, $first, $last, $email): void {
                if ($byName) {
                    $query->where(fn (Builder $name) => $name
                        ->whereLike('first_name', self::literal($first))
                        ->whereLike('last_name', self::literal($last)));
                }
                if ($email !== '') {
                    $query->orWhereLike('email', self::literal($email));
                }
            })
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->orderBy('id')
            ->limit(self::LIMIT)
            ->get();
    }

    /** The value as a LIKE pattern that matches only itself. */
    private static function literal(string $value): string
    {
        return addcslashes($value, '%_\\');
    }
}
