<?php

namespace App\Legacy\Importers;

use App\Enums\ApplicantStatus;
use App\Enums\DepartureReason;
use App\Legacy\DateText;
use App\Legacy\Importer;
use App\Legacy\LanguageText;
use App\Legacy\Maps\MemberMap;
use App\Legacy\Run;
use App\Models\Applicant;
use App\Models\ApplicantLanguage;
use App\Models\Member;

/**
 * Applicants (spec #1114, #1126, ADR-0038 §8): every row of Legacy's `Applicants` table becomes
 * a v2 Applicant, found again by its ID, with its languages parsed as a Member's are. After
 * {@see MemberImporter}: an Applicant points at its mentor and at the Member it became.
 *
 * The import owns the Legacy-sourced fields (ADR-0038 §13). Who entered or last edited the
 * record is v2's. Legacy's interview date, comfort, reasons, times, skills and age range have no
 * v2 field (ADR-0038 § "Dropped").
 */
final class ApplicantImporter implements Importer
{
    public const SOURCE = 'Applicants';

    /** The `legacy_keys` source of a language row: it has no Legacy row of its own. */
    public const LANGUAGE = 'Applicants:language';

    public const OWNED = [
        'first_name', 'last_name', 'email', 'phone', 'alternate_phone', 'business_phone',
        'address_street', 'address_city', 'address_province', 'address_postal_code', 'address_country',
        'membership_number', 'membership_expiry', 'membership_lifetime',
        'emergency_contact', 'emergency_contact_number',
        'status', 'status_date', 'departure_reason', 'placement_group_id', 'mentor_id',
        'applied_on', 'entry_year', 'member_id', 'notes',
        'volunteer_experience', 'past_experience', 'education',
    ];

    public const LANGUAGE_OWNED = ['applicant_id', 'language_code', 'speaks', 'reads', 'writes'];

    /**
     * Legacy's status codes (`MembersApplicant_Status.Code`), lowercase. Its two `New` rows are
     * one status here.
     */
    private const STATUSES = [
        'new' => ApplicantStatus::New,
        'assigned' => ApplicantStatus::AssignedForInterview,
        'accepted' => ApplicantStatus::Accepted,
        'placed' => ApplicantStatus::Placed,
        'yellowcardok' => ApplicantStatus::YellowCardCompleted,
        'active' => ApplicantStatus::ReadyToGoActive,
        'incomplete' => ApplicantStatus::Incomplete,
    ];

    private Run $run;

    public function import(Run $run): void
    {
        $this->run = $run;

        $applicants = $run->sync(Applicant::class, self::OWNED);
        $languages = $run->sync(ApplicantLanguage::class, self::LANGUAGE_OWNED);
        $committees = GroupImporter::committeeIds($run);

        // v2 allows a language once per Applicant, so a row made in v2 is taken over, not doubled.
        $existing = [];

        foreach (ApplicantLanguage::query()->toBase()->get(['id', 'applicant_id', 'language_code']) as $language) {
            $existing["{$language->applicant_id}:".LanguageText::key($language->language_code)] = (int) $language->id;
        }

        foreach ($run->legacy->rows($run->legacy->table(self::SOURCE)->orderBy('ID')) as $row) {
            $id = $applicants->put(self::SOURCE, $row->ID, $this->owned($row, $committees));

            $parsed = LanguageText::parse($row->First_Language, $row->Other_Languages_Spoken);

            foreach ($parsed['languages'] as $code => $can) {
                $key = $row->ID.':'.LanguageText::key($code);
                $owned = ['applicant_id' => $id, 'language_code' => $code] + $can;
                $languageId = $existing["{$id}:".LanguageText::key($code)] ?? null;

                if ($languageId !== null && ! $languages->has(self::LANGUAGE, $key) && ! $languages->isKeyed($languageId)) {
                    $languages->adopt(self::LANGUAGE, $key, $languageId, $owned);
                } else {
                    $languages->put(self::LANGUAGE, $key, $owned);
                }
            }

            foreach ($parsed['unparsed'] as $text) {
                $this->warn($row, "the language text \"{$text}\" was not understood: left out.", 'applicant_languages');
            }
        }
    }

