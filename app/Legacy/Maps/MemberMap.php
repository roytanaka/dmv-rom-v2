<?php

namespace App\Legacy\Maps;

use App\Enums\Category;
use App\Enums\DepartureReason;
use App\Legacy\Importers\MemberDetailImporter;
use App\Legacy\Importers\MemberImporter;
use App\Models\CategoryChange;

/**
 * Legacy's Member codes as v2 has them (spec #1114, ADR-0038 §4). Read by {@see MemberImporter}
 * and {@see MemberDetailImporter}.
 */
final class MemberMap
{
    /**
     * Legacy's Category for a Member the Records office is half-way through reinstating. It is
     * history only in v2 ({@see CategoryChange::REINSTATE}) and never a Member's Category.
     */
    public const REINSTATE = 'reinstate';

    /** The Category_Group "expired retired": a past Member whose personal data was removed. */
    public const PAST_GROUP = 'X';

    /**
     * Legacy's reason codes, the part after `R-` (Resigned) or `W-` (Withdrawn).
     *
     * @var array<string, DepartureReason>
     */
    private const REASONS = [
        'fam' => DepartureReason::Family,
        'job' => DepartureReason::Job,
        'health' => DepartureReason::Health,
        'move' => DepartureReason::Moved,
        'none' => DepartureReason::NoneGiven,
        'age' => DepartureReason::Age,
        'sched' => DepartureReason::Schedule,
        'stop' => DepartureReason::Stopped,
        'other' => DepartureReason::Other,
        'invol' => DepartureReason::Involuntary,
    ];

    /**
     * Legacy's Category codes that are not a reason-coded departure. Lowercase here.
     *
     * @var array<string, Category>
     */
    private const CATEGORIES = [
        'active' => Category::Active,
        'prov' => Category::Provisional,
        'preactive' => Category::PreActive,
        'sust' => Category::Sustaining,
        'hon' => Category::Honourary,
        'loa' => Category::Loa,
        'd' => Category::Deceased,
        'donor' => Category::Donor,
        'guest' => Category::Guest,
        'vol' => Category::Volunteer,
        'admin' => Category::Admin,
        'sec' => Category::Security,
        'resigned' => Category::Resigned,
        'withdrawn' => Category::Withdrawn,
    ];

    /**
     * The v2 Category and departure reason of a Legacy Category code, or null for a code that
     * names no Category (`Reinstate`, or one the map does not know). Legacy's eighteen
     * reason-coded categories (`R-Fam`, `W-Sched`) become Resigned or Withdrawn plus a reason.
     *
     * @return array{Category, ?DepartureReason}|null
     */
    public static function category(?string $code): ?array
    {
        $code = strtolower(trim((string) $code));

        if (isset(self::CATEGORIES[$code])) {
            return [self::CATEGORIES[$code], null];
        }

        if (preg_match('/^([rw])-(\w+)$/', $code, $parts) === 1 && isset(self::REASONS[$parts[2]])) {
            return [$parts[1] === 'r' ? Category::Resigned : Category::Withdrawn, self::REASONS[$parts[2]]];
        }

        return null;
    }

    /**
     * Every Category code Legacy knows, lowercase: the plain ones and the eighteen-odd
     * reason-coded departures (`r-fam`, `w-sched`). Not `reinstate`, which is history only.
     *
     * @return list<string>
     */
    public static function codes(): array
    {
        $codes = array_keys(self::CATEGORIES);

        foreach (array_keys(self::REASONS) as $reason) {
            $codes[] = "r-{$reason}";
            $codes[] = "w-{$reason}";
        }

        return $codes;
    }

    /**
     * Whether a `Members` row is an exec position account (#1224): Legacy makes an exec seat by
     * overwriting a row with the title as the first name and ": <officeholder>" as the last
     * name, with the Admin Category. It is a seat, not a person, and Legacy renames it when the
     * officeholder changes. The Category guards a real person's name typed with a stray colon.
     */
    public static function isPositionAccount(object $row): bool
    {
        return str_starts_with(trim((string) $row->Last_Name), ':')
            && strtolower(trim((string) $row->Category)) === 'admin';
    }

    /** The officeholder a position account names: its last name after the colon. */
    public static function officeholderName(object $row): string
    {
        return trim(substr(trim((string) $row->Last_Name), 1));
    }

    /** A person's name for matching: lowercase, with single spaces. */
    public static function nameKey(string $name): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $name)));
    }

    public static function isReinstate(?string $code): bool
    {
        return strtolower(trim((string) $code)) === self::REINSTATE;
    }
}
