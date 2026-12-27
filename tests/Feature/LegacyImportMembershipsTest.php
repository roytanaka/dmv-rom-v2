<?php

use App\Enums\LegacyImportStatus;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\LegacyImportRun;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\LegacyFixture;

/*
 * Memberships and roles in the nightly Legacy import (spec #1114, #1124), tested through
 * `legacy:import` on the fixture Legacy schema ({@see LegacyFixture}). Each committee's roster
 * table and `subCommitteeMember` become memberships; the role bits on them become roles; the
 * `<symbol>Exec` positions become the membership's Position.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
});

/** The imported Group of a Legacy committee or sub-committee, found through its Legacy key. */
function legacyGroup(string $source, int $legacyId): Group
{
    $id = DB::table('legacy_keys')->where('model_type', (new Group)->getMorphClass())
        ->where('source', $source)->where('source_key', (string) $legacyId)->value('model_id');

    return Group::findOrFail($id);
}

/** The membership of the Member with that last name in a Group, or null. */
function membershipIn(Group $group, string $lastName): ?GroupMember
{
    return GroupMember::where('group_id', $group->id)
        ->where('member_id', Member::where('last_name', $lastName)->sole()->id)
        ->first();
}

/** @return list<string> a membership's role values, sorted */
function roleValues(GroupMember $membership): array
{
    return $membership->roles()->pluck('role')->map(fn (Role $role) => $role->value)->sort()->values()->all();
}

/** The latest run's report. */
function latestImportRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

/**
 * The messages of the latest run's problems at that level, for one area.
 *
 * @return list<string>
 */
function importProblems(string $level, string $area): array
{
    return array_values(array_column(
        array_filter(latestImportRun()->problemsOf($level), fn (array $problem) => $problem['area'] === $area),
        'message',
    ));
}

