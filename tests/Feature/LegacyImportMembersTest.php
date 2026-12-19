<?php

use App\Enums\Category;
use App\Enums\DepartureReason;
use App\Enums\LegacyImportStatus;
use App\Models\BoardPosition;
use App\Models\CategoryChange;
use App\Models\FeeCategory;
use App\Models\LegacyImportRun;
use App\Models\Member;
use App\Models\MemberLanguage;
use App\Models\ServiceAward;
use App\Models\Skill;
use App\Models\SkillCategory;
use Illuminate\Support\Facades\Hash;
use Tests\Fixtures\LegacyFixture;

/*
 * Members in the nightly Legacy import (spec #1114, #1123), tested through `legacy:import` on the
 * fixture Legacy schema ({@see LegacyFixture}). Every Legacy Member row imports, found again by
 * its MemberID, and the import rewrites only the columns it owns.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
});

/** The one imported Member with that last name, or fail. */
function importedMember(string $lastName): Member
{
    return Member::where('last_name', $lastName)->sole();
}

/** The latest run's report. */
function lastRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

/**
 * The messages of the latest run's problems at that level, for one area.
 *
 * @return list<string>
 */
function problems(string $level, string $area = 'members'): array
{
    return array_values(array_column(
        array_filter(lastRun()->problemsOf($level), fn (array $problem) => $problem['area'] === $area),
        'message',
    ));
}

