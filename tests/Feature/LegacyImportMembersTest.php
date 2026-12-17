<?php

use App\Enums\Category;
use App\Enums\DepartureReason;
use App\Enums\LegacyImportStatus;
use App\Models\LegacyImportRun;
use App\Models\Member;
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

    // Nobody knows a new Member's password: they sign in through "Forgot password" (#1117).
    expect(Hash::check('', $ada->password))->toBeFalse()
        ->and(Hash::check('password', $ada->password))->toBeFalse();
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

    // What v2 writes on a Member: a password, Remember me, the markers, the language, a sign-in, a photo.
    $signedInAt = now()->subDay()->startOfSecond();
    $ada = importedMember('Byron');
    $ada->forceFill([
        'password' => Hash::make('chosen in v2'),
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
    // Two Current rows of one person: the lower MemberID. Two Donor rows of different people too.
    LegacyFixture::member(['MemberID' => 31, 'First_Name' => 'Di', 'Last_Name' => 'Later', 'EMail' => 'di@example.com']);
    LegacyFixture::member(['MemberID' => 30, 'First_Name' => 'Di', 'Last_Name' => 'Earlier', 'EMail' => 'di@example.com']);
    LegacyFixture::member(['MemberID' => 40, 'First_Name' => 'Ed', 'Last_Name' => 'Giver', 'EMail' => 'home@example.com', 'Category_Group' => 'N']);
    LegacyFixture::member(['MemberID' => 41, 'First_Name' => 'Flo', 'Last_Name' => 'Spouse', 'EMail' => 'home@example.com', 'Category_Group' => 'N']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Current')->email)->toBe('cy@example.com')
        ->and(importedMember('Current')->no_email)->toBeFalse()
        ->and(importedMember('Admin')->email)->toBeNull()
        ->and(importedMember('Admin')->no_email)->toBeTrue()
        ->and(importedMember('Security')->email)->toBeNull()
        ->and(importedMember('Donor')->email)->toBeNull()
        ->and(importedMember('Earlier')->email)->toBe('di@example.com')
        ->and(importedMember('Later')->email)->toBeNull()
        ->and(importedMember('Giver')->email)->toBe('home@example.com')
        ->and(importedMember('Spouse')->email)->toBeNull()
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean);

    // Admin outranks Security once the Current row is gone from the address.
    LegacyFixture::table('Members')->where('MemberID', 23)->update(['EMail' => '']);
    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Admin')->email)->toBe('cy@example.com')
        ->and(importedMember('Security')->email)->toBeNull()
        ->and(importedMember('Current')->email)->toBeNull();
});

it('leaves an email shared with past or Donor rows with the sign-in row', function () {
    // Another person's Retired, Past, Deceased and Donor rows hold the Security row's address.
    LegacyFixture::member(['MemberID' => 50, 'First_Name' => 'Gil', 'Last_Name' => 'Retired', 'EMail' => 'shared@example.com', 'Category_Group' => 'R']);
    LegacyFixture::member(['MemberID' => 51, 'First_Name' => 'Hal', 'Last_Name' => 'Past', 'EMail' => 'shared@example.com', 'Category_Group' => 'X']);
    LegacyFixture::member(['MemberID' => 52, 'First_Name' => 'Ida', 'Last_Name' => 'Deceased', 'EMail' => 'shared@example.com', 'Category_Group' => 'D']);
    LegacyFixture::member(['MemberID' => 53, 'First_Name' => 'Jo', 'Last_Name' => 'Donor', 'EMail' => 'shared@example.com', 'Category_Group' => 'N']);
    LegacyFixture::member(['MemberID' => 54, 'First_Name' => 'Kim', 'Last_Name' => 'Guard', 'EMail' => 'shared@example.com', 'Category_Group' => 'S']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedMember('Guard')->email)->toBe('shared@example.com')
        ->and(Member::whereNull('email')->pluck('last_name')->sort()->values()->all())->toBe(['Deceased', 'Donor', 'Past', 'Retired'])
        ->and(lastRun()->status)->toBe(LegacyImportStatus::Clean);
});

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
    // A household: two people who both sign in, and the Donor row of one of them.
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
        ->and(problems('error')[0])->toContain('lees@example.com', '70, 71')
        ->and(problems('error')[0])->not->toContain('72');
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