    /**
     * @param  array<string, int>  $committees  lowercase symbol => Group id
     * @return array<string, mixed>
     */
    private function owned(object $row, array $committees): array
    {
        $lifetime = in_array(strtolower(trim((string) $row->Expiry_Date)), ['life', 'lifetime'], true);

        return [
            'first_name' => trim((string) $row->First_Name),
            'last_name' => trim((string) $row->Last_Name),
            'email' => self::text($row->EMail),
            'phone' => self::text($row->Primary_Phone),
            'alternate_phone' => self::text($row->Alternate_Phone),
            'business_phone' => self::text($row->Bus_Phone),
            'address_street' => self::text($row->Street),
            'address_city' => self::text($row->City),
            'address_province' => self::text($row->Prov_State),
            'address_postal_code' => self::text($row->Postal_Zip_Code),
            'address_country' => self::text($row->Country),
            'membership_number' => self::text($row->Museum_ID),
            'membership_expiry' => $lifetime ? null : $this->date($row, 'Expiry_Date'),
            'membership_lifetime' => $lifetime,
            'emergency_contact' => self::text($row->Emergency_Contact),
            'emergency_contact_number' => self::text($row->Emergency_Contact_Number),
            'status' => $this->status($row),
            'status_date' => $this->date($row, 'Status_Date'),
            'departure_reason' => $this->reason($row),
            'placement_group_id' => $this->placement($row, $committees),
            'mentor_id' => $this->memberId($row->MentorID),
            // Legacy has always set Add_Date; should one be empty, the status date stands in.
            'applied_on' => DateText::date((string) $row->Add_Date) ?? $this->date($row, 'Status_Date', warn: false) ?? substr((string) $row->Last_Update, 0, 10),
            'entry_year' => $this->year($row),
            'member_id' => $this->memberId($row->MemberID),
            'notes' => self::text($row->Comments),
            'volunteer_experience' => self::text($row->Past_Volunteer_Experience),
            'past_experience' => self::text($row->Past_Paid_Experience),
            'education' => self::text($row->Education),
        ];
    }

    private function status(object $row): ApplicantStatus
    {
        $status = self::STATUSES[strtolower(trim((string) $row->Status))] ?? null;

        if ($status === null) {
            $this->warn($row, "Status \"{$row->Status}\" is not an applicant status: imported as New.");
        }

        return $status ?? ApplicantStatus::New;
    }

    /** Why an Applicant is incomplete: Legacy writes the departure codes Members use (`W-Sched`). */
    private function reason(object $row): ?DepartureReason
    {
        $text = trim((string) $row->Why_if_Incomplete);

        if ($text === '') {
            return null;
        }

        $reason = MemberMap::category($text)[1] ?? null;

        if ($reason === null) {
            $this->warn($row, "Why_if_Incomplete \"{$text}\" is not a departure reason: left empty.");
        }

        return $reason;
    }

    /** @param  array<string, int>  $committees */
    private function placement(object $row, array $committees): ?int
    {
        $symbol = strtolower(trim((string) $row->Placement));

        if ($symbol === '') {
            return null;
        }

        if (! isset($committees[$symbol])) {
            $this->warn($row, "Placement \"{$row->Placement}\" is not a committee: left empty.");
        }

        return $committees[$symbol] ?? null;
    }

    /** The imported Member, or null: 0 is nobody, and a Member Legacy deleted is nobody too. */
    private function memberId(mixed $legacyId): ?int
    {
        return (int) $legacyId === 0 ? null : $this->run->idOf(Member::class, MemberImporter::SOURCE, (int) $legacyId);
    }

    private function date(object $row, string $field, bool $warn = true): ?string
    {
        $text = (string) $row->{$field};

        if (DateText::isBlank($text)) {
            return null;
        }

        $date = DateText::date($text);

        if ($date === null && $warn) {
            $this->warn($row, "{$field} \"".trim($text).'" is not a date: left empty.');
        }

        return $date;
    }

    private function year(object $row): ?int
    {
        $text = (string) $row->Entry_Year;

        if (DateText::isBlank($text)) {
            return null;
        }

        $year = DateText::year($text);

        if ($year === null) {
            $this->warn($row, 'Entry_Year "'.trim($text).'" is not a year: left empty.');
        }

        return $year;
    }

    private function warn(object $row, string $message, string $area = 'applicants'): void
    {
        $this->run->warn($area, "Applicant {$row->ID}: {$message}");
    }

    private static function text(?string $text): ?string
    {
        $text = trim((string) $text);

        return $text === '' ? null : $text;
    }
}