it('imports a Member with their name, contact details and address', function () {
    LegacyFixture::member([
        'MemberID' => 10, 'First_Name' => 'Ada ', 'Last_Name' => 'Byron', 'EMail' => ' Ada@Example.com',
        'Primary_Phone' => '416-555-0101', 'Alternate_Phone' => '', 'Bus_Phone' => '416-555-0199',
        'Street' => '100 Queen’s Park', 'City' => 'Toronto', 'Prov_State' => 'ON', 'Postal_Zip_Code' => 'M5S 2C6',
        'Country' => 'Canada', 'Category' => 'Active', 'Category_Group' => 'C',
    ]);

    $this->artisan('legacy:import')->assertSuccessful();

    $ada = importedMember('Byron');
    expect($ada->first_name)->toBe('Ada')
        ->and($ada->email)->toBe('ada@example.com')
        ->and($ada->no_email)->toBeFalse()
        ->and($ada->phone)->toBe('416-555-0101')
        ->and($ada->alternate_phone)->toBeNull()
        ->and($ada->business_phone)->toBe('416-555-0199')
        ->and($ada->address_street)->toBe('100 Queen’s Park')
        ->and($ada->address_city)->toBe('Toronto')
        ->and($ada->address_province)->toBe('ON')
        ->and($ada->address_postal_code)->toBe('M5S 2C6')
        ->and($ada->address_country)->toBe('Canada')
        ->and($ada->category)->toBe(Category::Active)
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(lastRun()->counts['members'])->toBe(['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    // A new Member has no v2 password yet, so they use the First sign-in (#1181, ADR-0038 §13).
    expect($ada->password)->toBeNull();
});

it('lets a new Member from the import use the First sign-in', function () {
    LegacyFixture::member([
        'MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron', 'EMail' => 'ada@example.com', 'Museum_ID' => ' 1234-56ab ',
    ]);
    $this->artisan('legacy:import')->assertSuccessful();

    $this->post(route('login'), ['email' => 'ada@example.com', 'password' => '56AB']);

    $this->assertAuthenticatedAs(importedMember('Byron'));
    $this->get(route('dashboard'))->assertRedirect(route('set-password'));
});

it('finds a Member again by MemberID when Legacy changes their email', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron', 'EMail' => 'ada@example.com']);
    $this->artisan('legacy:import')->assertSuccessful();
    $id = importedMember('Byron')->id;

    LegacyFixture::table('Members')->where('MemberID', 10)->update(['EMail' => 'countess@example.com', 'Last_Name' => 'Lovelace']);
    $this->artisan('legacy:import')->assertSuccessful();

    expect(Member::count())->toBe(1)
        ->and(importedMember('Lovelace')->id)->toBe($id)
        ->and(importedMember('Lovelace')->email)->toBe('countess@example.com')
        ->and(lastRun()->counts['members'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 0, 'unchanged' => 0]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(lastRun()->counts['members'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1]);
});

it('leaves the columns v2 owns alone', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron', 'EMail' => 'ada@example.com']);
    $this->artisan('legacy:import')->assertSuccessful();

    // What v2 writes on a Member: a password, the First sign-in count and lock, Remember me, the
    // markers, the language, a sign-in, a photo.
    $signedInAt = now()->subDay()->startOfSecond();
    $ada = importedMember('Byron');
    $ada->forceFill([
        'password' => Hash::make('chosen in v2'),
        'first_sign_in_failures' => 10,
        'first_sign_in_locked_at' => $signedInAt,
        'remember_token' => 'remember-me-token',
        'super_tier' => true,
        'support_operator' => true,
        'locale' => 'fr',
        'last_sign_in_at' => $signedInAt,
        'photo_path' => 'members/ada.jpg',
        'email_verified_at' => $signedInAt,
    ])->save();

    // Legacy changes the row, so the run does write this Member.
    LegacyFixture::table('Members')->where('MemberID', 10)->update(['Primary_Phone' => '416-555-0101']);
    $this->artisan('legacy:import')->assertSuccessful();

    $ada->refresh();
    expect($ada->phone)->toBe('416-555-0101')
        ->and(Hash::check('chosen in v2', $ada->password))->toBeTrue()
        ->and($ada->first_sign_in_failures)->toBe(10)
        ->and($ada->first_sign_in_locked_at->equalTo($signedInAt))->toBeTrue()
        ->and($ada->remember_token)->toBe('remember-me-token')
        ->and($ada->super_tier)->toBeTrue()
        ->and($ada->support_operator)->toBeTrue()
        ->and($ada->locale)->toBe('fr')
        ->and($ada->last_sign_in_at->equalTo($signedInAt))->toBeTrue()
        ->and($ada->photo_path)->toBe('members/ada.jpg')
        ->and($ada->email_verified_at->equalTo($signedInAt))->toBeTrue();
});

it('gives a same-person duplicate email to the highest-ranked row', function () {
    // One person, four Legacy rows on one address: Donor, Security, Admin and Current.
    LegacyFixture::member(['MemberID' => 20, 'First_Name' => 'Cy', 'Last_Name' => 'Donor', 'EMail' => 'cy@example.com', 'Category_Group' => 'N']);
    LegacyFixture::member(['MemberID' => 21, 'First_Name' => 'Cy', 'Last_Name' => 'Security', 'EMail' => 'cy@example.com', 'Category_Group' => 'S']);
    LegacyFixture::member(['MemberID' => 22, 'First_Name' => 'Cy', 'Last_Name' => 'Admin', 'EMail' => 'cy@example.com', 'Category_Group' => 'A']);
    LegacyFixture::member(['MemberID' => 23, 'First_Name' => 'cy ', 'Last_Name' => 'Current', 'EMail' => 'CY@example.com', 'Category_Group' => 'C']);
    // Two Current rows of one person: the lower MemberID.
    LegacyFixture::member(['MemberID' => 31, 'First_Name' => 'Di', 'Last_Name' => 'Later', 'EMail' => 'di@example.com']);
    LegacyFixture::member(['MemberID' => 30, 'First_Name' => 'Di', 'Last_Name' => 'Earlier', 'EMail' => 'di@example.com']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Current')->email)->toBe('cy@example.com')
        ->and(importedMember('Current')->no_email)->toBeFalse()
        ->and(importedMember('Admin')->email)->toBeNull()
        ->and(importedMember('Admin')->no_email)->toBeTrue()
        ->and(importedMember('Security')->email)->toBeNull()
        ->and(importedMember('Donor')->email)->toBeNull()
        ->and(importedMember('Earlier')->email)->toBe('di@example.com')
        ->and(importedMember('Later')->email)->toBeNull()
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean);

    // Admin outranks Security once the Current row is gone from the address.
    LegacyFixture::table('Members')->where('MemberID', 23)->update(['EMail' => '']);
    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Admin')->email)->toBe('cy@example.com')
        ->and(importedMember('Security')->email)->toBeNull()
        ->and(importedMember('Current')->email)->toBeNull();
});

it('leaves an email shared with past rows with the sign-in row', function () {
    // Another person's Retired, Past and Deceased rows hold the Non-member row's address.
    LegacyFixture::member(['MemberID' => 50, 'First_Name' => 'Gil', 'Last_Name' => 'Retired', 'EMail' => 'shared@example.com', 'Category_Group' => 'R']);
    LegacyFixture::member(['MemberID' => 51, 'First_Name' => 'Hal', 'Last_Name' => 'Past', 'EMail' => 'shared@example.com', 'Category_Group' => 'X']);
    LegacyFixture::member(['MemberID' => 52, 'First_Name' => 'Ida', 'Last_Name' => 'Deceased', 'EMail' => 'shared@example.com', 'Category_Group' => 'D']);
    LegacyFixture::member(['MemberID' => 54, 'First_Name' => 'Kim', 'Last_Name' => 'Donor', 'EMail' => 'shared@example.com', 'Category_Group' => 'N']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Donor')->email)->toBe('shared@example.com')
        ->and(Member::whereNull('email')->pluck('last_name')->sort()->values()->all())->toBe(['Deceased', 'Past', 'Retired'])
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean);
});

it('holds Non-member rows to the sign-in email rules', function (string $group) {
    // A Non-member row sharing an address with another person's sign-in row no longer loses it
    // to that row: the import does not guess, and reports the pair for Records.
    LegacyFixture::member(['MemberID' => 55, 'First_Name' => 'Lia', 'Last_Name' => 'Member', 'EMail' => 'family@example.com', 'Category_Group' => $group]);
    LegacyFixture::member(['MemberID' => 56, 'First_Name' => 'Mel', 'Last_Name' => 'Donor', 'EMail' => 'family@example.com', 'Category_Group' => 'N']);
    // Two Non-member rows of different people on one address: the same.
    LegacyFixture::member(['MemberID' => 57, 'First_Name' => 'Ed', 'Last_Name' => 'Giver', 'EMail' => 'home@example.com', 'Category_Group' => 'N']);
    LegacyFixture::member(['MemberID' => 58, 'First_Name' => 'Flo', 'Last_Name' => 'Spouse', 'EMail' => 'home@example.com', 'Category_Group' => 'N']);

    $this->artisan('legacy:import')->assertFailed();

    expect(importedMember('Member')->email)->toBeNull()
        ->and(importedMember('Donor')->email)->toBeNull()
        ->and(importedMember('Giver')->email)->toBeNull()
        ->and(importedMember('Spouse')->email)->toBeNull()
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Errors)
        ->and(problems('error'))->toHaveCount(2)
        ->and(problems('error')[0])->toContain('family@example.com', '55, 56')
        ->and(problems('error')[1])->toContain('home@example.com', '57, 58');
})->with(['C', 'A', 'S']);

it('imports a @noemail.com placeholder as no email', function () {
    LegacyFixture::member(['MemberID' => 60, 'First_Name' => 'Lu', 'Last_Name' => 'Offline', 'EMail' => 'Lu.Offline@NoEmail.com']);
    LegacyFixture::member(['MemberID' => 61, 'First_Name' => 'Mo', 'Last_Name' => 'Blank', 'EMail' => null]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Offline')->email)->toBeNull()
        ->and(importedMember('Offline')->no_email)->toBeTrue()
        ->and(importedMember('Blank')->email)->toBeNull()
        ->and(importedMember('Blank')->no_email)->toBeTrue()
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean);
});

