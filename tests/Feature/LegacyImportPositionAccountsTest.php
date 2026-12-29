<?php

use App\Enums\LegacyImportStatus;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\HoursRecord;
use App\Models\Invitation;
use App\Models\LegacyImportRun;
use App\Models\Member;
use App\Models\SignIn;
use Illuminate\Support\Carbon;
use Tests\Fixtures\LegacyFixture;

/*
 * Exec position accounts in the nightly Legacy import (#1224). Legacy makes an exec seat by
 * overwriting a Members row: the first name is the title, the last name ": <officeholder>", the
 * email the @rom.on.ca role address. They are a workaround, not people: the import leaves them
 * out. Their seats and the Invitations they host go to the officeholder; their history does not.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
    $this->travelTo(Carbon::parse('2027-03-10 10:00', config('app.org_timezone')));
});

function positionRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

/** The DMV President's position account (MemberID 2) and Ada, who holds the office (MemberID 10). */
function seedPresident(): void
{
    LegacyFixture::member(['MemberID' => 2, 'First_Name' => 'DMV President', 'Last_Name' => ': Ada Byron', 'EMail' => 'ada.byron@rom.on.ca', 'Category' => 'Admin', 'Category_Group' => 'A']);
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron', 'EMail' => 'ada@example.com']);
    LegacyFixture::insert('MembersExec', ['Position' => 'President', 'MembersID' => 10]);
}

it('leaves out a position account and gives its seats to the officeholder', function () {
    seedPresident();
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 63, 'MemberID' => 2, 'Position' => 'DMV President', 'isChair' => 4, 'Secretary' => 1]);
    LegacyFixture::roster('docent', ['MemberID' => 2, 'StatusID' => 0, 'Status' => 'Admin', 'Chair' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    $executive = Group::where('slug', Group::EXECUTIVE_SLUG)->sole();
    $ada = Member::where('last_name', 'Byron')->sole();
    $seat = GroupMember::where('group_id', $executive->id)->sole();

    expect(Member::count())->toBe(1)
        ->and($seat->member_id)->toBe($ada->id)
        ->and($seat->status)->toBe(MembershipStatus::Full)
        ->and($seat->position)->toBe('DMV President')
        ->and($seat->roles()->pluck('role')->all())->toEqualCanonicalizing([Role::Chair, Role::Secretary])
        ->and(GroupMember::count())->toBe(1)
        ->and(positionRun()->status)->toBe(LegacyImportStatus::Clean);
});

it('folds a seat the officeholder also holds in their own name into one', function () {
    seedPresident();
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 63, 'MemberID' => 2, 'Position' => 'DMV President', 'isChair' => 1]);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 63, 'MemberID' => 10, 'Position' => 'Member', 'Secretary' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    $seat = GroupMember::sole();
    // Ada's own "Member" is no post (#1253); her Secretary role still counts.
    expect($seat->position)->toBe('DMV President')
        ->and($seat->roles()->pluck('role')->all())->toEqualCanonicalizing([Role::Chair, Role::Secretary]);
});

it('keeps the officeholder\'s own standing when the position account\'s seat is newer', function () {
    seedPresident();
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 63, 'MemberID' => 10, 'StatusID' => 2, 'Status' => 'LOA', 'LOA' => '2027-01-01', 'LOAend' => '2027-06-30']);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 63, 'MemberID' => 2, 'isChair' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(GroupMember::sole()->status)->toBe(MembershipStatus::Loa);
});

it('imports a Member whose last name starts with a colon but who is not an Admin row', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => ':Byron']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Member::sole()->last_name)->toBe(':Byron');
});

it('picks the officeholder in MembersExec when two Members share the name', function () {
    seedPresident();
    // Legacy keeps a second, Donor row for some people.
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'ada', 'Last_Name' => 'byron', 'Category' => 'Donor']);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 63, 'MemberID' => 2, 'isChair' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(GroupMember::sole()->member->category->value)->toBe('active')
        ->and(positionRun()->status)->toBe(LegacyImportStatus::Clean);
});

it('gives the officeholder the Invitations the position account hosts', function () {
    seedPresident();
    LegacyFixture::invitation(['startdate' => '2027-03-20', 'CreatorID' => 2]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Invitation::sole()->host->last_name)->toBe('Byron')
        ->and(positionRun()->status)->toBe(LegacyImportStatus::Clean);
});

it('leaves out a position account\'s history without a warning', function () {
    seedPresident();
    LegacyFixture::signIn(2, '2026-12-16 19:03:46');
    LegacyFixture::activity(['committee' => 'Members', 'MemberID' => 2, 'YYYYMM' => '202612', 'Extra_Hours' => 6]);
    $event = LegacyFixture::invitation(['startdate' => '2027-03-20', 'CreatorID' => 10]);
    LegacyFixture::invite($event, 2);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(SignIn::count())->toBe(0)
        ->and(HoursRecord::count())->toBe(0)
        ->and(Invitation::sole()->guests()->count())->toBe(0)
        ->and(positionRun()->status)->toBe(LegacyImportStatus::Clean);
});

it('leaves out the seats of a position account whose officeholder it cannot find, with a warning', function () {
    LegacyFixture::member(['MemberID' => 2, 'First_Name' => 'DMV President', 'Last_Name' => ': Nobody Known', 'Category' => 'Admin']);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 63, 'MemberID' => 2, 'isChair' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Member::count())->toBe(0)
        ->and(GroupMember::count())->toBe(0)
        ->and(positionRun()->problemsOf('warning'))->toBe([[
            'level' => 'warning',
            'area' => 'members',
            'message' => 'Member 2 is the position account "DMV President" for "Nobody Known", but no one Member has that name: its seats and Invitations are not imported.',
        ]]);
});

it('removes a Member once Legacy turns their row into a position account', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 2472, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);

    $this->artisan('legacy:import')->assertSuccessful();
    LegacyFixture::table('Members')->where('MemberID', 2472)->update(['First_Name' => 'DMV 1st Vice President', 'Last_Name' => ': Ada Byron', 'Category' => 'Admin']);
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(Member::pluck('last_name')->all())->toBe(['Byron'])
        ->and(positionRun()->counts['members']['deleted'])->toBe(1);
});
