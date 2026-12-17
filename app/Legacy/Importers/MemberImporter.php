<?php

namespace App\Legacy\Importers;

use App\Enums\Category;
use App\Enums\DepartureReason;
use App\Legacy\DateText;
use App\Legacy\Importer;
use App\Legacy\Maps\MemberMap;
use App\Legacy\MemberEmails;
use App\Legacy\Run;
use App\Legacy\TableSync;
use App\Models\FeeCategory;
use App\Models\Member;
use App\Models\ServiceAward;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

/**
 * Members (spec #1114, #1123): every row of Legacy's `Members` table becomes a v2 Member, past
 * Members, the Deceased and Donors included. A Member is found again by MemberID, never by
 * email, so an address Records changes in Legacy lands on the same Member.
 *
 * The import owns the Legacy-sourced fields of the Member record (ADR-0038 §13): identity,
 * contact, address, Category and the Records fields. Everything else is v2's and survives each
 * run: the password, the remember token, `super_tier`, `support_operator`, the locale, the last
 * sign-in and the photo.
 *
 * v2 allows an email once, so {@see MemberEmails::assign()} decides which row keeps a shared
 * address. Legacy keeps dates and years as free text; {@see DateText} parses the known shapes
 * and the rest is left empty with a warning.
 */
final class MemberImporter implements Importer
{
    public const SOURCE = 'Members';

    /** The `members` columns the import owns. */
    public const OWNED = [
        'first_name', 'last_name', 'email', 'no_email',
        'phone', 'alternate_phone', 'business_phone',
        'address_street', 'address_city', 'address_province', 'address_postal_code', 'address_country',
        'category', 'departure_reason', 'status_date', 'personal_data_removed_at',
        'membership_number', 'membership_expiry', 'membership_lifetime',
        'amount_paid', 'paid_through_year', 'fee_category',
        'entry_year', 'service_awards', 'last_award_year', 'next_award_year', 'other_awards',
        'emergency_contact', 'emergency_contact_number', 'newsletter_opt_in',
        'code_of_conduct_year', 'renewal_year', 'renewal_status',
        'renewal_placements', 'renewal_other', 'record_form_placements', 'record_form_other',
        'mentor_name', 'volunteer_experience', 'past_experience', 'education', 'notes',
        'photo_public',
    ];

    private Run $run;

    /** @var array<string, string> a fee category's lowercase code or name => its v2 code */
    private array $feeCategories = [];

    /** @var array<int, string> a Service award's years => its v2 code */
    private array $serviceAwards = [];

    private ?string $unusablePassword = null;

    /**
     * The v2 Member a Legacy MemberID names, for every importer whose rows point at a Member.
     * Legacy writes 0 (or nothing) for "no Member": that is null and never looked up. A MemberID
     * this run did not import, because Legacy deleted that Member, is null too.
     */
    public static function memberId(Run $run, int|string|null $legacyId): ?int
    {
        $legacyId = (int) $legacyId;

        return $legacyId === 0 ? null : $run->idOf(Member::class, self::SOURCE, $legacyId);
    }

    public function import(Run $run): void
    {
        $this->run = $run;
        $this->loadReferenceLists();

        $members = $run->sync(Member::class, self::OWNED);
        $rows = $run->legacy->rows($run->legacy->table(self::SOURCE)->orderBy('MemberID'))->all();

        $assigned = MemberEmails::assign($rows);

        foreach ($assigned['conflicts'] as $email => $memberIds) {
            $run->error('members', "The sign-in rows of different people share the email {$email} (MemberIDs ".implode(', ', $memberIds).'): each imported with no email.');
        }

        $this->releaseEmails($members, $assigned['emails']);

        foreach ($rows as $row) {
            $members->put(
                self::SOURCE,
                $row->MemberID,
                owned: $this->owned($row, $assigned['emails'][(int) $row->MemberID]),
                onInsert: ['password' => $this->unusablePassword ??= Hash::make(Str::random(64))],
            );
        }
    }

    /**
     * Clear every v2 email that this run gives to another row, or to none. v2 allows an address
     * once, and the rows are saved one at a time, so an address that moves from one Member to
     * another must leave the first before it reaches the second. A Member made in v2 loses
     * theirs too: the run deletes that Member at its end.
     *
     * @param  array<int, ?string>  $emails  by MemberID
     */
    private function releaseEmails(TableSync $members, array $emails): void
    {
        $keeps = [];

        foreach ($emails as $memberId => $email) {
            $id = $members->knownId(self::SOURCE, $memberId);

            if ($id !== null) {
                $keeps[$id] = $email;
            }
        }

        $release = [];

        foreach (Member::query()->whereNotNull('email')->toBase()->pluck('email', 'id') as $id => $email) {
            if (($keeps[$id] ?? null) !== $email) {
                $release[] = $id;
            }
        }

        foreach (array_chunk($release, Run::BATCH) as $ids) {
            Member::query()->toBase()->whereIn('id', $ids)->update(['email' => null]);
        }
    }