it('imports two sign-in rows that still share an email with none, as an error', function () {
    // A household: two people who both sign in, and the Donor row of one of them, which signs in too.
    LegacyFixture::member(['MemberID' => 70, 'First_Name' => 'Ann', 'Last_Name' => 'Lee', 'EMail' => 'lees@example.com']);
    LegacyFixture::member(['MemberID' => 71, 'First_Name' => 'Bob', 'Last_Name' => 'Leeson', 'EMail' => ' Lees@Example.com', 'Category_Group' => 'A']);
    LegacyFixture::member(['MemberID' => 72, 'First_Name' => 'Ann', 'Last_Name' => 'Leedonor', 'EMail' => 'lees@example.com', 'Category_Group' => 'N']);
    LegacyFixture::member(['MemberID' => 73, 'First_Name' => 'Cat', 'Last_Name' => 'Fine', 'EMail' => 'cat@example.com']);

    $this->artisan('legacy:import')->assertFailed();

    // The run commits: the rows are there, with no email, and the import did not guess.
    expect(importedMember('Lee')->email)->toBeNull()
        ->and(importedMember('Lee')->no_email)->toBeTrue()
        ->and(importedMember('Leeson')->email)->toBeNull()
        ->and(importedMember('Leedonor')->email)->toBeNull()
        ->and(importedMember('Fine')->email)->toBe('cat@example.com')
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Errors)
        ->and(problems('error'))->toHaveCount(1)
        ->and(problems('error')[0])->toContain('lees@example.com', '70, 71, 72')
        ->and(problems('error')[0])->not->toContain('73');
});

it('moves an email from one Member to another', function () {
    LegacyFixture::member(['MemberID' => 80, 'First_Name' => 'Ned', 'Last_Name' => 'First', 'EMail' => 'ned@example.com']);
    LegacyFixture::member(['MemberID' => 81, 'First_Name' => 'Oz', 'Last_Name' => 'Second', 'EMail' => 'oz@example.com']);
    $this->artisan('legacy:import')->assertSuccessful();

    // Legacy swaps the two addresses: each must leave its Member before it reaches the other.
    LegacyFixture::table('Members')->where('MemberID', 80)->update(['EMail' => 'oz@example.com']);
    LegacyFixture::table('Members')->where('MemberID', 81)->update(['EMail' => 'ned@example.com']);
    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('First')->email)->toBe('oz@example.com')
        ->and(importedMember('Second')->email)->toBe('ned@example.com')
        ->and(lastRun()->counts['members'])->toBe(['inserted' => 0, 'updated' => 2, 'deleted' => 0, 'unchanged' => 0]);
});

it('maps each Legacy Category to a v2 Category, with the reason a Member left', function () {
    $rows = [
        [90, 'Active', 'C'], [91, 'Prov', 'C'], [92, 'PreActive', 'C'], [93, 'Sust', 'C'], [94, 'Hon', 'C'], [95, 'LOA', 'C'],
        [96, 'Admin', 'A'], [97, 'Sec', 'S'], [98, 'Donor', 'N'], [99, 'Vol', 'N'], [100, 'D', 'D'],
        [101, 'R-Fam', 'R'], [102, 'W-Sched', 'R'], [103, 'R-Invol', 'R'], [104, 'Withdrawn', 'R'],
    ];

    foreach ($rows as [$id, $category, $group]) {
        LegacyFixture::member(['MemberID' => $id, 'First_Name' => 'M', 'Last_Name' => "Is{$id}", 'Category' => $category, 'Category_Group' => $group, 'Status_Date' => '2024-05-06']);
    }

    $this->artisan('legacy:import')->assertSuccessful();

    $categories = Member::orderBy('last_name')->get()->mapWithKeys(fn (Member $member) => [
        $member->last_name => [$member->category, $member->departure_reason],
    ])->all();

    expect($categories)->toBe([
        'Is100' => [Category::Deceased, null],
        'Is101' => [Category::Resigned, DepartureReason::Family],
        'Is102' => [Category::Withdrawn, DepartureReason::Schedule],
        'Is103' => [Category::Resigned, DepartureReason::Involuntary],
        'Is104' => [Category::Withdrawn, null],
        'Is90' => [Category::Active, null],
        'Is91' => [Category::Provisional, null],
        'Is92' => [Category::PreActive, null],
        'Is93' => [Category::Sustaining, null],
        'Is94' => [Category::Honourary, null],
        'Is95' => [Category::Loa, null],
        'Is96' => [Category::Admin, null],
        'Is97' => [Category::Security, null],
        'Is98' => [Category::Donor, null],
        'Is99' => [Category::Volunteer, null],
    ])
        ->and(importedMember('Is101')->status_date->toDateString())->toBe('2024-05-06')
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean);
});

it('marks a Member of the expired-retired group as personal data removed', function () {
    LegacyFixture::member(['MemberID' => 110, 'First_Name' => 'Pat', 'Last_Name' => 'Past', 'Category' => 'R-Other', 'Category_Group' => 'X', 'Last_Update' => '2024-03-20 20:21:15']);
    LegacyFixture::member(['MemberID' => 111, 'First_Name' => 'Rae', 'Last_Name' => 'Resigned', 'Category' => 'R-Other', 'Category_Group' => 'R']);

    $this->artisan('legacy:import')->assertSuccessful();

    // Legacy does not record the day: the row's last update stands in (a TIMESTAMP, read in UTC).
    expect(importedMember('Past')->category)->toBe(Category::Resigned)
        ->and(importedMember('Past')->personal_data_removed_at->toDateTimeString())->toBe('2024-03-20 20:21:15')
        ->and(importedMember('Resigned')->personal_data_removed_at)->toBeNull();

    $this->artisan('legacy:import')->assertSuccessful();
    expect(lastRun()->counts['members']['unchanged'])->toBe(2);
});

