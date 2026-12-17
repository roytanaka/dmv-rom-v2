<?php

namespace App\Legacy\Maps;

use App\Enums\SavedQueryFieldType as T;
use App\Models\CategoryChange;
use App\Models\SavedQuery;
use App\Support\SavedQueries\SavedQueryFields;
use DomainException;

/**
 * A Legacy Saved query (`MembersQueries`) as v2 stores one (spec #1114, #1126, ADR-0038 §7).
 *
 * Legacy keeps a query as SQL built in the browser, and beside it the form's rows in
 * `whereClauseParts`: `^dmv_Members.Category^=^Active~AND^dmv_Members.Fees_Year^<^2026`, a LIKE
 * value wrapped in `!` for `%`. This reads those rows, never the SQL, and translates each into a
 * v2 clause on {@see SavedQueryFields}' allowlist. A query translates only when every clause
 * does and says the same thing in v2; otherwise it is not imported.
 *
 * What does not translate: AND and OR mixed in one query (v2 joins every clause one way); a
 * field v2 has no field for (languages, skills, Projects, committee years, the membership
 * number, which is a secret); a value v2 cannot read (a date that is not a day, a code that is
 * not a Category); a "contains" on a code that names more than one Category (`Active` is in
 * `PreActive` too); a committee name no single v2 Group carries.
 */
final class SavedQueryMap
{
    /** Legacy's operators and v2's. A LIKE value wrapped in `!` is a "contains". */
    private const OPERATORS = ['=' => 'is', '<>' => 'is_not', '<' => 'less_than', '>' => 'greater_than', 'LIKE' => 'contains', 'NOT LIKE' => 'not_contains'];

    /** `dmv_Members` columns and the v2 Member field each is. */
    private const MEMBER = [
        'First_Name' => 'first_name', 'Last_Name' => 'last_name', 'EMail' => 'email',
        'Primary_Phone' => 'phone', 'Alternate_Phone' => 'alternate_phone', 'Bus_Phone' => 'business_phone',
        'Street' => 'address_street', 'City' => 'address_city', 'Prov_State' => 'address_province',
        'Postal_Zip_Code' => 'address_postal_code', 'Country' => 'address_country',
        'Category' => 'category', 'Category_Group' => 'category_group', 'Status_Date' => 'status_date',
        'Expiry_Date' => 'membership_expiry', 'Amount_Paid' => 'amount_paid', 'Fees_Year' => 'paid_through_year',
        'Fees_Category' => 'fee_category', 'Entry_Year' => 'entry_year', 'Service_Awards' => 'service_awards',
        'Last_Award' => 'last_award_year', 'Next_Svc_Award' => 'next_award_year', 'Other_Awards' => 'other_awards',
        'Emergency_Contact' => 'emergency_contact', 'Emergency_Contact_Number' => 'emergency_contact_number',
        'Email_1st_Magnitude' => 'newsletter_opt_in', 'CodeOfConduct_Year' => 'code_of_conduct_year',
        'Renewal_Year' => 'renewal_year', 'Renewal_Status' => 'renewal_status',
        'Renewal_Committees' => 'renewal_placements', 'Renewal_Other' => 'renewal_other',
        'RecordForm_Committees' => 'record_form_placements', 'RecordForm_Other' => 'record_form_other',
        'Mentor' => 'mentor_name', 'Education' => 'education', 'Comments' => 'notes', 'PhotoPublic' => 'photo_public',
        // v2 keeps one text where Legacy keeps a current and a past one: only "contains" still holds.
        'Current_Volunteer_Experience' => 'volunteer_experience', 'Past_Volunteer_Experience' => 'volunteer_experience',
        'Current_Paid_Experience' => 'past_experience', 'Past_Paid_Experience' => 'past_experience',
    ];

    /** The folded texts above: a clause on one may only be a "contains". */
    private const FOLDED = ['Current_Volunteer_Experience', 'Past_Volunteer_Experience', 'Current_Paid_Experience', 'Past_Paid_Experience'];

    /** The related tables' columns: [v2 source, v2 field], and the output column that lists them. */
    private const RELATED = [
        'MembersCommittees.Committee' => ['membership', 'group', 'memberships'],
        'MembersBoardPositions.Position' => ['board_position', 'position', 'board_positions'],
        'MembersBoardPositions.Years' => ['board_position', 'years', 'board_positions'],
        'MembersCategoryHistory.CategoryCode' => ['category_history', 'category', 'category_history'],
        'MembersCategoryHistory.YYYYMMDD' => ['category_history', 'date', 'category_history'],
    ];

