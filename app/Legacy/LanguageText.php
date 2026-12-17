<?php

namespace App\Legacy;

use App\Models\MemberLanguage;
use Illuminate\Support\Str;

/**
 * Legacy's two language texts as v2's language rows (spec #1114, ADR-0038 §3).
 *
 * Legacy's applicant form flattens its checkboxes into `First_Language` ("English French(r)":
 * English, and French read only) and `Other_Languages_Spoken` ("Spanish(srw) ASL"). The letters
 * are speak, read and write; English or French with no letters means all three. Nothing edits
 * the two columns afterwards except by hand, so they also hold lists ("French, German"), levels
 * ("Beginner French") and remarks. A part that reads as a language name, with or without
 * letters, is taken. A part that does not is handed back for the report.
 */
final class LanguageText
{
    /** The languages v2 knows by code, by the word Legacy writes. */
    private const KNOWN = ['english' => 'en', 'french' => 'fr', 'asl' => 'asl', 'lsq' => 'lsq'];

    /** Words about how well, which v2 has no field for: dropped from the name. */
    private const LEVELS = ['beginner', 'intermediate', 'advanced', 'fluent', 'basic', 'some', 'native'];

    private const ALL = ['speaks' => true, 'reads' => true, 'writes' => true];

    private const SPOKEN = ['speaks' => true, 'reads' => false, 'writes' => false];

    /**
     * The languages the two texts name, each once, by v2 language code (`en`, `fr`, `asl`, `lsq`,
     * or the name of any other), and the parts that were not understood.
     *
     * @return array{languages: array<string, array{speaks: bool, reads: bool, writes: bool}>, unparsed: list<string>}
     */
    public static function parse(?string $first, ?string $other): array
    {
        $languages = [];
        $codes = [];
        $unparsed = [];

        foreach ([[$first, self::ALL], [$other, self::SPOKEN]] as [$text, $default]) {
            foreach (self::parts((string) $text) as $part) {
                $found = self::part($part, $default);

                if ($found === null) {
                    $unparsed[] = $part;

                    continue;
                }

                foreach ($found as $code => $can) {
                    // "french" and "French" are one language: the first spelling names it.
                    $code = $codes[self::key($code)] ??= $code;
                    $known = $languages[$code] ?? ['speaks' => false, 'reads' => false, 'writes' => false];

                    $languages[$code] = in_array($code, MemberLanguage::SPEAK_ONLY_CODES, true) ? self::SPOKEN : [
                        'speaks' => $known['speaks'] || $can['speaks'],
                        'reads' => $known['reads'] || $can['reads'],
                        'writes' => $known['writes'] || $can['writes'],
                    ];
                }
            }
        }

        return ['languages' => $languages, 'unparsed' => $unparsed];
    }

    /**
     * A language code as v2's unique index compares it: without case or accents. Two codes with
     * one key are one language of a Member.
     */
    public static function key(string $code): string
    {
        return mb_strtolower(Str::ascii($code));
    }

    /**
     * The text cut into parts, one language (or one run of known ones) each: at a comma, a
     * semicolon, `&`, `/`, " - ", "and", and after a closing bracket that no other follows.
     *
     * @return list<string>
     */
    private static function parts(string $text): array
    {
        // "(s, r, w)" is "(srw)": the commas inside must not cut the part.
        $text = preg_replace_callback(
            '/\(([srw\s,]*)\)/i',
            fn (array $letters) => '('.preg_replace('/[\s,]+/', '', $letters[1]).')',
            $text,
        );

        $parts = preg_split('/[,;&\/]|\s-\s|\band\b|(?<=\))(?!\s*\()/i', (string) $text) ?: [];

        return array_values(array_filter(array_map(trim(...), $parts), fn (string $part) => $part !== ''));
    }

    /**
     * The languages one part names, or null when it does not read as a language.
     *
     * @param  array{speaks: bool, reads: bool, writes: bool}  $default  what no letters means here
     * @return array<string, array{speaks: bool, reads: bool, writes: bool}>|null
     */
    private static function part(string $part, array $default): ?array
    {
        if (preg_match('/^([^()]*?)\s*(?:\(([srw]*)\))?$/i', $part, $found) !== 1) {
            return null;
        }

        $letters = strtolower($found[2] ?? '');
        $can = $letters === '' ? null : [
            'speaks' => str_contains($letters, 's'),
            'reads' => str_contains($letters, 'r'),
            'writes' => str_contains($letters, 'w'),
        ];

        $words = array_values(array_filter(
            preg_split('/\s+/', trim($found[1])) ?: [],
            fn (string $word) => $word !== '' && ! in_array(mb_strtolower($word), self::LEVELS, true),
        ));

        foreach ($words as $word) {
            // A name is letters, three or more ("Serbo-Croatian" too). "srw" typed loose is not one.
            if (preg_match('/^\pL{3,}(?:-\pL{2,})*$/u', $word) !== 1 || preg_match('/^[srw]+$/i', $word) === 1) {
                return null;
            }
        }

        if ($words === [] || count($words) > 3) {
            return null;
        }

        $codes = array_map(fn (string $word) => self::KNOWN[mb_strtolower($word)] ?? null, $words);

        // Other languages take one part each: "Mandarin Chinese" is one name.
        if (in_array(null, $codes, true)) {
            return [mb_convert_case(implode(' ', $words), MB_CASE_TITLE) => $can ?? self::SPOKEN];
        }

        // "English French(r)": the letters belong to the last language.
        $languages = array_fill_keys($codes, $default);
        $languages[end($codes)] = $can ?? $default;

        return $languages;
    }
}