it('imports a committee membership with its status, Position and roles', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    $row = LegacyFixture::roster('docent', ['MemberID' => 10, 'Chair' => 1, 'Secretary' => 1, 'Statistician' => 2]);
    LegacyFixture::exec('docent', $row, 'Chair', 1);
    LegacyFixture::exec('docent', $row, 'Evaluation Co-Chair', 5);

    $this->artisan('legacy:import')->assertSuccessful();

    $membership = membershipIn(legacyGroup('Committee', 2), 'Byron');
    expect($membership->status)->toBe(MembershipStatus::Full)
        ->and($membership->position)->toBe('Chair; Evaluation Co-Chair')
        ->and($membership->loa_start)->toBeNull()
        ->and(roleValues($membership))->toBe(['chair', 'secretary', 'statistician'])
        ->and(latestImportRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(latestImportRun()->counts['group_member'])->toBe(['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0])
        ->and(latestImportRun()->counts['group_member_role'])->toBe(['inserted' => 3, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(latestImportRun()->counts['group_member'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1])
        ->and(latestImportRun()->counts['group_member_role'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3]);
});

it('keeps the place of each position in Legacy\'s Executive list (#1238)', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Bea', 'Last_Name' => 'Cole']);
    LegacyFixture::member(['MemberID' => 12, 'First_Name' => 'Cy', 'Last_Name' => 'Dunn']);
    $ada = LegacyFixture::roster('docent', ['MemberID' => 10]);
    $bea = LegacyFixture::roster('docent', ['MemberID' => 11]);
    LegacyFixture::roster('docent', ['MemberID' => 12]);
    LegacyFixture::exec('docent', $ada, 'Evaluation Co-Chair', 30);
    LegacyFixture::exec('docent', $bea, 'Chair', 1);
    LegacyFixture::exec('docent', $ada, 'Past Chair', 10);

    $this->artisan('legacy:import')->assertSuccessful();

    $docents = legacyGroup('Committee', 2);
    expect(membershipIn($docents, 'Cole')->positionList())->toBe([['position' => 'Chair', 'order' => 0]])
        ->and(membershipIn($docents, 'Byron')->positionList())->toBe([
            ['position' => 'Past Chair', 'order' => 1],
            ['position' => 'Evaluation Co-Chair', 'order' => 2],
        ])
        ->and(membershipIn($docents, 'Dunn')->position_orders)->toBeNull();

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(latestImportRun()->counts['group_member']['unchanged'])->toBe(3);
});

it('keeps the place of a position whose title Legacy renames (#1238)', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Bea', 'Last_Name' => 'Cole']);
    $bea = LegacyFixture::roster('docent', ['MemberID' => 11]);
    $ada = LegacyFixture::roster('docent', ['MemberID' => 10]);
    LegacyFixture::exec('docent', $bea, 'Chair', 1);
    $exec = LegacyFixture::exec('docent', $ada, 'Vice-Chair', 2);

    $this->artisan('legacy:import')->assertSuccessful();

    LegacyFixture::table('docentExec')->where('ID', $exec)->update(['Position' => 'Vice Chair']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(membershipIn(legacyGroup('Committee', 2), 'Byron')->positionList())->toBe([['position' => 'Vice Chair', 'order' => 1]]);
});

it('imports a sub-committee membership, folding a Member\'s rows into one', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);

    // Ada left Events and came back: the present row wins over the departed ones.
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 10, 'StatusID' => 10, 'Status' => 'Resigned', 'Position' => 'Old post', 'isChair' => 1, 'LOA' => '2020-05-01']);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 10, 'Position' => 'Member; Webmaster', 'Secretary' => 2]);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 10, 'Position' => 'Member; Webmaster', 'isChair' => 3]);
    // Grace left twice: one Resigned membership.
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 11, 'StatusID' => 10, 'Status' => 'Resigned', 'isChair' => 1]);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 11, 'StatusID' => 10, 'Status' => 'Resigned']);
    // A vacant seat names no Member.
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 0, 'Position' => 'Vacant']);

    $this->artisan('legacy:import')->assertSuccessful();

    $events = legacyGroup('subCommittee', 81);
    $ada = membershipIn($events, 'Byron');
    $grace = membershipIn($events, 'Hopper');

    expect(GroupMember::where('group_id', $events->id)->count())->toBe(2)
        ->and($ada->status)->toBe(MembershipStatus::Full)
        ->and($ada->position)->toBe('Webmaster')
        ->and(roleValues($ada))->toBe(['chair', 'secretary'])
        ->and($grace->status)->toBe(MembershipStatus::Resigned)
        ->and($grace->loa_start)->toBeNull()
        ->and(roleValues($grace))->toBe([])
        ->and(latestImportRun()->status)->toBe(LegacyImportStatus::Clean);
});

it('drops a sub-committee position that only says the person is a member (#1253)', function (string $legacy, ?string $expected) {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 10, 'Position' => $legacy]);

    $this->artisan('legacy:import')->assertSuccessful();

    $ada = membershipIn(legacyGroup('subCommittee', 81), 'Byron');

    expect($ada->position)->toBe($expected)
        ->and($ada->position_orders)->toBeNull()
        ->and(array_column($ada->positionList(), 'position'))->toBe($expected === null ? [] : explode('; ', $expected));
})->with([
    'Member' => ['Member', null],
    'members' => ['members', null],
    'Membre' => ['Membre', null],
    'Membres.' => ['Membres.', null],
    'Member.' => ['Member.', null],
    'Member; Webmaster' => ['Member; Webmaster', 'Webmaster'],
    'Webmaster; member; Editor' => ['Webmaster; member; Editor', 'Webmaster; Editor'],
    'Membership Chair' => ['Membership Chair', 'Membership Chair'],
    'Member at large' => ['Member at large', 'Member at large'],
]);

it('keeps the role of a sub-committee member whose position is only "Member" (#1253)', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 10, 'Position' => 'Member', 'Secretary' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    $ada = membershipIn(legacyGroup('subCommittee', 81), 'Byron');

    expect($ada->position)->toBeNull()
        ->and(roleValues($ada))->toBe(['secretary']);
});

