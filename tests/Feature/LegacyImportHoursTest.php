<?php

use App\Enums\LegacyImportStatus;
use App\Models\Group;
use App\Models\HoursRecord;
use App\Models\LegacyImportRun;
use App\Models\Meeting;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\LegacyFixture;

/*
 * Hours and meetings in the nightly Legacy import (spec #1114, #1125), tested through
 * `legacy:import` on the fixture Legacy schema ({@see LegacyFixture}). `MemberActivity` becomes
 * Hours records (ADR-0022) and `Meeting` becomes meetings.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
});

/** The imported Group of a Legacy committee or sub-committee, found through its Legacy key. */
function legacyHoursGroup(string $source, int $legacyId): Group
{
    $id = DB::table('legacy_keys')->where('model_type', (new Group)->getMorphClass())
        ->where('source', $source)->where('source_key', (string) $legacyId)->value('model_id');

    return Group::findOrFail($id);
}

/** The imported Member with that Legacy MemberID. */
function hoursMember(int $memberId): Member
{
    $id = DB::table('legacy_keys')->where('model_type', (new Member)->getMorphClass())
        ->where('source', 'Members')->where('source_key', (string) $memberId)->value('model_id');

    return Member::findOrFail($id);
}

/** The imported meeting of a Legacy Meeting row. */
function hoursMeeting(int $legacyId): Meeting
{
    $id = DB::table('legacy_keys')->where('model_type', (new Meeting)->getMorphClass())
        ->where('source', 'Meeting')->where('source_key', (string) $legacyId)->value('model_id');

    return Meeting::findOrFail($id);
}

function hoursRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

/** @return list<string> the latest run's messages at that level, for one area */
function hoursProblems(string $level, string $area): array
{
    return array_values(array_column(
        array_filter(hoursRun()->problemsOf($level), fn (array $problem) => $problem['area'] === $area),
        'message',
    ));
}