it('gives a Member left half-way through Reinstate the newest Category in their history', function () {
    // Legacy's own Category is "Reinstate", with no Category_Group: not a Category in v2.
    LegacyFixture::member(['MemberID' => 120, 'First_Name' => 'Sam', 'Last_Name' => 'Halfway', 'Category' => 'Reinstate', 'Category_Group' => '', 'Status_Date' => '2023-11-19']);
    LegacyFixture::categoryHistory(['MemberID' => 120, 'CategoryCode' => 'Prov', 'YYYYMMDD' => '2022-11-17']);
    LegacyFixture::categoryHistory(['MemberID' => 120, 'CategoryCode' => 'W-Other', 'YYYYMMDD' => '2023-11-08']);
    LegacyFixture::categoryHistory(['MemberID' => 120, 'CategoryCode' => 'Reinstate', 'YYYYMMDD' => '2023-11-19']);
    // No history at all: Withdrawn, which has no access, and a warning.
    LegacyFixture::member(['MemberID' => 121, 'First_Name' => 'Tia', 'Last_Name' => 'Nohistory', 'Category' => 'Reinstate', 'Category_Group' => '']);

    $this->artisan('legacy:import')->assertSuccessful();

    $sam = importedMember('Halfway');
    expect($sam->category)->toBe(Category::Withdrawn)
        ->and($sam->departure_reason)->toBe(DepartureReason::Other)
        ->and($sam->status_date->toDateString())->toBe('2023-11-08')
        ->and(importedMember('Nohistory')->category)->toBe(Category::Withdrawn)
        ->and(problems('warning'))->toHaveCount(1)
        ->and(problems('warning')[0])->toContain('Member 121', 'Reinstate');
});

it('imports the Records fields', function () {
    LegacyFixture::member([
        'MemberID' => 130, 'First_Name' => 'Uma', 'Last_Name' => 'Records', 'Museum_ID' => ' 0012345678 ',
        'Expiry_Date' => '2027-3-31', 'Amount_Paid' => 25, 'Fees_Year' => '2026', 'Fees_Category' => 'active senior 65+',
        'Entry_Year' => '2009', 'Service_Awards' => '10 yr., 5 Year; 15 yr pin,, ', 'Last_Award' => '2019; 2024',
        'Next_Svc_Award' => '2029', 'Other_Awards' => ' Ont. Vol. Service 2011 ', 'Emergency_Contact' => 'Vi Records',
        'Emergency_Contact_Number' => '416-555-0142', 'Email_1st_Magnitude' => 'No', 'CodeOfConduct_Year' => '2026',
        'Renewal_Year' => '2026', 'Renewal_Status' => 'Active-SR', 'Renewal_Committees' => 'docent,gi', 'Renewal_Other' => 'Library',
        'RecordForm_Committees' => 'docent', 'RecordForm_Other' => 'Archives', 'Mentor' => 'Wes Mentor',
        'Current_Volunteer_Experience' => 'Gardiner Museum', 'Past_Volunteer_Experience' => 'AGO', 'Past_Paid_Experience' => 'Teacher',
        'Education' => 'BA', 'Comments' => "2024-01-05 AF: called.\n", 'PhotoPublic' => 1, 'Status_Date' => '2010-09-01',
    ]);
    LegacyFixture::member(['MemberID' => 131, 'First_Name' => 'Xi', 'Last_Name' => 'Empty', 'Email_1st_Magnitude' => '']);

    $this->artisan('legacy:import')->assertSuccessful();

    $uma = importedMember('Records');
    expect($uma->membership_number)->toBe('0012345678')
        ->and($uma->membership_expiry->toDateString())->toBe('2027-03-31')
        ->and($uma->membership_lifetime)->toBeFalse()
        ->and($uma->amount_paid)->toBe('25.00')
        ->and($uma->paid_through_year)->toBe(2026)
        ->and($uma->fee_category)->toBe('Active-SR')
        ->and($uma->entry_year)->toBe(2009)
        ->and($uma->service_awards)->toBe(['5 yr', '10 yr', '15 yr'])
        ->and($uma->last_award_year)->toBe(2024)
        ->and($uma->next_award_year)->toBe(2029)
        ->and($uma->other_awards)->toBe('Ont. Vol. Service 2011')
        ->and($uma->emergency_contact)->toBe('Vi Records')
        ->and($uma->emergency_contact_number)->toBe('416-555-0142')
        ->and($uma->newsletter_opt_in)->toBeFalse()
        ->and($uma->code_of_conduct_year)->toBe(2026)
        ->and($uma->renewal_year)->toBe(2026)
        ->and($uma->renewal_status)->toBe('Active-SR')
        ->and($uma->renewal_placements)->toBe('docent,gi')
        ->and($uma->renewal_other)->toBe('Library')
        ->and($uma->record_form_placements)->toBe('docent')
        ->and($uma->record_form_other)->toBe('Archives')
        ->and($uma->mentor_name)->toBe('Wes Mentor')
        ->and($uma->volunteer_experience)->toBe("Gardiner Museum\nAGO")
        ->and($uma->past_experience)->toBe('Teacher')
        ->and($uma->education)->toBe('BA')
        ->and($uma->notes)->toBe('2024-01-05 AF: called.')
        ->and($uma->photo_public)->toBeTrue()
        ->and($uma->status_date->toDateString())->toBe('2010-09-01');

    $xi = importedMember('Empty');
    expect($xi->membership_number)->toBeNull()
        ->and($xi->membership_expiry)->toBeNull()
        ->and($xi->amount_paid)->toBeNull()
        ->and($xi->paid_through_year)->toBeNull()
        ->and($xi->service_awards)->toBeNull()
        ->and($xi->newsletter_opt_in)->toBeNull()
        ->and($xi->notes)->toBeNull()
        ->and($xi->photo_public)->toBeFalse()
        ->and($xi->status_date)->toBeNull()
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean);

    // The whole record is stable: a second run rewrites nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(lastRun()->counts['members'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2]);
});