it('leaves an ordinary sub-committee member off the Leadership card (#1253)', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 10, 'Position' => 'Member']);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 11, 'Position' => 'Member; Webmaster']);

    $this->artisan('legacy:import')->assertSuccessful();

    $events = legacyGroup('subCommittee', 81);
    $leaders = $events->memberships()->with('member')->get()->filter(fn (GroupMember $membership) => $membership->positionList() !== []);

    expect($leaders->map(fn (GroupMember $membership) => $membership->member->last_name)->values()->all())->toBe(['Hopper']);
});

it('drops an Executive position that only says the person is a member, keeping the others\' places (#1253)', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Bea', 'Last_Name' => 'Cole']);
    $ada = LegacyFixture::roster('docent', ['MemberID' => 10]);
    $bea = LegacyFixture::roster('docent', ['MemberID' => 11]);
    LegacyFixture::exec('docent', $bea, 'Chair', 1);
    LegacyFixture::exec('docent', $ada, 'Member', 2);
    LegacyFixture::exec('docent', $ada, 'Member; Webmaster', 3);
    LegacyFixture::exec('docent', $bea, 'Membres', 4);

    $this->artisan('legacy:import')->assertSuccessful();

    $docents = legacyGroup('Committee', 2);
    expect(membershipIn($docents, 'Cole')->positionList())->toBe([['position' => 'Chair', 'order' => 0]])
        ->and(membershipIn($docents, 'Byron')->positionList())->toBe([['position' => 'Webmaster', 'order' => 1]]);
});

it('maps each Legacy status to a standing, with leave dates only on leave', function (int $statusId, string $status, MembershipStatus $expected) {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::roster('vg', ['MemberID' => 10, 'StatusID' => $statusId, 'Status' => $status, 'LOA' => '2026-11-01', 'LOAend' => '2027-03-31']);

    $this->artisan('legacy:import')->assertSuccessful();

    $membership = membershipIn(legacyGroup('Committee', 6), 'Byron');
    $onLeave = $expected === MembershipStatus::Loa;

    expect($membership->status)->toBe($expected)
        ->and($membership->loa_start?->toDateString())->toBe($onLeave ? '2026-11-01' : null)
        ->and($membership->loa_end?->toDateString())->toBe($onLeave ? '2027-03-31' : null);
})->with([
    'Full' => [1, 'Full', MembershipStatus::Full],
    'LOA' => [2, 'LOA', MembershipStatus::Loa],
    'Emeritus' => [3, 'Emeritus', MembershipStatus::Emeritus],
    'Trainee' => [4, 'Trainee', MembershipStatus::Trainee],
    'Provisional' => [5, 'Provisional', MembershipStatus::Transitional],
    'Auxiliary' => [6, 'Auxiliary', MembershipStatus::Auxiliary],
    'Projects' => [7, 'Projects', MembershipStatus::Projects],
    'Inactive' => [8, 'Inactive', MembershipStatus::Inactive],
    'Donor' => [9, 'Donor', MembershipStatus::Donor],
    'Resigned' => [10, 'Resigned', MembershipStatus::Resigned],
    'Resigned from GDR' => [110, 'Resigned', MembershipStatus::Resigned],
    'Deceased' => [99, 'Deceased', MembershipStatus::Deceased],
]);

it('skips an Admin access row and the roles on it', function () {
    // Legacy's StatusID 0 gives access without membership; v2 grants access through its own tiers.
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::roster('docent', ['MemberID' => 10, 'StatusID' => 0, 'Status' => 'Admin', 'Chair' => 1, 'Vetting' => 1]);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 81, 'MemberID' => 10, 'StatusID' => 0, 'Status' => 'Admin', 'isChair' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(GroupMember::count())->toBe(0)
        ->and(GroupMemberRole::count())->toBe(0)
        ->and(latestImportRun()->status)->toBe(LegacyImportStatus::Clean);
});