    /** Legacy columns that hold a secret (ADR-0038 §14.4): never output, so left out without a word. */
    private const SECRETS = ['Members.Museum_ID', 'Members.PWD'];

    /** Legacy's Category_Group letters. `X` (expired retired) is v2's Past marker, not a group. */
    private const CATEGORY_GROUPS = ['c' => 'current', 'r' => 'resigned', 'd' => 'deceased', 'a' => 'admin', 'n' => 'non_member', 's' => 'security'];

    /**
     * @param  array<string, string>  $groups  every v2 Group, slug => name, for committee names
     */
    public function __construct(private readonly array $groups) {}

    /**
     * The v2 query a Legacy row is, or why it is not one.
     *
     * @return array{query: ?array{name: string, clauses: list<array{source: string, field: string, operator: string, value: string}>, conjunction: string, sort: string, output_columns: list<string>}, skipped: ?string, changes: list<string>}
     */
    public function translate(object $row): array
    {
        try {
            $name = trim((string) $row->Name);

            if ($name === '') {
                throw new DomainException('it has no name');
            }

            [$clauses, $conjunction] = $this->clauses((string) $row->whereClauseParts);
            [$columns, $dropped] = $this->columns((string) $row->selectFields);
            [$sort, $sortChange] = $this->sort($row->orderBy);
        } catch (DomainException $e) {
            return ['query' => null, 'skipped' => $e->getMessage(), 'changes' => []];
        }

        $changes = [];

        if ($dropped !== []) {
            $changes[] = 'imported without the column'.(count($dropped) === 1 ? ' ' : 's ').implode(', ', $dropped);
        }

        if ($sortChange !== null) {
            $changes[] = $sortChange;
        }

        return [
            'query' => ['name' => $name, 'clauses' => $clauses, 'conjunction' => $conjunction, 'sort' => $sort, 'output_columns' => $columns],
            'skipped' => null,
            'changes' => $changes,
        ];
    }

    /**
     * @return array{list<array{source: string, field: string, operator: string, value: string}>, string}
     */
    private function clauses(string $parts): array
    {
        if (trim($parts) === '') {
            return [[], 'and'];
        }

        $rows = [];
        $conjunctions = [];

        foreach (explode('~', $parts) as $index => $part) {
            $pieces = explode('^', $part, 4);

            if (count($pieces) !== 4) {
                throw new DomainException('its clauses do not parse');
            }

            if ($index > 0) {
                $conjunctions[strtolower(trim($pieces[0]))] = true;
            }

            $rows[] = $pieces;
        }

        if (count($conjunctions) > 1) {
            throw new DomainException('it mixes AND and OR');
        }

        $conjunction = (string) (array_key_first($conjunctions) ?? 'and');

        if (! in_array($conjunction, SavedQueryFields::CONJUNCTIONS, true) || count($rows) > SavedQuery::MAX_CLAUSES) {
            throw new DomainException('its clauses do not parse');
        }

        $clauses = array_map(fn (array $row) => $this->clause(trim($row[1]), strtoupper(trim($row[2])), trim($row[3])), $rows);

        return [$clauses, $conjunction];
    }

    /**
     * @return array{source: string, field: string, operator: string, value: string}
     */
    private function clause(string $legacyField, string $legacyOperator, string $legacyValue): array
    {
        [$source, $field] = $this->field($legacyField) ?? throw new DomainException("v2 has no field for {$legacyField}");
        $fail = new DomainException("{$legacyField} {$legacyOperator} \"{$legacyValue}\" does not translate");

        $operator = self::OPERATORS[$legacyOperator] ?? throw $fail;
        $value = $legacyValue;

        if (str_contains($legacyOperator, 'LIKE')) {
            if (preg_match('/^!([^!]*)!$/', $value, $inner) === 1) {
                $value = $inner[1];
            } elseif (! str_contains($value, '!')) {
                // A LIKE with no wildcard is an equality.
                $operator = $operator === 'contains' ? 'is' : 'is_not';
            } else {
                throw $fail;
            }
        } elseif (str_contains($value, '!')) {
            throw $fail;
        }

        $contains = in_array($operator, ['contains', 'not_contains'], true);

        if (in_array(substr($legacyField, strpos($legacyField, '.') + 1), self::FOLDED, true) && ! $contains) {
            throw $fail;
        }

        $type = SavedQueryFields::type($source, $field);

        [$operator, $value] = match ($type) {
            T::Text => [$operator, $value],
            T::Number => $contains
                ? (preg_match('/^\d{4}$/', $value) === 1 ? [self::equality($operator), $value] : throw $fail)
                : [$operator, $value],
            T::Boolean => [$contains ? self::equality($operator) : $operator, match (strtolower($value)) {
                'yes', '1' => 'yes',
                'no', '0' => 'no',
                default => throw $fail,
            }],
            T::Category, T::HistoryCategory => [self::equality($operator), $this->category($value, $contains, $type === T::HistoryCategory) ?? throw $fail],
            T::CategoryGroup => [self::equality($operator), self::CATEGORY_GROUPS[strtolower($value)] ?? throw $fail],
            T::Group => [self::equality($operator), $this->group($value, $contains) ?? throw $fail],
            T::Date, T::Datetime => [$operator, $value],
            default => throw $fail,
        };

        $clause = ['source' => $source, 'field' => $field, 'operator' => $operator, 'value' => $value];

        if (SavedQueryFields::clauseError($clause) !== null) {
            throw $fail;
        }

        return $clause;
    }