    /**
     * The owned columns of one Legacy row.
     *
     * @return array<string, mixed>
     */
    private function owned(object $row, ?string $email): array
    {
        [$category, $reason, $statusDate] = $this->category($row);
        [$expiry, $lifetime] = $this->expiry($row);

        return [
            'first_name' => trim((string) $row->First_Name),
            'last_name' => trim((string) $row->Last_Name),
            'email' => $email,
            // A Member with no address is one the mail cannot reach: Member's saving hook says so too.
            'no_email' => $email === null,
            'phone' => self::text($row->Primary_Phone),
            'alternate_phone' => self::text($row->Alternate_Phone),
            'business_phone' => self::text($row->Bus_Phone),
            'address_street' => self::text($row->Street),
            'address_city' => self::text($row->City),
            'address_province' => self::text($row->Prov_State),
            'address_postal_code' => self::text($row->Postal_Zip_Code),
            'address_country' => self::text($row->Country),
            'category' => $category,
            'departure_reason' => $reason,
            'status_date' => $statusDate,
            'personal_data_removed_at' => $this->personalDataRemovedAt($row, $statusDate),
            'membership_number' => self::text($row->Museum_ID),
            'membership_expiry' => $expiry,
            'membership_lifetime' => $lifetime,
            'amount_paid' => $row->Amount_Paid === null ? null : number_format((float) $row->Amount_Paid, 2, '.', ''),
            'paid_through_year' => $this->year($row, 'Fees_Year'),
            'fee_category' => $this->feeCategory($row->Fees_Category),
            'entry_year' => $this->year($row, 'Entry_Year'),
            'service_awards' => $this->serviceAwards($row),
            'last_award_year' => $this->year($row, 'Last_Award'),
            'next_award_year' => $this->year($row, 'Next_Svc_Award'),
            'other_awards' => self::text($row->Other_Awards),
            'emergency_contact' => self::text($row->Emergency_Contact),
            'emergency_contact_number' => self::text($row->Emergency_Contact_Number),
            'newsletter_opt_in' => match (strtolower(trim((string) $row->Email_1st_Magnitude))) {
                'yes' => true,
                'no' => false,
                default => null,
            },
            'code_of_conduct_year' => $this->year($row, 'CodeOfConduct_Year'),
            'renewal_year' => $this->year($row, 'Renewal_Year'),
            'renewal_status' => self::text($row->Renewal_Status),
            'renewal_placements' => self::text($row->Renewal_Committees),
            'renewal_other' => self::text($row->Renewal_Other),
            'record_form_placements' => self::text($row->RecordForm_Committees),
            'record_form_other' => self::text($row->RecordForm_Other),
            'mentor_name' => self::text($row->Mentor),
            // v2 keeps one text for each; Legacy splits them into current and past.
            'volunteer_experience' => self::lines($row->Current_Volunteer_Experience, $row->Past_Volunteer_Experience),
            'past_experience' => self::lines($row->Current_Paid_Experience, $row->Past_Paid_Experience),
            'education' => self::text($row->Education),
            'notes' => self::text($row->Comments),
            'photo_public' => (int) $row->PhotoPublic === 1,
        ];
    }

    /**
     * The Member's Category, departure reason and status date.
     *
     * Legacy's `Category` column holds the code Legacy itself computed from the history. A code
     * that names no Category (a Member left half-way through Reinstate, or a code the map does
     * not know) falls back on v2's own rule (ADR-0038 §4): the newest history entry that names
     * a Category. With none, the Member imports as Withdrawn, which has no access.
     *
     * @return array{Category, ?DepartureReason, ?string}
     */
    private function category(object $row): array
    {
        $statusDate = $this->date($row, 'Status_Date');
        $known = MemberMap::category($row->Category);

        if ($known !== null) {
            return [...$known, $statusDate];
        }

        $history = $this->run->legacy->table('MembersCategoryHistory')
            ->where('MemberID', $row->MemberID)
            ->orderByDesc('YYYYMMDD')
            ->orderByDesc('ID')
            ->get();

        foreach ($history as $entry) {
            $named = MemberMap::category($entry->CategoryCode);

            if ($named !== null) {
                if (! MemberMap::isReinstate($row->Category)) {
                    $this->warn($row, "Category \"{$row->Category}\" is not known: imported as the newest Category in the history.");
                }

                return [...$named, DateText::date((string) $entry->YYYYMMDD)];
            }
        }

        $this->warn($row, "Category \"{$row->Category}\" is not a Category and the history names none: imported as Withdrawn.");

        return [Category::Withdrawn, null, $statusDate];
    }

