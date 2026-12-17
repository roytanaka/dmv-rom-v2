<?php

namespace App\Legacy;

/**
 * Legacy's date-like free text (spec #1114). Legacy keeps dates and years in text columns, so
 * next to `2027-03-31` there is `Feb 28, 2025`, `jan 31/2028`, `Life`, `n/a` and
 * `probably Sept 21, 2019`. These parse the shapes that say one thing only. Anything else is not
 * guessed at: the importer leaves the field empty and lists the text as a warning.
 */
final class DateText
{
    private const MONTHS = [
        'january', 'february', 'march', 'april', 'may', 'june',
        'july', 'august', 'september', 'october', 'november', 'december',
    ];

    /** Whether the text says "no date": empty, a zero-date, or `n/a`. */
    public static function isBlank(?string $text): bool
    {
        $text = strtolower(trim((string) $text));

        return in_array($text, ['', 'n/a', 'na', 'none'], true) || str_starts_with($text, '0000-00-00');
    }

    /**
     * The date the text names, as `Y-m-d`, or null when it is not one of the known shapes:
     * `2027-03-31` (also `2027-3-31`), a month name or its abbreviation with a day and a year
     * (`Feb 28, 2025`, `october 31, 2023`, `jan 31/2028`, `mar31 2027`), month and day in numbers
     * when only one order makes a date (`09/30/2020`, `30/09/2020`), or a year alone, which
     * is its last day (an expiry of `2100`).
     */
    public static function date(?string $text): ?string
    {
        $text = strtolower(trim((string) $text));

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $parts) === 1) {
            return self::ymd((int) $parts[1], (int) $parts[2], (int) $parts[3]);
        }

        if (preg_match('/^(\d{4})$/', $text, $parts) === 1) {
            return self::ymd((int) $parts[1], 12, 31);
        }

        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $text, $parts) === 1) {
            return self::dayAndMonth((int) $parts[1], (int) $parts[2], (int) $parts[3]);
        }

        if (preg_match('/^([a-z]{3,9})\.?\s*(\d{1,2})[\s,\/]+(\d{4})$/', $text, $parts) === 1) {
            $month = self::month($parts[1]);

            return $month === null ? null : self::ymd((int) $parts[3], $month, (int) $parts[2]);
        }

        return null;
    }

    /**
     * The year the text names, or null when it is not a four-digit year. A list of years
     * (`1996; 2001` in "last award") is its latest.
     */
    public static function year(?string $text): ?int
    {
        $years = preg_split('/[;,\s]+/', trim((string) $text), flags: PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($years as $year) {
            if (preg_match('/^\d{4}$/', $year) !== 1) {
                return null;
            }
        }

        return $years === [] ? null : (int) max($years);
    }

    /**
     * A row's date field, for an importer: blank text ({@see isBlank()}) is no date, a known shape
     * is its date, and anything else is null and a warning to `$warn`
     * (`Expiry_Date "probably 2019" is not a date: left empty.`). With no `$warn`, nothing is said.
     *
     * @param  ?callable(string): void  $warn
     */
    public static function dateField(object $row, string $field, ?callable $warn): ?string
    {
        $text = (string) $row->{$field};

        if (self::isBlank($text)) {
            return null;
        }

        $date = self::date($text);

        if ($date === null && $warn !== null) {
            $warn("{$field} \"".trim($text).'" is not a date: left empty.');
        }

        return $date;
    }

    /**
     * A row's year field, on the same terms as {@see dateField()}.
     *
     * @param  ?callable(string): void  $warn
     */
    public static function yearField(object $row, string $field, ?callable $warn): ?int
    {
        $text = (string) $row->{$field};

        if (self::isBlank($text)) {
            return null;
        }

        $year = self::year($text);

        if ($year === null && $warn !== null) {
            $warn("{$field} \"".trim($text).'" is not a year: left empty.');
        }

        return $year;
    }

    /** A month's number from its English name or an abbreviation of it (`feb`, `sept`). */
    private static function month(string $name): ?int
    {
        foreach (self::MONTHS as $index => $month) {
            if (str_starts_with($month, $name)) {
                return $index + 1;
            }
        }

        return null;
    }

    /**
     * `09/30/2020` or `30/09/2020`: Legacy has both orders, so a date is read only when one of the
     * two numbers cannot be a month. `08/09/2020` could be either and is not a date.
     */
    private static function dayAndMonth(int $first, int $second, int $year): ?string
    {
        return match (true) {
            $first > 12 && $second <= 12 => self::ymd($year, $second, $first),
            $second > 12 && $first <= 12 => self::ymd($year, $first, $second),
            default => null,
        };
    }

    private static function ymd(int $year, int $month, int $day): ?string
    {
        return $year > 0 && checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
}