it('parses the expiry dates Legacy types by hand', function (string $text, ?string $date, bool $lifetime) {
    LegacyFixture::member(['MemberID' => 140, 'First_Name' => 'Yo', 'Last_Name' => 'Expiry', 'Expiry_Date' => $text]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Expiry')->membership_expiry?->toDateString())->toBe($date)
        ->and(importedMember('Expiry')->membership_lifetime)->toBe($lifetime)
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean);
})->with([
    ['2026-12-31', '2026-12-31', false],
    ['Feb 28, 2025', '2025-02-28', false],
    ['October 31, 2023', '2023-10-31', false],
    ['december 31, 2024', '2024-12-31', false],
    ['jan 31/2028', '2028-01-31', false],
    ['mar31 2027', '2027-03-31', false],
    ['jan 1 2027', '2027-01-01', false],
    ['Sept 21, 2019', '2019-09-21', false],
    ['2100', '2100-12-31', false],
    ['Life', null, true],
    ['n/a', null, false],
    ['', null, false],
    ['0000-00-00', null, false],
]);

it('leaves date-like text it cannot parse empty and lists it as a warning', function () {
    LegacyFixture::member([
        'MemberID' => 150, 'First_Name' => 'Zed', 'Last_Name' => 'Freetext', 'Expiry_Date' => 'probably Sept 21, 2019',
        'Last_Award' => '95', 'Next_Svc_Award' => '207', 'Service_Awards' => '5 yr, Ont. Vol. Service 2006, 39 yr',
    ]);
    LegacyFixture::member(['MemberID' => 151, 'First_Name' => 'Abe', 'Last_Name' => 'Notadate', 'Expiry_Date' => 'Feb 30, 2025']);
    LegacyFixture::member(['MemberID' => 152, 'First_Name' => 'Bea', 'Last_Name' => 'Monthonly', 'Expiry_Date' => 'April, 2024']);

    $this->artisan('legacy:import')->assertSuccessful();

    $zed = importedMember('Freetext');
    expect($zed->membership_expiry)->toBeNull()
        ->and($zed->last_award_year)->toBeNull()
        ->and($zed->next_award_year)->toBeNull()
        ->and($zed->service_awards)->toBe(['5 yr'])
        ->and(importedMember('Notadate')->membership_expiry)->toBeNull()
        ->and(importedMember('Monthonly')->membership_expiry)->toBeNull()
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(problems('warning'))->toBe([
            'Member 150: Expiry_Date "probably Sept 21, 2019" is not a date: left empty.',
            'Member 150: Service_Awards "Ont. Vol. Service 2006", "39 yr" is not a Service award: left out.',
            'Member 150: Last_Award "95" is not a year: left empty.',
            'Member 150: Next_Svc_Award "207" is not a year: left empty.',
            'Member 151: Expiry_Date "Feb 30, 2025" is not a date: left empty.',
            'Member 152: Expiry_Date "April, 2024" is not a date: left empty.',
        ]);
});

it('deletes a Member with no Legacy key, and one that Legacy deleted', function () {
    LegacyFixture::member(['MemberID' => 160, 'First_Name' => 'Cal', 'Last_Name' => 'Stays', 'EMail' => 'cal@example.com']);
    LegacyFixture::member(['MemberID' => 161, 'First_Name' => 'Dot', 'Last_Name' => 'Leaves', 'EMail' => 'dot@example.com']);
    $this->artisan('legacy:import')->assertSuccessful();

    // A Member made in v2, on an address Legacy now gives to someone else.
    $born = Member::factory()->create(['email' => 'new@example.com']);
    LegacyFixture::table('Members')->where('MemberID', 161)->delete();
    LegacyFixture::member(['MemberID' => 162, 'First_Name' => 'Eli', 'Last_Name' => 'Arrives', 'EMail' => 'new@example.com']);

    // Two of three Members go: far past the 5% brake, which needs the flag.
    $this->artisan('legacy:import')->assertFailed();
    expect(Member::find($born->id)?->email)->toBe('new@example.com')
        ->and(Member::count())->toBe(3);

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(Member::find($born->id))->toBeNull()
        ->and(Member::pluck('last_name')->sort()->values()->all())->toBe(['Arrives', 'Stays'])
        ->and(importedMember('Arrives')->email)->toBe('new@example.com')
        ->and(lastRun()->counts['members'])->toBe(['inserted' => 1, 'updated' => 0, 'deleted' => 2, 'unchanged' => 1]);
});