    /**
     * The ROM membership expiry and whether the membership is for life. `Life` is not a date.
     *
     * @return array{?string, bool}
     */
    private function expiry(object $row): array
    {
        if (in_array(strtolower(trim((string) $row->Expiry_Date)), ['life', 'lifetime'], true)) {
            return [null, true];
        }

        return [$this->date($row, 'Expiry_Date'), false];
    }

    /**
     * When the personal data was removed (ADR-0038 §6): set for Legacy's "expired retired"
     * group, which only Remove personal data ever puts a Member in. Legacy does not record the
     * day, so the row's last update stands in. It is a TIMESTAMP, which the connection reads in
     * UTC.
     */
    private function personalDataRemovedAt(object $row, ?string $statusDate): ?CarbonImmutable
    {
        if (strtoupper(trim((string) $row->Category_Group)) !== MemberMap::PAST_GROUP) {
            return null;
        }

        try {
            if (! DateText::isBlank((string) $row->Last_Update)) {
                return CarbonImmutable::parse((string) $row->Last_Update, 'UTC');
            }
        } catch (Throwable) {
            // Not a timestamp: fall through to the status date.
        }

        return CarbonImmutable::parse($statusDate ?? '2000-01-01', 'UTC');
    }

    /**
     * The fee category as v2 names it: the code of the v2 fee category with that code or name.
     * Legacy holds either, and other text too, which stays as it is.
     */
    private function feeCategory(?string $text): ?string
    {
        $text = self::text($text);

        return $text === null ? null : ($this->feeCategories[strtolower($text)] ?? $text);
    }

    /**
     * The Service awards as v2's codes, lowest first. Legacy types them as free text (`5 yr, 10
     * yr.`, `15 year; 20 yr pin`); a part that is not a v2 Service award is left out and listed.
     *
     * @return list<string>|null
     */
    private function serviceAwards(object $row): ?array
    {
        $awards = [];
        $unknown = [];

        foreach (preg_split('/[,;]/', (string) $row->Service_Awards) ?: [] as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $isAward = preg_match('/^(\d{1,2})\s*(?:y|yr|yrs|year|years)?\.?(?:\s+(?:pin|plaque|cert|scroll)\b.*)?$/i', $part, $parts) === 1;

            if ($isAward && isset($this->serviceAwards[(int) $parts[1]])) {
                $awards[(int) $parts[1]] = $this->serviceAwards[(int) $parts[1]];
            } else {
                $unknown[] = $part;
            }
        }

        if ($unknown !== []) {
            $this->warn($row, 'Service_Awards "'.implode('", "', $unknown).'" is not a Service award: left out.');
        }

        ksort($awards);

        return $awards === [] ? null : array_values($awards);
    }

    /** A date field: empty stays empty, a known shape parses, anything else is null and a warning. */
    private function date(object $row, string $field): ?string
    {
        $text = (string) $row->{$field};

        if (DateText::isBlank($text)) {
            return null;
        }

        $date = DateText::date($text);

        if ($date === null) {
            $this->warn($row, "{$field} \"".trim($text).'" is not a date: left empty.');
        }

        return $date;
    }

    /** A year field, on the same terms as {@see date()}. */
    private function year(object $row, string $field): ?int
    {
        $text = (string) $row->{$field};

        if (DateText::isBlank($text)) {
            return null;
        }

        $year = DateText::year($text);

        if ($year === null) {
            $this->warn($row, "{$field} \"".trim($text).'" is not a year: left empty.');
        }

        return $year;
    }

    private function warn(object $row, string $message): void
    {
        $this->run->warn('members', "Member {$row->MemberID}: {$message}");
    }

    private function loadReferenceLists(): void
    {
        foreach (FeeCategory::query()->get(['code', 'name']) as $fee) {
            $this->feeCategories[strtolower($fee->name)] = $fee->code;
        }

        foreach (FeeCategory::query()->pluck('code') as $code) {
            $this->feeCategories[strtolower($code)] = $code;
        }

        $this->serviceAwards = ServiceAward::query()->pluck('code', 'years')->all();
    }

    /** Legacy text as v2 keeps it: trimmed, and null when there is none. */
    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }

    /** Several Legacy texts as one, each on its own lines. */
    private static function lines(?string ...$texts): ?string
    {
        return self::text(implode("\n", array_filter(array_map(self::text(...), $texts))));
    }
}