it('removes an imported membership once its row is an Admin access row', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);
    LegacyFixture::roster('reception', ['MemberID' => 10, 'Chair' => 1]);
    LegacyFixture::roster('reception', ['MemberID' => 11, 'Secretary' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();
    LegacyFixture::table('reception')->where('MemberID', 10)->update(['StatusID' => 0, 'Status' => 'Admin']);
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    $reception = legacyGroup('Committee', 10);
    expect(membershipIn($reception, 'Byron'))->toBeNull()
        ->and(roleValues(membershipIn($reception, 'Hopper')))->toBe(['secretary'])
        ->and(latestImportRun()->counts['group_member']['deleted'])->toBe(1)
        ->and(latestImportRun()->counts['group_member_role']['deleted'])->toBe(1);
});

it('lists a status Legacy does not have as a warning and leaves the row out', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    $row = LegacyFixture::roster('vg', ['MemberID' => 10, 'StatusID' => 42, 'Status' => 'Odd']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(GroupMember::count())->toBe(0)
        ->and(importProblems('warning', 'group_member'))->toBe(["vg row {$row} (Member 10) has the status 42 \"Odd\", which is not known: not imported."]);
});

it('removes the roles of a membership that departs, and a membership Legacy removed', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);
    LegacyFixture::roster('walker', ['MemberID' => 10, 'Chair' => 1]);
    $grace = LegacyFixture::roster('walker', ['MemberID' => 11, 'Secretary' => 1]);
    LegacyFixture::exec('walker', $grace, 'Secretary');

    $this->artisan('legacy:import')->assertSuccessful();
    $romwalks = legacyGroup('Committee', 7);
    expect(GroupMember::where('group_id', $romwalks->id)->count())->toBe(2);

    LegacyFixture::table('walker')->where('MemberID', 10)->update(['StatusID' => 10, 'Status' => 'Resigned', 'Active' => 0]);
    LegacyFixture::table('walker')->where('MemberID', 11)->delete();
    LegacyFixture::table('walkerExec')->delete();

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    $ada = membershipIn($romwalks, 'Byron');
    expect($ada->status)->toBe(MembershipStatus::Resigned)
        ->and(roleValues($ada))->toBe([])
        ->and(membershipIn($romwalks, 'Hopper'))->toBeNull()
        ->and(latestImportRun()->counts['group_member'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 1, 'unchanged' => 0])
        ->and(latestImportRun()->counts['group_member_role']['deleted'])->toBe(2);
});

it('makes Les Amis Francophiles follow Guides du ROM', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);
    LegacyFixture::member(['MemberID' => 12, 'First_Name' => 'Mary', 'Last_Name' => 'Somerville']);
    LegacyFixture::member(['MemberID' => 13, 'First_Name' => 'Emmy', 'Last_Name' => 'Noether']);

    // Ada is in both, and resigned from GDR after Les Amis last wrote her row.
    LegacyFixture::roster('gdr', ['MemberID' => 10, 'StatusID' => 10, 'Status' => 'Resigned', 'Active' => 0]);
    LegacyFixture::roster('famis', ['MemberID' => 10, 'Chair' => 1]);
    // Grace is in GDR on leave, with no Les Amis row.
    LegacyFixture::roster('gdr', ['MemberID' => 11, 'StatusID' => 2, 'Status' => 'LOA', 'LOA' => '2026-11-01', 'LOAend' => '2027-01-31']);
    // Mary left GDR and gives to Les Amis as a Donor.
    LegacyFixture::roster('gdr', ['MemberID' => 12, 'StatusID' => 10, 'Status' => 'Resigned']);
    LegacyFixture::roster('famis', ['MemberID' => 12, 'StatusID' => 9, 'Status' => 'Donor']);
    // Emmy is a friend only.
    LegacyFixture::roster('famis', ['MemberID' => 13, 'Secretary' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    $amis = legacyGroup('Committee', 31);
    $ada = membershipIn($amis, 'Byron');
    $grace = membershipIn($amis, 'Hopper');
    $emmy = membershipIn($amis, 'Noether');

    expect($ada->status)->toBe(MembershipStatus::Resigned)
        ->and(roleValues($ada))->toBe([])
        ->and($grace->status)->toBe(MembershipStatus::Loa)
        ->and($grace->loa_end->toDateString())->toBe('2027-01-31')
        ->and(membershipIn($amis, 'Somerville')->status)->toBe(MembershipStatus::Donor)
        ->and($emmy->status)->toBe(MembershipStatus::Full)
        ->and(roleValues($emmy))->toBe(['secretary']);
});