it('imports the Category history', function () {
    LegacyFixture::member(['MemberID' => 200, 'First_Name' => 'Fay', 'Last_Name' => 'History']);
    LegacyFixture::categoryHistory(['ID' => 1, 'MemberID' => 200, 'CategoryCode' => 'Prov', 'YYYYMMDD' => '2019-09-26']);
    LegacyFixture::categoryHistory(['ID' => 2, 'MemberID' => 200, 'CategoryCode' => 'R-Move', 'YYYYMMDD' => '2022-05-01']);
    LegacyFixture::categoryHistory(['ID' => 3, 'MemberID' => 200, 'CategoryCode' => 'Reinstate', 'YYYYMMDD' => '2023-06-02']);
    LegacyFixture::categoryHistory(['ID' => 4, 'MemberID' => 200, 'CategoryCode' => 'Active', 'YYYYMMDD' => '2023-06-02']);

    $this->artisan('legacy:import')->assertSuccessful();

    $history = fn () => importedMember('History')->categoryChanges()->orderBy('id')->get()
        ->map(fn (CategoryChange $change) => [$change->category, $change->date->toDateString(), $change->departure_reason])->all();

    expect($history())->toBe([
        ['provisional', '2019-09-26', null],
        ['resigned', '2022-05-01', DepartureReason::Moved],
        [CategoryChange::REINSTATE, '2023-06-02', null],
        ['active', '2023-06-02', null],
    ])
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(lastRun()->counts['category_changes'])->toBe(['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    // Records corrects one entry and removes another.
    LegacyFixture::table('MembersCategoryHistory')->where('ID', 2)->update(['CategoryCode' => 'W-Job', 'YYYYMMDD' => '2022-05-15']);
    LegacyFixture::table('MembersCategoryHistory')->where('ID', 3)->delete();
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect($history())->toBe([
        ['provisional', '2019-09-26', null],
        ['withdrawn', '2022-05-15', DepartureReason::Job],
        ['active', '2023-06-02', null],
    ])
        ->and(lastRun()->counts['category_changes'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 1, 'unchanged' => 2]);
});

it('reports history and board positions of a Member Legacy no longer has as a warning', function () {
    LegacyFixture::member(['MemberID' => 210, 'First_Name' => 'Gus', 'Last_Name' => 'Present']);
    LegacyFixture::categoryHistory(['MemberID' => 210, 'CategoryCode' => 'Active', 'YYYYMMDD' => '2020-01-01']);
    LegacyFixture::categoryHistory(['MemberID' => 998, 'CategoryCode' => 'Prov', 'YYYYMMDD' => '2011-01-01']);
    LegacyFixture::categoryHistory(['MemberID' => 998, 'CategoryCode' => 'Active', 'YYYYMMDD' => '2012-01-01']);
    LegacyFixture::categoryHistory(['MemberID' => 999, 'CategoryCode' => 'Prov', 'YYYYMMDD' => '2013-01-01']);
    LegacyFixture::boardPosition(['MemberID' => 999, 'Position' => 'President', 'Years' => '13-14']);
    // A code the map does not know is a warning.
    LegacyFixture::categoryHistory(['MemberID' => 210, 'CategoryCode' => 'Mystery', 'YYYYMMDD' => '2021-01-01']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(CategoryChange::count())->toBe(1)
        ->and(BoardPosition::count())->toBe(0)
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(lastRun()->problemsOf('error'))->toBe([])
        ->and(problems('warning', 'category_changes'))->toHaveCount(2)
        ->and(problems('warning', 'category_changes')[0])->toContain('Member 210', 'Mystery')
        ->and(problems('warning', 'category_changes')[1])->toBe('3 MembersCategoryHistory rows point at Members Legacy does not have (MemberIDs 998, 999): not imported.')
        ->and(problems('warning', 'board_positions'))->toBe(['1 MembersBoardPositions row points at Members Legacy does not have (MemberIDs 999): not imported.']);
});

it('imports the board positions', function () {
    LegacyFixture::member(['MemberID' => 220, 'First_Name' => 'Hope', 'Last_Name' => 'Board']);
    LegacyFixture::boardPosition(['PositionID' => 1, 'MemberID' => 220, 'Position' => ' President ', 'Years' => '25-26']);
    LegacyFixture::boardPosition(['PositionID' => 2, 'MemberID' => 220, 'Position' => 'Travel Section', 'Years' => '']);
    // Legacy holds empty rows too: nothing to import.
    LegacyFixture::boardPosition(['PositionID' => 3, 'MemberID' => 220, 'Position' => null, 'Years' => null]);

    $this->artisan('legacy:import')->assertSuccessful();

    $positions = fn () => importedMember('Board')->boardPositions()->orderBy('id')->get()
        ->map(fn (BoardPosition $position) => [$position->position, $position->years])->all();

    expect($positions())->toBe([['President', '25-26'], ['Travel Section', null]])
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean);

    LegacyFixture::table('MembersBoardPositions')->where('PositionID', 1)->update(['Years' => '24-26']);
    LegacyFixture::table('MembersBoardPositions')->where('PositionID', 2)->delete();
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect($positions())->toBe([['President', '24-26']])
        ->and(lastRun()->counts['board_positions'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 1, 'unchanged' => 0]);
});

it('parses the two language texts into one row per language', function (?string $first, ?string $other, array $expected) {
    LegacyFixture::member(['MemberID' => 230, 'First_Name' => 'Ines', 'Last_Name' => 'Polyglot', 'First_Language' => $first, 'Other_Languages_Spoken' => $other]);

    $this->artisan('legacy:import')->assertSuccessful();

    // Each row as "code:" and the letters of what the Member can do: s(peak), r(ead), w(rite).
    $languages = importedMember('Polyglot')->languages()->orderBy('id')->get()
        ->map(fn (MemberLanguage $language) => $language->language_code.':'.($language->speaks ? 's' : '').($language->reads ? 'r' : '').($language->writes ? 'w' : ''))
        ->all();

    expect($languages)->toBe($expected)
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean);
})->with([
    // What Legacy's own form writes: no letters means all three.
    'English only' => ['English', '', ['en:srw']],
    'English and some French' => ['English French(r)', null, ['en:srw', 'fr:r']],
    'letters on both' => ['English(sr) French(rw)', '', ['en:sr', 'fr:rw']],
    'another language with letters' => ['English', 'Spanish(srw)', ['en:srw', 'Spanish:srw']],
    'a signed language is speak-only' => ['English', 'Sinhala(srw) ASL', ['en:srw', 'Sinhala:srw', 'asl:s']],
    // What people typed by hand. With no letters, another language is spoken.
    'a list' => ['', 'French, German,Spanish', ['fr:s', 'German:s', 'Spanish:s']],
    'spaces and commas in the letters' => ['English', 'Hungarian (s,r,w); french (sr)', ['en:srw', 'Hungarian:srw', 'fr:sr']],
    'the same language twice' => ['English French', 'French (r), english', ['en:srw', 'fr:srw']],
    'a level is not part of the name' => ['', 'Beginner French & hungarian(s)', ['fr:s', 'Hungarian:s']],
    'two words' => ['', 'Mandarin Chinese(srw), Serbo-Croatian', ['Mandarin Chinese:srw', 'Serbo-Croatian:s']],
    'nothing' => [null, null, []],
]);

it('lists language text it does not understand as a warning', function () {
    LegacyFixture::member([
        'MemberID' => 240, 'First_Name' => 'Jan', 'Last_Name' => 'Unclear', 'First_Language' => 'Spanish followed by English',
        'Other_Languages_Spoken' => 'German (s a little), French ?, Italian(rw), Chinese (Cantonese) (srw)',
    ]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Unclear')->languages()->pluck('language_code')->all())->toBe(['Italian'])
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(problems('warning', 'member_languages'))->toBe([
            'Member 240: the language text "Spanish followed by English" was not understood: left out.',
            'Member 240: the language text "German (s a little)" was not understood: left out.',
            'Member 240: the language text "French ?" was not understood: left out.',
            'Member 240: the language text "Chinese (Cantonese) (srw)" was not understood: left out.',
        ]);
});

it('rewrites a Member\'s languages when Legacy changes the text', function () {
    LegacyFixture::member(['MemberID' => 250, 'First_Name' => 'Kai', 'Last_Name' => 'Learner', 'First_Language' => 'English French(r)', 'Other_Languages_Spoken' => 'Greek(s)']);
    $this->artisan('legacy:import')->assertSuccessful();
    $french = importedMember('Learner')->languages()->where('language_code', 'fr')->sole();

    LegacyFixture::table('Members')->where('MemberID', 250)->update(['First_Language' => 'English French(rw)', 'Other_Languages_Spoken' => '']);
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect($french->refresh()->writes)->toBeTrue()
        ->and(importedMember('Learner')->languages()->pluck('language_code')->all())->toBe(['en', 'fr'])
        ->and(lastRun()->counts['member_languages'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 1, 'unchanged' => 1]);
});

it('imports a Member\'s skills, and lists an unknown skill code as a warning', function () {
    // v2's catalogue has its own codes: a Legacy skill is the v2 skill with its code or its name.
    $communications = SkillCategory::factory()->create();
    $copywriting = Skill::factory()->for($communications, 'category')->create(['code' => 'copywriting', 'name' => 'Copywriting']);
    $speaking = Skill::factory()->for($communications, 'category')->create(['code' => 'pbsp', 'name' => 'Speaking in public']);
    LegacyFixture::skill('COPY', 'Copywriting');
    LegacyFixture::skill('PBSP', 'Public Speaking');
    LegacyFixture::skill('FIBD', 'Finance and Budget Mgmt', 'Business Skills');
    LegacyFixture::skill('MORE', 'Want to know more about how to contribute to the DMV', 'Leadership Skills');

    // The digit is a dead proficiency level; MORE and EXEC were never skills (ADR-0038 §15).
    LegacyFixture::member(['MemberID' => 260, 'First_Name' => 'Lea', 'Last_Name' => 'Skilled', 'Skills_Code' => '1COPY;2PBSP;1FIBD;1MORE;1EXEC;']);
    LegacyFixture::member(['MemberID' => 261, 'First_Name' => 'Max', 'Last_Name' => 'Typed', 'Skills_Code' => ';Ability to speak to Groups;1FIBD']);
    LegacyFixture::member(['MemberID' => 262, 'First_Name' => 'Nia', 'Last_Name' => 'Unskilled', 'Skills_Code' => ';']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Skilled')->skills()->orderBy('skills.id')->pluck('skills.id')->all())->toBe([$copywriting->id, $speaking->id])
        ->and(importedMember('Typed')->skills()->count())->toBe(0)
        ->and(importedMember('Unskilled')->skills()->count())->toBe(0)
        ->and(lastRun()->counts['member_skill'])->toBe(['inserted' => 2, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0])
        ->and(problems('warning', 'member_skill'))->toBe([
            'The skill code "FIBD" (Finance and Budget Mgmt) is not a v2 skill: left out for 2 Members.',
            'The skill code "Ability to speak to Groups" is not a v2 skill: left out for 1 Member.',
        ]);

    // Legacy drops one skill and adds none; a skill ticked in v2 goes too.
    importedMember('Unskilled')->skills()->attach($copywriting);
    LegacyFixture::table('Members')->where('MemberID', 260)->update(['Skills_Code' => '1COPY;']);
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(importedMember('Skilled')->skills()->pluck('skills.id')->all())->toBe([$copywriting->id])
        ->and(importedMember('Unskilled')->skills()->count())->toBe(0)
        ->and(lastRun()->counts['member_skill'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 2, 'unchanged' => 1]);
});

it('rolls back a run that would delete more than 5% of the Members\' skills', function () {
    $skill = Skill::factory()->create(['code' => 'copy']);
    LegacyFixture::skill('COPY', 'Copywriting');
    LegacyFixture::member(['MemberID' => 270, 'First_Name' => 'Ola', 'Last_Name' => 'Keeps', 'Skills_Code' => '1COPY;']);
    $this->artisan('legacy:import')->assertSuccessful();

    // A Legacy read that comes back without the skills must not wipe them.
    LegacyFixture::table('Members')->update(['Skills_Code' => '']);
    $this->artisan('legacy:import')->assertFailed();

    expect(importedMember('Keeps')->skills()->pluck('skills.id')->all())->toBe([$skill->id])
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Failed)
        ->and(lastRun()->problemsOf('error')[0]['message'])->toContain('1 of 1 rows in member_skill');
});

it('reports a reference list that differs from v2\'s and does not overwrite it', function () {
    // Fee categories: Legacy raised one fee, renamed another, added one and dropped one.
    LegacyFixture::table('MembersCategoryFees')->where('Code', 'Active-ST')->update(['Fee' => 22]);
    LegacyFixture::table('MembersCategoryFees')->where('Code', 'Hon')->update(['Name' => 'Honourary', 'Active' => 1]);
    LegacyFixture::table('MembersCategoryFees')->insert(['Code' => 'Sust-ST', 'Name' => 'Sustaining Student', 'Extra' => '', 'Fee' => 20]);
    LegacyFixture::table('MembersCategoryFees')->where('Code', 'LOA')->delete();
    // Service awards: Legacy has one more.
    LegacyFixture::table('MembersServiceAwards')->insert(['Code' => '65 yr', 'Name' => '65 years']);
    // Skills: v2's catalogue is its own. One skill is in both, under another code.
    $business = SkillCategory::factory()->create(['name' => 'Business Skills']);
    $digital = SkillCategory::factory()->create(['name' => 'Digital Knowledge']);
    Skill::factory()->for($business, 'category')->create(['code' => 'spreadsheets', 'name' => 'Spreadsheets']);
    Skill::factory()->for($business, 'category')->create(['code' => 'fundraising', 'name' => 'Fundraising']);
    Skill::factory()->for($digital, 'category')->create(['code' => 'it-support', 'name' => 'IT support', 'active' => false]);
    LegacyFixture::skill('EXCL', 'Spreadsheets', 'Business Skills');
    LegacyFixture::skill('FIBD', 'Finance and Budget Mgmt', 'Business Skills');
    LegacyFixture::skill('GOVN', 'Governance', 'Professional Skills');
    LegacyFixture::skill('EXEC', 'Interested in joining the executive of a DMV team', 'Business Skills');
    LegacyFixture::table('MembersSkills')->insert(['CategoryCode' => 'BUSI', 'Code' => 'OLD', 'Name' => 'Retired skill', 'Active' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(lastRun()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(problems('warning', 'fee_categories'))->toBe([
            'v2\'s fee categories differ from Legacy\'s MembersCategoryFees. Only in Legacy: Sust-ST. Only in v2: LOA. Different: Active-ST (amount 22.00 in Legacy, 20.00 in v2); Hon (name "Honourary" in Legacy, "Honorary" in v2; active yes in Legacy, no in v2).',
        ])
        ->and(problems('warning', 'service_awards'))->toBe([
            'v2\'s Service awards differ from Legacy\'s MembersServiceAwards. Only in Legacy: 65 yr.',
        ])
        ->and(problems('warning', 'skills'))->toBe([
            'v2\'s skills differ from Legacy\'s MembersSkills. Only in Legacy: Finance and Budget Mgmt (FIBD); Governance (GOVN). Only in v2: Fundraising.',
        ])
        ->and(problems('warning', 'skill_categories'))->toBe([
            'v2\'s skill categories differ from Legacy\'s MembersSkillsCategory. Only in Legacy: Professional Skills. Only in v2: Digital Knowledge.',
        ]);

    // v2's lists are as they were seeded.
    expect(FeeCategory::where('code', 'Active-ST')->value('amount'))->toBe('20.00')
        ->and(FeeCategory::where('code', 'Hon')->value('name'))->toBe('Honorary')
        ->and(FeeCategory::pluck('code')->sort()->values()->all())->toBe(['Active', 'Active-SR', 'Active-ST', 'Hon', 'LOA', 'Sust', 'Sust-SR'])
        ->and(ServiceAward::count())->toBe(12)
        ->and(Skill::pluck('code')->sort()->values()->all())->toBe(['fundraising', 'it-support', 'spreadsheets'])
        ->and(SkillCategory::count())->toBe(2);
});

it('takes over a language a member admin added in v2', function () {
    LegacyFixture::member(['MemberID' => 280, 'First_Name' => 'Pia', 'Last_Name' => 'Beta', 'First_Language' => 'English', 'Other_Languages_Spoken' => 'Français(s)']);
    $this->artisan('legacy:import')->assertSuccessful();

    // Beta work, then Legacy catches up: the same language, and the other one respelled.
    $spanish = importedMember('Beta')->languages()->create(['language_code' => 'Spanish', 'speaks' => true]);
    LegacyFixture::table('Members')->where('MemberID', 280)->update(['Other_Languages_Spoken' => 'Francais(s), spanish(sr)']);
    $this->artisan('legacy:import')->assertSuccessful();

    $languages = importedMember('Beta')->languages()->orderBy('id')->get();
    expect($languages->pluck('language_code')->all())->toBe(['en', 'Francais', 'Spanish'])
        ->and($languages[2]->id)->toBe($spanish->id)
        ->and($languages[2]->reads)->toBeTrue()
        ->and(lastRun()->counts['member_languages'])->toBe(['inserted' => 0, 'updated' => 2, 'deleted' => 0, 'unchanged' => 1]);
});

it('treats addresses that differ only by an accent as one address', function () {
    // v2's unique index does not tell them apart, so the import must not either.
    LegacyFixture::member(['MemberID' => 290, 'First_Name' => 'Zoé', 'Last_Name' => 'Accent', 'EMail' => 'zoé@example.com']);
    LegacyFixture::member(['MemberID' => 291, 'First_Name' => 'Zoé', 'Last_Name' => 'Plain', 'EMail' => 'zoe@example.com', 'Category_Group' => 'N']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Accent')->email)->toBe('zoé@example.com')
        ->and(importedMember('Plain')->email)->toBeNull();
});