    /**
     * The v2 source and field of a Legacy `table.column`, or null when v2 has none.
     *
     * @return array{string, string}|null
     */
    private function field(string $legacyField): ?array
    {
        $legacyField = preg_replace('/^dmv_/', '', $legacyField);

        if (str_starts_with($legacyField, 'Members.')) {
            $field = self::MEMBER[substr($legacyField, strlen('Members.'))] ?? null;

            return $field === null ? null : ['member', $field];
        }

        $related = self::RELATED[$legacyField] ?? null;

        return $related === null ? null : [$related[0], $related[1]];
    }

    /**
     * The Category a code names, or the one Category every code containing the text names.
     * Null when it is none, several, or a departure with a reason (v2 keeps the reason apart).
     */
    private function category(string $value, bool $contains, bool $history): ?string
    {
        $value = strtolower($value);
        $codes = [...MemberMap::codes(), ...($history ? [MemberMap::REINSTATE] : [])];
        $codes = $contains ? array_filter($codes, fn (string $code) => str_contains($code, $value)) : array_intersect($codes, [$value]);

        $categories = [];

        foreach ($codes as $code) {
            if (MemberMap::isReinstate($code)) {
                $categories[CategoryChange::REINSTATE] = true;

                continue;
            }

            [$category, $reason] = MemberMap::category($code);

            if ($reason !== null) {
                return null;
            }

            $categories[$category->value] = true;
        }

        return count($categories) === 1 ? (string) array_key_first($categories) : null;
    }

    /** The slug of the one v2 Group whose name is (or contains) the committee name, else null. */
    private function group(string $value, bool $contains): ?string
    {
        $value = mb_strtolower($value);

        $slugs = array_keys(array_filter(
            $this->groups,
            fn (string $name) => $contains ? str_contains(mb_strtolower($name), $value) : mb_strtolower($name) === $value,
        ));

        return $value !== '' && count($slugs) === 1 ? (string) $slugs[0] : null;
    }

    /**
     * The output columns, and the Legacy columns v2 does not show.
     *
     * @return array{list<string>, list<string>}
     */
    private function columns(string $select): array
    {
        $columns = [];
        $dropped = [];

        foreach (array_filter(array_map('trim', explode(',', $select))) as $legacyField) {
            $bare = preg_replace('/^dmv_/', '', $legacyField);

            $column = match (true) {
                isset(self::RELATED[$bare]) => self::RELATED[$bare][2],
                // The group is derived from the Category, which v2 shows instead.
                $bare === 'Members.Category_Group' => 'category',
                default => $this->field($legacyField)[1] ?? null,
            };

            if ($column !== null && in_array($column, SavedQueryFields::outputColumns(), true)) {
                $columns[$column] = true;
            } elseif (! in_array($bare, self::SECRETS, true)) {
                $dropped[] = $legacyField;
            }
        }

        if ($columns === []) {
            throw new DomainException('it shows no column v2 has');
        }

        return [array_keys($columns), $dropped];
    }

    /**
     * The sort field, and a note when it is not Legacy's.
     *
     * @return array{string, ?string}
     */
    private function sort(?string $orderBy): array
    {
        $orderBy = trim((string) $orderBy);

        if ($orderBy === '') {
            return ['last_name', null];
        }

        $field = self::MEMBER[$orderBy] ?? null;

        return $field !== null && in_array($field, SavedQueryFields::sortFields(), true)
            ? [$field, null]
            : ['last_name', "sorted by last name, not {$orderBy}"];
    }

    /** A "contains" on a choice is the equality it names. */
    private static function equality(string $operator): string
    {
        return match ($operator) {
            'contains' => 'is',
            'not_contains' => 'is_not',
            default => $operator,
        };
    }
}
