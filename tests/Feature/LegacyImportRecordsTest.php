<?php

use App\Enums\ApplicantStatus;
use App\Enums\DepartureReason;
use App\Enums\LegacyImportStatus;
use App\Legacy\Importers\SignInImporter;
use App\Models\Applicant;
use App\Models\ApplicantCode;
use App\Models\LegacyImportRun;
use App\Models\Member;
use App\Models\RenewalSetting;
use App\Models\SavedQuery;
use App\Models\SignIn;
use App\Support\SavedQueries\SavedQueryRunner;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\LegacyFixture;

/*
 * The Records office in the nightly Legacy import (spec #1114, #1126): Applicants, the applicant
 * code, the renewal settings, Saved queries and the sign-in log, tested through `legacy:import`
 * on the fixture Legacy schema ({@see LegacyFixture}).
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
});

/** The latest run's report. */
function recordsRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

/**
 * The messages of the latest run's problems at that level, for one area.
 *
 * @return list<string>
 */
function recordsProblems(string $level, string $area): array
{
    return array_values(array_column(
        array_filter(recordsRun()->problemsOf($level), fn (array $problem) => $problem['area'] === $area),
        'message',
    ));
}

it('imports an Applicant with their intake state, mentor, placement and the Member they became', function () {
    LegacyFixture::member(['MemberID' => 50, 'First_Name' => 'Mia', 'Last_Name' => 'Mentor']);
    LegacyFixture::member(['MemberID' => 60, 'First_Name' => 'Ann', 'Last_Name' => 'Applicant', 'Category' => 'Prov']);

    LegacyFixture::applicant([
        'ID' => 7, 'Status' => 'Placed', 'First_Name' => ' Ann', 'Last_Name' => 'Applicant', 'EMail' => 'ann@example.com',
        'Primary_Phone' => '416-555-0101', 'Alternate_Phone' => '', 'Street' => '1 Main St', 'City' => 'Toronto',
        'Prov_State' => 'ON', 'Postal_Zip_Code' => 'M5S 2C6', 'Museum_ID' => 'R12345', 'Expiry_Date' => 'Nov. 11, 2027',
        'Emergency_Contact' => 'Bob', 'Emergency_Contact_Number' => '416-555-0199', 'Placement' => 'gi',
        'Mentor' => 'Mia Mentor', 'MentorID' => 50, 'MemberID' => 60, 'Status_Date' => '2026-10-25',
        'Add_Date' => '2026-04-07', 'Entry_Year' => '2026', 'Comments' => '2026-05-06: Met Ann.',
        'Past_Paid_Experience' => 'Teacher', 'Past_Volunteer_Experience' => 'Library', 'Education' => 'BA',
        'First_Language' => 'English French(r)', 'Other_Languages_Spoken' => 'Hindi(srw)',
    ]);

    $this->artisan('legacy:import')->assertSuccessful();

    $ann = Applicant::sole();
    expect($ann->first_name)->toBe('Ann')
        ->and($ann->last_name)->toBe('Applicant')
        ->and($ann->email)->toBe('ann@example.com')
        ->and($ann->phone)->toBe('416-555-0101')
        ->and($ann->alternate_phone)->toBeNull()
        ->and($ann->address_city)->toBe('Toronto')
        ->and($ann->address_country)->toBe('Canada')
        ->and($ann->membership_number)->toBe('R12345')
        ->and($ann->membership_expiry->toDateString())->toBe('2027-11-11')
        ->and($ann->membership_lifetime)->toBeFalse()
        ->and($ann->emergency_contact)->toBe('Bob')
        ->and($ann->emergency_contact_number)->toBe('416-555-0199')
        ->and($ann->status)->toBe(ApplicantStatus::Placed)
        ->and($ann->status_date->toDateString())->toBe('2026-10-25')
        ->and($ann->departure_reason)->toBeNull()
        ->and($ann->placementGroup->slug)->toBe('gallery-interpreters')
        ->and($ann->mentor->last_name)->toBe('Mentor')
        ->and($ann->member->first_name)->toBe('Ann')
        ->and($ann->applied_on->toDateString())->toBe('2026-04-07')
        ->and($ann->entry_year)->toBe(2026)
        ->and($ann->notes)->toBe('2026-05-06: Met Ann.')
        ->and($ann->past_experience)->toBe('Teacher')
        ->and($ann->volunteer_experience)->toBe('Library')
        ->and($ann->education)->toBe('BA')
        ->and($ann->languages->mapWithKeys(fn ($l) => [$l->language_code => [$l->speaks, $l->reads, $l->writes]])->all())
        ->toEqual(['en' => [true, true, true], 'fr' => [false, true, false], 'Hindi' => [true, true, true]])
        ->and(recordsRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(recordsRun()->counts['applicants'])->toBe(['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);
});

it('maps each Legacy applicant status, and an incomplete reason to a departure reason', function (string $legacy, ApplicantStatus $status) {
    LegacyFixture::applicant(['First_Name' => 'A', 'Last_Name' => 'B', 'Status' => $legacy, 'Why_if_Incomplete' => $legacy === 'Incomplete' ? 'W-Sched' : '']);

    $this->artisan('legacy:import')->assertSuccessful();

    $applicant = Applicant::sole();
    expect($applicant->status)->toBe($status)
        ->and($applicant->departure_reason)->toBe($legacy === 'Incomplete' ? DepartureReason::Schedule : null);
})->with([
    ['New', ApplicantStatus::New],
    ['Assigned', ApplicantStatus::AssignedForInterview],
    ['Accepted', ApplicantStatus::Accepted],
    ['Placed', ApplicantStatus::Placed],
    ['YellowCardOK', ApplicantStatus::YellowCardCompleted],
    ['Active', ApplicantStatus::ReadyToGoActive],
    ['Incomplete', ApplicantStatus::Incomplete],
]);

it('leaves out what does not parse or points nowhere, with a warning for the text', function () {
    LegacyFixture::applicant([
        'ID' => 9, 'First_Name' => 'Al', 'Last_Name' => 'Odd', 'Status' => 'Maybe', 'Placement' => 'nowhere',
        'Expiry_Date' => 'probably Sept', 'MentorID' => 999, 'MemberID' => 998, 'Why_if_Incomplete' => 'Z-Why',
    ]);

    $this->artisan('legacy:import')->assertSuccessful();

    $al = Applicant::sole();
    expect($al->status)->toBe(ApplicantStatus::New)
        ->and($al->placement_group_id)->toBeNull()
        ->and($al->membership_expiry)->toBeNull()
        ->and($al->mentor_id)->toBeNull()
        ->and($al->member_id)->toBeNull()
        ->and($al->departure_reason)->toBeNull()
        ->and(recordsProblems('warning', 'applicants'))->toBe([
            'Applicant 9: Expiry_Date "probably Sept" is not a date: left empty.',
            'Applicant 9: Status "Maybe" is not an applicant status: imported as New.',
            'Applicant 9: Why_if_Incomplete "Z-Why" is not a departure reason: left empty.',
            'Applicant 9: Placement "nowhere" is not a committee: left empty.',
        ]);
});

it('reads a month/day/year expiry only when the day says which is which', function () {
    LegacyFixture::applicant(['ID' => 1, 'First_Name' => 'A', 'Last_Name' => 'Us', 'Expiry_Date' => '09/30/2020']);
    LegacyFixture::applicant(['ID' => 2, 'First_Name' => 'B', 'Last_Name' => 'Uk', 'Expiry_Date' => '30/09/2020']);
    LegacyFixture::applicant(['ID' => 3, 'First_Name' => 'C', 'Last_Name' => 'Either', 'Expiry_Date' => '08/09/2020']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Applicant::orderBy('id')->get()->map(fn (Applicant $a) => $a->membership_expiry?->toDateString())->all())
        ->toBe(['2020-09-30', '2020-09-30', null])
        ->and(recordsProblems('warning', 'applicants'))->toBe(['Applicant 3: Expiry_Date "08/09/2020" is not a date: left empty.']);
});

it('imports a lifetime ROM membership', function () {
    LegacyFixture::applicant(['First_Name' => 'L', 'Last_Name' => 'Life', 'Expiry_Date' => 'Life']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Applicant::sole()->membership_lifetime)->toBeTrue()
        ->and(Applicant::sole()->membership_expiry)->toBeNull();
});

it('finds an Applicant again by its Legacy ID, rewrites what Legacy changed, keeps v2 authorship and deletes what Legacy deleted', function () {
    LegacyFixture::member(['MemberID' => 50, 'First_Name' => 'Mia', 'Last_Name' => 'Mentor']);
    LegacyFixture::applicant(['ID' => 1, 'First_Name' => 'Ann', 'Last_Name' => 'One', 'First_Language' => 'English']);
    LegacyFixture::applicant(['ID' => 2, 'First_Name' => 'Ben', 'Last_Name' => 'Two']);

    $this->artisan('legacy:import')->assertSuccessful();
    $this->artisan('legacy:import')->assertSuccessful();

    expect(recordsRun()->counts['applicants'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2])
        ->and(recordsRun()->counts['applicant_languages'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1]);

    $ann = Applicant::where('last_name', 'One')->sole();
    $ann->forceFill(['updated_by' => Member::sole()->id])->save();
    Applicant::factory()->create(['last_name' => 'Born in v2']);

    LegacyFixture::table('Applicants')->where('ID', 1)->update(['Last_Name' => 'Uno', 'Status' => 'Accepted']);
    LegacyFixture::table('Applicants')->where('ID', 2)->delete();

    $this->artisan('legacy:import --allow-mass-delete')->assertSuccessful();

    $ann->refresh();
    expect(Applicant::pluck('last_name')->all())->toBe(['Uno'])
        ->and($ann->status)->toBe(ApplicantStatus::Accepted)
        ->and($ann->updated_by)->toBe(Member::sole()->id)
        ->and(recordsRun()->counts['applicants'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 2, 'unchanged' => 0]);
});

it('imports the applicant code and the active renewal settings, onto the settings rows v2 already has', function () {
    $code = ApplicantCode::create(['code' => 'V2CODE', 'published' => false]);
    $renewal = RenewalSetting::create(['show_renewal' => false, 'external_addresses' => ['records@rom.on.ca']]);

    LegacyFixture::insert('ApplicantsControl', ['ID' => 1, 'publish' => 1, 'promocode' => ' ROM26 ', 'Expiry_Date' => '2027-02-28']);
    LegacyFixture::insert('MembersRenewalControl', ['ID' => 3, 'Year_Starting_In' => 2019, 'Active' => 0]);
    LegacyFixture::insert('MembersRenewalControl', [
        'ID' => 10, 'Show_Renewal_(1/0)' => 1, 'Year_Starting_In' => 2026, 'Active_Sent_(Y-M-D)' => '2026-04-01',
        'Active_Message_1' => 'Dear DMV Member,', 'Active_Message_2' => 'A reminder.', 'Sustaining_Sent' => '2026-04-07',
        'Sustaining_Message_1' => 'Dear Sustaining Member,', 'Sustaining_Message_2' => '', 'Active' => 1,
    ]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ApplicantCode::sole()->id)->toBe($code->id)
        ->and(ApplicantCode::current()->code)->toBe('ROM26')
        ->and(ApplicantCode::current()->published)->toBeTrue()
        ->and(ApplicantCode::current()->expires_on->toDateString())->toBe('2027-02-28');

    $settings = RenewalSetting::sole();
    expect($settings->id)->toBe($renewal->id)
        ->and($settings->show_renewal)->toBeTrue()
        ->and($settings->renewal_year)->toBe(2026)
        ->and($settings->active_send_date->toDateString())->toBe('2026-04-01')
        ->and($settings->sustaining_send_date->toDateString())->toBe('2026-04-07')
        ->and($settings->active_message_1)->toBe('Dear DMV Member,')
        ->and($settings->active_message_2)->toBe('A reminder.')
        ->and($settings->sustaining_message_1)->toBe('Dear Sustaining Member,')
        ->and($settings->sustaining_message_2)->toBeNull()
        // v2's own: the external addresses wait for the Records Chair (ADR-0038 §14.5).
        ->and($settings->external_addresses)->toBe(['records@rom.on.ca'])
        ->and(recordsRun()->status)->toBe(LegacyImportStatus::Clean);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(recordsRun()->counts['applicant_codes'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1])
        ->and(recordsRun()->counts['renewal_settings'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1]);
});

it('makes the settings rows when v2 has none', function () {
    LegacyFixture::insert('ApplicantsControl', ['ID' => 1, 'publish' => 0, 'promocode' => '/', 'Expiry_Date' => '2014-02-28']);
    LegacyFixture::insert('MembersRenewalControl', ['ID' => 10, 'Year_Starting_In' => 2026, 'Active_Sent_(Y-M-D)' => 'soon']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ApplicantCode::sole()->published)->toBeFalse()
        ->and(ApplicantCode::sole()->code)->toBe('/')
        ->and(RenewalSetting::sole()->renewal_year)->toBe(2026)
        ->and(RenewalSetting::sole()->active_send_date)->toBeNull()
        ->and(RenewalSetting::sole()->external_addresses)->toBe([])
        ->and(recordsProblems('warning', 'renewal_settings'))->toBe(['Renewal settings 10: Active_Sent_(Y-M-D) "soon" is not a date: left empty.']);
});

it('translates a Saved query into v2 clauses, and it runs in v2', function () {
    LegacyFixture::member(['MemberID' => 1, 'First_Name' => 'Ann', 'Last_Name' => 'Late', 'Category' => 'Active', 'Fees_Year' => '2025', 'EMail' => 'ann@example.com']);
    LegacyFixture::member(['MemberID' => 2, 'First_Name' => 'Ben', 'Last_Name' => 'Paid', 'Category' => 'Active', 'Fees_Year' => '2026']);
    LegacyFixture::member(['MemberID' => 3, 'First_Name' => 'Cy', 'Last_Name' => 'Sust', 'Category' => 'Sust', 'Fees_Year' => '2025']);

    LegacyFixture::savedQuery([
        'ID' => 525, 'Name' => 'Renewals not paid ',
        'selectFields' => 'dmv_Members.First_Name,dmv_Members.Last_Name,dmv_Members.EMail,dmv_Members.Fees_Year',
        'whereClauseParts' => '^dmv_Members.Fees_Year^<^2026~AND^dmv_Members.Category^=^Active',
        'orderBy' => 'First_Name',
    ]);

    $this->artisan('legacy:import')->assertSuccessful();

    $query = SavedQuery::sole();
    expect($query->name)->toBe('Renewals not paid')
        ->and($query->clauses)->toBe([
            ['source' => 'member', 'field' => 'paid_through_year', 'operator' => 'less_than', 'value' => '2026'],
            ['source' => 'member', 'field' => 'category', 'operator' => 'is', 'value' => 'active'],
        ])
        ->and($query->conjunction)->toBe('and')
        ->and($query->sort)->toBe('first_name')
        ->and($query->output_columns)->toBe(['first_name', 'last_name', 'email', 'paid_through_year'])
        ->and(recordsRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(app(SavedQueryRunner::class)->rows($query))->toBe([
            ['id' => Member::where('last_name', 'Late')->value('id'), 'cells' => [
                'first_name' => 'Ann', 'last_name' => 'Late', 'email' => 'ann@example.com', 'paid_through_year' => '2025',
            ]],
        ]);

    $this->artisan('legacy:import')->assertSuccessful();
    expect(recordsRun()->counts['saved_queries'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1]);
});

it('translates what a Legacy clause means into the v2 operator and value', function (string $parts, array $clauses, string $conjunction = 'and') {
    LegacyFixture::savedQuery(['ID' => 1, 'whereClauseParts' => $parts]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(SavedQuery::sole()->clauses)->toBe($clauses)
        ->and(SavedQuery::sole()->conjunction)->toBe($conjunction);
})->with([
    'a code, either case' => ['^dmv_Members.Category^=^HON', [['source' => 'member', 'field' => 'category', 'operator' => 'is', 'value' => 'honourary']]],
    'contains naming one code' => [
        '^dmv_Members.Category^LIKE^!Sust!~OR^dmv_Members.Category^NOT LIKE^!LOA!',
        [
            ['source' => 'member', 'field' => 'category', 'operator' => 'is', 'value' => 'sustaining'],
            ['source' => 'member', 'field' => 'category', 'operator' => 'is_not', 'value' => 'loa'],
        ],
        'or',
    ],
    'a Category group' => ['^dmv_Members.Category_Group^LIKE^!R!', [['source' => 'member', 'field' => 'category_group', 'operator' => 'is', 'value' => 'resigned']]],
    'text' => [
        '^dmv_Members.Last_Name^<>^x~AND^dmv_Members.EMail^NOT LIKE^!@noemail!~AND^dmv_Members.Past_Paid_Experience^LIKE^!Marketing!',
        [
            ['source' => 'member', 'field' => 'last_name', 'operator' => 'is_not', 'value' => 'x'],
            ['source' => 'member', 'field' => 'email', 'operator' => 'not_contains', 'value' => '@noemail'],
            ['source' => 'member', 'field' => 'past_experience', 'operator' => 'contains', 'value' => 'Marketing'],
        ],
    ],
    'a year that contains the year' => ['^dmv_Members.Fees_Year^LIKE^!2026!', [['source' => 'member', 'field' => 'paid_through_year', 'operator' => 'is', 'value' => '2026']]],
    'a date and yes or no' => [
        '^dmv_Members.Status_Date^>^2024-12-31~AND^dmv_Members.Email_1st_Magnitude^LIKE^!yes!',
        [
            ['source' => 'member', 'field' => 'status_date', 'operator' => 'greater_than', 'value' => '2024-12-31'],
            ['source' => 'member', 'field' => 'newsletter_opt_in', 'operator' => 'is', 'value' => 'yes'],
        ],
    ],
    'Category history' => [
        '^dmv_MembersCategoryHistory.CategoryCode^=^Sust~AND^dmv_MembersCategoryHistory.YYYYMMDD^>^2025-04-30',
        [
            ['source' => 'category_history', 'field' => 'category', 'operator' => 'is', 'value' => 'sustaining'],
            ['source' => 'category_history', 'field' => 'date', 'operator' => 'greater_than', 'value' => '2025-04-30'],
        ],
    ],
    'a board position' => ['^dmv_MembersBoardPositions.Position^LIKE^!Chair!', [['source' => 'board_position', 'field' => 'position', 'operator' => 'contains', 'value' => 'Chair']]],
    'a committee named by one Group' => ['^dmv_MembersCommittees.Committee^LIKE^!Guides du!', [['source' => 'membership', 'field' => 'group', 'operator' => 'is', 'value' => 'guides-du-rom']]],
    'no clause' => ['', []],
]);

it('skips a Saved query that does not translate, with a warning', function (string $parts, string $reason) {
    LegacyFixture::savedQuery(['ID' => 7, 'Name' => 'Odd one', 'whereClauseParts' => $parts]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(SavedQuery::count())->toBe(0)
        ->and(recordsProblems('warning', 'saved_queries'))->toBe(["Saved query 7 \"Odd one\": {$reason}: not imported."]);
})->with([
    'AND and OR mixed' => ['^dmv_Members.Category_Group^=^R~AND^dmv_Members.Status_Date^>^2024-12-31~OR^dmv_Members.Category_Group^=^W', 'it mixes AND and OR'],
    'a field v2 does not have' => ['^dmv_Members.First_Language^LIKE^!Fr!', 'v2 has no field for dmv_Members.First_Language'],
    'a secret' => ['^dmv_Members.Museum_ID^LIKE^!DUM!', 'v2 has no field for dmv_Members.Museum_ID'],
    'a code that is not one' => ['^dmv_Members.Category^<>^R', 'dmv_Members.Category <> "R" does not translate'],
    'contains naming several codes' => ['^dmv_Members.Category^LIKE^!Active!', 'dmv_Members.Category LIKE "!Active!" does not translate'],
    'not a date' => ['^dmv_Members.Status_Date^>^2020', 'dmv_Members.Status_Date > "2020" does not translate'],
    'a committee no Group names' => ['^dmv_MembersCommittees.Committee^<>^x', 'dmv_MembersCommittees.Committee <> "x" does not translate'],
    'committee years' => ['^dmv_MembersCommittees.Years^LIKE^!24!', 'v2 has no field for dmv_MembersCommittees.Years'],
]);

it('imports a Saved query without the columns v2 does not show, and says so', function () {
    LegacyFixture::savedQuery([
        'ID' => 403, 'Name' => 'Admin Members',
        'selectFields' => 'dmv_Members.First_Name,dmv_Members.Last_Name,dmv_Members.Museum_ID,dmv_Members.Bus_Phone,dmv_Members.Category_Group,dmv_Members.Age_Range,dmv_MembersCategoryHistory.CategoryCode',
        'whereClauseParts' => '^dmv_Members.Category_Group^=^A',
        'orderBy' => 'Age_Range',
    ]);

    $this->artisan('legacy:import')->assertSuccessful();

    // The membership number is a sign-in secret, never output (ADR-0038 §14.4): left out with no warning.
    expect(SavedQuery::sole()->output_columns)->toBe(['first_name', 'last_name', 'business_phone', 'category', 'category_history'])
        ->and(SavedQuery::sole()->sort)->toBe('last_name')
        ->and(recordsProblems('warning', 'saved_queries'))->toBe([
            'Saved query 403 "Admin Members": imported without the column dmv_Members.Age_Range, and sorted by last name, not Age_Range.',
        ]);
});

it('deletes a Saved query Legacy deleted, or that no longer translates', function () {
    LegacyFixture::savedQuery(['ID' => 1, 'whereClauseParts' => '^dmv_Members.Entry_Year^=^2021']);
    LegacyFixture::savedQuery(['ID' => 2, 'whereClauseParts' => '^dmv_Members.Entry_Year^=^2022']);

    $this->artisan('legacy:import')->assertSuccessful();
    LegacyFixture::table('MembersQueries')->where('ID', 1)->delete();
    LegacyFixture::table('MembersQueries')->where('ID', 2)->update(['whereClauseParts' => '^dmv_Members.Age_Range^=^60']);
    $this->artisan('legacy:import --allow-mass-delete')->assertSuccessful();

    expect(SavedQuery::count())->toBe(0)
        ->and(recordsRun()->counts['saved_queries']['deleted'])->toBe(2);
});

it('imports the sign-in log as Member and time, leaves out committee switches, and keeps the sign-ins v2 wrote', function () {
    LegacyFixture::member(['MemberID' => 1, 'First_Name' => 'Ann', 'Last_Name' => 'One']);
    LegacyFixture::signIn(1, '2026-12-16 21:55:20', ['ipAddress' => '184.148.154.237', 'UserAgent' => 'Mozilla/5.0', 'newVersion' => 1]);
    LegacyFixture::signIn(1, '2026-12-16 21:55:40', ['user' => 'switch', 'committee' => 'outreach']);
    LegacyFixture::signIn(1, '2011-10-03 15:00:48');

    $this->artisan('legacy:import')->assertSuccessful();

    $ann = Member::sole();
    expect(SignIn::orderBy('signed_in_at')->get()->map(fn (SignIn $signIn) => [
        $signIn->member_id, $signIn->signed_in_at->utc()->toDateTimeString(), $signIn->ip, $signIn->user_agent,
    ])->all())->toBe([
        [$ann->id, '2011-10-03 15:00:48', null, null],
        [$ann->id, '2026-12-16 21:55:20', null, null],
    ])->and(recordsRun()->counts['sign_ins'])->toBe(['inserted' => 2, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    $v2 = SignIn::create(['member_id' => $ann->id, 'signed_in_at' => now(), 'ip' => '10.0.0.1', 'user_agent' => 'Firefox']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(SignIn::count())->toBe(3)
        ->and(SignIn::find($v2->id))->not->toBeNull()
        ->and(recordsRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(recordsRun()->counts['sign_ins'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2]);
});

it('fills a Member\'s last sign-in from the log, and never moves it back', function () {
    $this->travelTo('2026-12-17 12:00:00');
    LegacyFixture::member(['MemberID' => 1, 'First_Name' => 'Ann', 'Last_Name' => 'One']);
    LegacyFixture::member(['MemberID' => 2, 'First_Name' => 'Ben', 'Last_Name' => 'Two']);
    LegacyFixture::signIn(1, '2011-10-03 15:00:48');
    LegacyFixture::signIn(1, '2026-12-16 21:55:20');
    LegacyFixture::signIn(1, '2026-12-16 21:55:40', ['user' => 'switch', 'committee' => 'outreach']);

    $this->artisan('legacy:import')->assertSuccessful();

    $lastSignIn = fn (string $firstName) => Member::where('first_name', $firstName)->sole()->last_sign_in_at?->utc()->toDateTimeString();
    expect($lastSignIn('Ann'))->toBe('2026-12-16 21:55:20')
        ->and($lastSignIn('Ben'))->toBeNull()
        ->and(recordsRun()->counts['members.last_sign_in_at'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 0, 'unchanged' => 0]);

    // Ann signs in to v2 during Beta: the next run keeps it.
    Member::where('first_name', 'Ann')->sole()->forceFill(['last_sign_in_at' => now()])->save();
    $this->artisan('legacy:import')->assertSuccessful();

    expect($lastSignIn('Ann'))->toBe('2026-12-17 12:00:00')
        ->and(recordsRun()->counts['members.last_sign_in_at'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1]);

    // Then she signs in to Legacy, later.
    LegacyFixture::signIn(1, '2026-12-17 14:00:00');
    $this->artisan('legacy:import')->assertSuccessful();

    expect($lastSignIn('Ann'))->toBe('2026-12-17 14:00:00');
});

it('rewrites a sign-in Legacy changed and deletes one Legacy deleted', function () {
    LegacyFixture::member(['MemberID' => 1, 'First_Name' => 'Ann', 'Last_Name' => 'One']);
    LegacyFixture::member(['MemberID' => 2, 'First_Name' => 'Ben', 'Last_Name' => 'Two']);
    $first = LegacyFixture::signIn(1, '2026-01-01 10:00:00');
    $second = LegacyFixture::signIn(1, '2026-01-02 10:00:00');

    $this->artisan('legacy:import')->assertSuccessful();
    LegacyFixture::table('log')->where('ID', $first)->update(['userID' => 2]);
    LegacyFixture::table('log')->where('ID', $second)->delete();
    $this->artisan('legacy:import --allow-mass-delete')->assertSuccessful();

    expect(SignIn::sole()->member->first_name)->toBe('Ben')
        ->and(recordsRun()->counts['sign_ins'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 1, 'unchanged' => 0]);
});

it('stops a run that would delete most of the sign-in log', function () {
    LegacyFixture::member(['MemberID' => 1, 'First_Name' => 'Ann', 'Last_Name' => 'One']);
    LegacyFixture::signIn(1, '2026-01-01 10:00:00');
    LegacyFixture::signIn(1, '2026-01-02 10:00:00');

    $this->artisan('legacy:import')->assertSuccessful();
    LegacyFixture::table('log')->delete();
    $this->artisan('legacy:import')->assertFailed();

    expect(SignIn::count())->toBe(2)
        ->and(recordsRun()->status)->toBe(LegacyImportStatus::Failed);
});

it('reports the sign-ins of Members Legacy does not have, in one line', function () {
    LegacyFixture::member(['MemberID' => 1, 'First_Name' => 'Ann', 'Last_Name' => 'One']);
    LegacyFixture::signIn(1, '2026-01-01 10:00:00');
    LegacyFixture::signIn(77, '2026-01-01 11:00:00');
    LegacyFixture::signIn(77, '2026-01-01 12:00:00');
    LegacyFixture::signIn(5, '2026-01-01 13:00:00');

    $this->artisan('legacy:import')->assertSuccessful();

    expect(SignIn::count())->toBe(1)
        ->and(recordsProblems('warning', 'sign_ins'))->toBe(['3 log rows point at Members Legacy does not have (MemberIDs 5, 77): not imported.']);
});

it('reads the sign-in log in chunks', function () {
    LegacyFixture::member(['MemberID' => 1, 'First_Name' => 'Ann', 'Last_Name' => 'One']);
    $rows = array_map(fn (int $i) => ['userID' => 1, 'user' => 'ann', 'signin' => '2026-01-01 10:00:00'], range(1, SignInImporter::CHUNK + 1));

    foreach (array_chunk($rows, 200) as $chunk) {
        LegacyFixture::table('log')->insert($chunk);
    }

    $reads = 0;
    DB::connection('legacy')->listen(function ($query) use (&$reads) {
        if (preg_match('/from "?dmv_log"?/i', $query->sql) === 1) {
            $reads++;
        }
    });

    $this->artisan('legacy:import')->assertSuccessful();

    expect(SignIn::count())->toBe(SignInImporter::CHUNK + 1)
        ->and($reads)->toBeGreaterThan(1);
});