it('leaves out a role whose capability the Group does not have, with a warning', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Grace', 'Last_Name' => 'Hopper']);
    LegacyFixture::roster('walker', ['MemberID' => 10, 'GroupTour' => 1, 'Education' => 1, 'GenInfo' => 1, 'Scheduler' => 1]);
    LegacyFixture::roster('walker', ['MemberID' => 11, 'GroupTour' => 1, 'Vetting' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    // ROMWalks schedules and keeps a library; bookings and vetting are not switched on.
    expect(roleValues(membershipIn(legacyGroup('Committee', 7), 'Byron')))->toBe(['librarian', 'scheduler'])
        ->and(importProblems('warning', 'group_member_role'))->toBe([
            '2 Members hold the Vetting role in "ROMWalks" in Legacy, but the Group does not have the has_vetting capability: not imported.',
            '2 Members hold the Booker role in "ROMWalks" in Legacy, but the Group does not have the has_bookings capability: not imported.',
        ]);

    // Switched on in v2, the roles come in on the next run.
    legacyGroup('Committee', 7)->forceFill(['has_bookings' => true, 'has_vetting' => true])->save();
    $this->artisan('legacy:import')->assertSuccessful();

    expect(roleValues(membershipIn(legacyGroup('Committee', 7), 'Byron')))->toBe(['booker', 'librarian', 'scheduler', 'vetting'])
        ->and(roleValues(membershipIn(legacyGroup('Committee', 7), 'Hopper')))->toBe(['booker', 'vetting'])
        ->and(importProblems('warning', 'group_member_role'))->toBe([]);
});

it('reports membership rows of a Member Legacy no longer has as a warning', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::roster('special', ['MemberID' => 10]);
    LegacyFixture::roster('special', ['MemberID' => 77]);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 30, 'MemberID' => 78]);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 30, 'MemberID' => 77]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(GroupMember::count())->toBe(1)
        ->and(importProblems('warning', 'group_member'))->toBe([
            '1 special row points at Members Legacy does not have (MemberIDs 77): not imported.',
            '2 subCommitteeMember rows point at Members Legacy does not have (MemberIDs 77, 78): not imported.',
        ]);
});

it('reports memberships of a committee or sub-committee Legacy no longer has as a warning', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::table('Committee')->where('symbol', 'walker')->delete();
    LegacyFixture::table('subCommittee')->where('committee', 'walker')->delete();
    LegacyFixture::roster('walker', ['MemberID' => 10]);
    LegacyFixture::subCommitteeMember(['subCommitteeID' => 999, 'MemberID' => 10]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(GroupMember::count())->toBe(0)
        ->and(latestImportRun()->problemsOf('error'))->toBe([])
        ->and(importProblems('warning', 'group_member'))->toBe([
            'The committee "walker" was not imported, so its 1 memberships are not.',
            '1 subCommitteeMember rows point at sub-committees v2 did not import (IDs 999): not imported.',
        ]);
});

it('takes over a membership made in v2 and drops the roles Legacy does not have', function () {
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    $this->artisan('legacy:import')->assertSuccessful();

    // Made in v2 before Legacy had it: a membership with a Chair and a Treasurer role.
    $made = GroupMember::create(['group_id' => legacyGroup('Committee', 10)->id, 'member_id' => Member::sole()->id, 'status' => MembershipStatus::Trainee]);
    $chair = $made->roles()->create(['role' => Role::Chair]);
    $made->roles()->create(['role' => Role::Treasurer]);

    LegacyFixture::roster('reception', ['MemberID' => 10, 'Chair' => 1]);
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    $membership = membershipIn(legacyGroup('Committee', 10), 'Byron');
    expect($membership->id)->toBe($made->id)
        ->and($membership->status)->toBe(MembershipStatus::Full)
        ->and($membership->roles()->sole()->id)->toBe($chair->id)
        ->and(latestImportRun()->counts['group_member_role'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 1, 'unchanged' => 1]);
});