it('imports a Member\'s hours, so their totals match Legacy', function () {
    LegacyFixture::activity(['committee' => 'docent', 'MemberID' => 10, 'YYYYMM' => '202505', 'Total_Scheduled' => 12, 'Extra_Hours' => 3, 'Interactions' => 7, 'Visitors' => 40]);
    LegacyFixture::activity(['committee' => 'docent', 'MemberID' => 10, 'YYYYMM' => '202506', 'Extra_Hours' => 5]);
    // A sub-committee's row names its parent's symbol; the ID decides the Group.
    LegacyFixture::activity(['committee' => 'gi', 'subCommitteeID' => 81, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 2]);

    $this->artisan('legacy:import')->assertSuccessful();

    $ada = hoursMember(10);
    $docents = legacyHoursGroup('Committee', 2);
    $may = HoursRecord::where('member_id', $ada->id)->where('group_id', $docents->id)->where('year_month', '202505')->sole();

    expect($may->scheduled_hours)->toBe(12)
        ->and($may->extra_hours)->toBe(3)
        ->and($may->total_hours)->toBe(15)
        ->and($may->extra_interactions)->toBe(7)
        ->and($may->meeting_id)->toBe(HoursRecord::NO_MEETING)
        ->and(HoursRecord::where('member_id', $ada->id)->sum('total_hours'))->toEqual(22)
        ->and(HoursRecord::where('group_id', legacyHoursGroup('subCommittee', 81)->id)->sum('extra_hours'))->toEqual(2)
        ->and(hoursRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(hoursRun()->counts['hours_records'])->toBe(['inserted' => 3, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(hoursRun()->counts['hours_records'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3]);

    // A change in Legacy reaches v2; a row Legacy deleted goes.
    LegacyFixture::table('MemberActivity')->where('YYYYMM', '202506')->update(['Extra_Hours' => 9, 'Total_Hours' => 9]);
    LegacyFixture::table('MemberActivity')->where('subCommitteeID', 81)->delete();
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(HoursRecord::where('member_id', $ada->id)->sum('total_hours'))->toEqual(24)
        ->and(hoursRun()->counts['hours_records'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 1, 'unchanged' => 1]);
});

it('folds Legacy\'s copies of one month by their largest value', function () {
    // The interactions dialog inserts a second row; the extra-hours UPDATE then writes both.
    LegacyFixture::activity(['committee' => 'docent', 'MemberID' => 10, 'YYYYMM' => '202501', 'Total_Scheduled' => 7, 'Extra_Hours' => 14]);
    LegacyFixture::activity(['committee' => 'docent', 'MemberID' => 10, 'YYYYMM' => '202501', 'Extra_Hours' => 14, 'Interactions' => 21]);

    $this->artisan('legacy:import')->assertSuccessful();

    $record = HoursRecord::where('member_id', hoursMember(10)->id)->sole();
    expect($record->scheduled_hours)->toBe(7)
        ->and($record->extra_hours)->toBe(14)
        ->and($record->total_hours)->toBe(21)
        ->and($record->extra_interactions)->toBe(21);
});

it('imports meetings, and meeting hours on the committee whatever section the meeting is for', function () {
    $general = LegacyFixture::meeting([
        'committee' => 'walker', 'SectionID' => -1, 'Description' => ' Monthly Meeting ', '_When' => '2025-05-06 10:00:00',
        'Location' => 'Zoom Meeting', 'isVideo' => 1, 'ZoomHostID' => 'https://zoom.us/j/123?pwd=x Passcode 1', 'Education' => 'Tour: Égypte',
    ]);
    $coordinators = LegacyFixture::meeting(['committee' => 'walker', 'SectionID' => -3, 'isVideo' => 1, 'ZoomHostID' => '883 1800 8546']);
    $training = LegacyFixture::meeting(['committee' => 'walker', 'SectionID' => 7, 'ShowHide' => 0]);
    LegacyFixture::activity(['committee' => 'walker', 'subCommitteeID' => -1, 'MeetingID' => $general, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 2]);
    LegacyFixture::activity(['committee' => 'walker', 'subCommitteeID' => -3, 'MeetingID' => $coordinators, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 1]);
    LegacyFixture::activity(['committee' => 'walker', 'subCommitteeID' => 7, 'MeetingID' => $training, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 3]);
    LegacyFixture::activity(['committee' => 'walker', 'MemberID' => 10, 'YYYYMM' => '202505', 'Total_Scheduled' => 8]);

    $this->artisan('legacy:import')->assertSuccessful();

    $walks = legacyHoursGroup('Committee', 7);
    $meeting = hoursMeeting($general);
    expect($meeting->group_id)->toBe($walks->id)
        ->and($meeting->title)->toBe('Monthly Meeting')
        ->and($meeting->description)->toBe('Tour: Égypte')
        ->and($meeting->location)->toBe('Zoom Meeting')
        ->and($meeting->video_url)->toBe('https://zoom.us/j/123?pwd=x')
        // 10:00 at the ROM is 14:00 UTC in May.
        ->and($meeting->held_at->toDateTimeString())->toBe('2025-05-06 14:00:00')
        ->and($meeting->is_published)->toBeTrue()
        ->and(hoursMeeting($coordinators)->group_id)->toBe($walks->id)
        ->and(hoursMeeting($coordinators)->video_url)->toBeNull()
        ->and(hoursMeeting($training)->group_id)->toBe(legacyHoursGroup('subCommittee', 7)->id)
        // Legacy's Delete hides a meeting; v2 keeps it unpublished.
        ->and(hoursMeeting($training)->is_published)->toBeFalse();

    $walkHours = HoursRecord::where('group_id', $walks->id);
    expect((clone $walkHours)->where('meeting_id', $meeting->id)->sole()->extra_hours)->toBe(2)
        ->and((clone $walkHours)->where('meeting_id', hoursMeeting($coordinators)->id)->sole()->extra_hours)->toBe(1)
        ->and((clone $walkHours)->where('meeting_id', HoursRecord::NO_MEETING)->sole()->scheduled_hours)->toBe(8)
        ->and(HoursRecord::where('meeting_id', hoursMeeting($training)->id)->sole()->group_id)->toBe(legacyHoursGroup('subCommittee', 7)->id)
        ->and(hoursRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(hoursRun()->counts['meetings'])->toBe(['inserted' => 3, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();
    expect(hoursRun()->counts['meetings'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3])
        ->and(hoursRun()->counts['hours_records'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4]);
});

it('reports hours that point at what Legacy does not have, once per kind', function () {
    LegacyFixture::activity(['committee' => 'docent', 'MemberID' => 99, 'YYYYMM' => '202505', 'Extra_Hours' => 1]);
    LegacyFixture::activity(['committee' => 'docent', 'MemberID' => 99, 'YYYYMM' => '202506', 'Extra_Hours' => 1]);
    LegacyFixture::activity(['committee' => 'docent', 'MemberID' => 10, 'MeetingID' => 4242, 'subCommitteeID' => -1, 'YYYYMM' => '202505', 'Extra_Hours' => 1]);
    LegacyFixture::activity(['committee' => 'owls', 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 1]);
    LegacyFixture::activity(['committee' => 'gi', 'subCommitteeID' => 999, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 1]);
    LegacyFixture::activity(['committee' => 'docent', 'MemberID' => 10, 'YYYYMM' => '2025', 'Extra_Hours' => 1]);
    LegacyFixture::meeting(['committee' => 'docent', '_When' => '0000-00-00 00:00:00', 'Description' => 'No date']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(HoursRecord::count())->toBe(1)
        ->and(Meeting::count())->toBe(0)
        ->and(hoursRun()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(hoursProblems('warning', 'hours_records'))->toContain(
            '2 MemberActivity months point at Members Legacy does not have (MemberIDs 99): not imported.',
            '1 MemberActivity month points at sub-committees Legacy does not have (IDs 999): not imported.',
            '1 MemberActivity month points at committees Legacy does not have (owls): not imported.',
        )
        ->and(hoursProblems('warning', 'hours_records'))->toHaveCount(5)
        ->and(hoursProblems('warning', 'meetings'))->toBe([
            'Meeting 1 ("No date") has no date: not imported.',
        ]);
});

it('reports a meeting of a committee Legacy does not have as a warning', function () {
    $meeting = LegacyFixture::meeting(['committee' => 'owls', 'Description' => 'Owl walk']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Meeting::count())->toBe(0)
        ->and(hoursRun()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(hoursProblems('warning', 'meetings'))->toBe([
            "Meeting {$meeting} belongs to the committee \"owls\" (section -1), which Legacy does not have: not imported.",
        ]);
});

it('imports hours on a meeting Legacy deleted onto their Group with no meeting', function () {
    // Legacy's hard delete of a meeting leaves its hours behind.
    LegacyFixture::activity(['committee' => 'docent', 'subCommitteeID' => -1, 'MeetingID' => 4242, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 2]);
    LegacyFixture::activity(['committee' => 'docent', 'subCommitteeID' => -2, 'MeetingID' => 4343, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 1]);
    LegacyFixture::activity(['committee' => 'docent', 'MemberID' => 10, 'YYYYMM' => '202505', 'Total_Scheduled' => 8]);
    LegacyFixture::activity(['committee' => 'walker', 'subCommitteeID' => 7, 'MeetingID' => 4242, 'MemberID' => 10, 'YYYYMM' => '202506', 'Extra_Hours' => 3]);

    $this->artisan('legacy:import')->assertSuccessful();

    // They add up with the month's own hours on the Group, so the Member's total matches Legacy.
    $docents = HoursRecord::where('group_id', legacyHoursGroup('Committee', 2)->id)->sole();
    $training = HoursRecord::where('group_id', legacyHoursGroup('subCommittee', 7)->id)->sole();
    expect($docents->meeting_id)->toBe(HoursRecord::NO_MEETING)
        ->and($docents->scheduled_hours)->toBe(8)
        ->and($docents->extra_hours)->toBe(3)
        ->and($docents->total_hours)->toBe(11)
        ->and($training->meeting_id)->toBe(HoursRecord::NO_MEETING)
        ->and($training->extra_hours)->toBe(3)
        ->and(hoursRun()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(hoursRun()->problemsOf('error'))->toBe([])
        ->and(hoursProblems('warning', 'hours_records'))->toBe([
            '3 MemberActivity months point at Meetings Legacy does not have (MeetingIDs 4242, 4343): imported on their Group with no meeting.',
        ]);

    $this->artisan('legacy:import')->assertSuccessful();
    expect(hoursRun()->counts['hours_records'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2]);
});

it('shows imported hours in the org hours reports', function () {
    $this->travelTo('2026-01-15 12:00:00');
    $meeting = LegacyFixture::meeting(['committee' => 'Members']);
    LegacyFixture::activity(['committee' => 'walker', 'MemberID' => 10, 'YYYYMM' => '202504', 'Total_Scheduled' => 8]);
    LegacyFixture::activity(['committee' => 'Members', 'subCommitteeID' => 30, 'MemberID' => 10, 'YYYYMM' => '202504', 'Extra_Hours' => 3]);
    LegacyFixture::activity(['committee' => 'Members', 'subCommitteeID' => -1, 'MeetingID' => $meeting, 'MemberID' => 10, 'YYYYMM' => '202504', 'Extra_Hours' => 5]);

    $this->artisan('legacy:import')->assertSuccessful();

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('hours.committee-summary', ['year' => 2026]))
        ->assertInertia(fn (Assert $page) => $page
            ->component('hours/CommitteeSummary')
            ->where('orgRows.meetings.months.0', 5)
            ->where('orgRows.extra.months.0', 3)
            ->where('orgRows.total.months.0', 16));
});
