<?php

use App\Enums\LegacyImportStatus;
use App\Enums\ParticipantType;
use App\Models\Group;
use App\Models\HoursRecord;
use App\Models\LegacyImportRun;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\Member;
use App\Support\Flags\Rollout;
use App\Support\OrgTime;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use Tests\Fixtures\LegacyFixture;

/*
 * Meetings' Participants and placement in the nightly Legacy import (#1199, ADR-0044 §7),
 * tested through `legacy:import` on the fixture Legacy schema ({@see LegacyFixture}).
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
    // Real sub-committees 1 and 2 belong to other committees: GI's and Outreach's sections 1
    // and 2 are not them.
    LegacyFixture::subCommittee(['ID' => 1, 'committee' => 'walker', 'Name' => 'Route Planning', 'Active' => 1]);
    LegacyFixture::subCommittee(['ID' => 2, 'committee' => 'hot', 'Name' => 'Outreach Kits', 'Active' => 1]);
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
});

/** The imported Group of a Legacy committee or sub-committee, found through its Legacy key. */
function importParticipantsGroup(string $source, int $legacyId): Group
{
    $id = DB::table('legacy_keys')->where('model_type', (new Group)->getMorphClass())
        ->where('source', $source)->where('source_key', (string) $legacyId)->value('model_id');

    return Group::findOrFail($id);
}

/** The imported Group of a committee symbol. */
function importParticipantsCommittee(string $symbol): Group
{
    $id = LegacyFixture::table('Committee')->where('symbol', $symbol)->value('ID');

    return importParticipantsGroup('Committee', (int) $id);
}

/** The imported meeting of a Legacy Meeting row. */
function importParticipantsMeeting(int $legacyId): Meeting
{
    $id = DB::table('legacy_keys')->where('model_type', (new Meeting)->getMorphClass())
        ->where('source', 'Meeting')->where('source_key', (string) $legacyId)->value('model_id');

    return Meeting::findOrFail($id);
}

/** @return list<array{string, int|null, int|null}> a meeting's entries as [type, group, member] */
function importParticipantsOf(int $legacyId): array
{
    return importParticipantsMeeting($legacyId)->participants()->orderBy('id')->get()
        ->map(fn (MeetingParticipant $entry) => [$entry->type->value, $entry->group_id, $entry->member_id])
        ->all();
}

function importParticipantsRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

it('imports GI and Outreach section 1 and 2 meetings, and their hours, onto the committee', function () {
    $giTraining = LegacyFixture::meeting(['committee' => 'gi', 'SectionID' => 1, 'Description' => 'Training Session']);
    $giTrainers = LegacyFixture::meeting(['committee' => 'gi', 'SectionID' => 2, 'Description' => 'Trainer Meeting']);
    $outreach1 = LegacyFixture::meeting(['committee' => 'outreach', 'SectionID' => 1]);
    $outreach2 = LegacyFixture::meeting(['committee' => 'outreach', 'SectionID' => 2]);
    LegacyFixture::activity(['committee' => 'gi', 'subCommitteeID' => 1, 'MeetingID' => $giTraining, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 2]);
    LegacyFixture::activity(['committee' => 'outreach', 'subCommitteeID' => 2, 'MeetingID' => $outreach2, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 3]);
    // A row whose own section disagrees with its meeting's lands on the meeting's Group.
    LegacyFixture::activity(['committee' => 'gi', 'subCommitteeID' => 0, 'MeetingID' => $giTrainers, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    $gi = importParticipantsCommittee('gi');
    $outreach = importParticipantsCommittee('outreach');

    expect(importParticipantsMeeting($giTraining)->group_id)->toBe($gi->id)
        ->and(importParticipantsMeeting($giTrainers)->group_id)->toBe($gi->id)
        ->and(importParticipantsMeeting($outreach1)->group_id)->toBe($outreach->id)
        ->and(importParticipantsMeeting($outreach2)->group_id)->toBe($outreach->id)
        ->and(importParticipantsOf($giTraining))->toBe([[ParticipantType::Group->value, $gi->id, null]])
        ->and(importParticipantsOf($outreach2))->toBe([[ParticipantType::Group->value, $outreach->id, null]])
        ->and(HoursRecord::where('meeting_id', importParticipantsMeeting($giTraining)->id)->sole()->group_id)->toBe($gi->id)
        ->and(HoursRecord::where('meeting_id', importParticipantsMeeting($outreach2)->id)->sole()->group_id)->toBe($outreach->id)
        ->and(HoursRecord::where('meeting_id', importParticipantsMeeting($giTrainers)->id)->sole()->group_id)->toBe($gi->id)
        ->and(HoursRecord::where('group_id', importParticipantsGroup('subCommittee', 1)->id)->count())->toBe(0)
        ->and(HoursRecord::where('group_id', importParticipantsGroup('subCommittee', 2)->id)->count())->toBe(0)
        ->and(importParticipantsRun()->status)->toBe(LegacyImportStatus::Clean);
});

it('still imports positive sections of other committees onto their sub-committee', function () {
    $routes = LegacyFixture::meeting(['committee' => 'walker', 'SectionID' => 1]);
    $training = LegacyFixture::meeting(['committee' => 'walker', 'SectionID' => 7]);
    LegacyFixture::activity(['committee' => 'walker', 'subCommitteeID' => 1, 'MeetingID' => $routes, 'MemberID' => 10, 'YYYYMM' => '202505', 'Extra_Hours' => 2]);

    $this->artisan('legacy:import')->assertSuccessful();

    $sub1 = importParticipantsGroup('subCommittee', 1);
    $sub7 = importParticipantsGroup('subCommittee', 7);

    expect(importParticipantsMeeting($routes)->group_id)->toBe($sub1->id)
        ->and(importParticipantsMeeting($training)->group_id)->toBe($sub7->id)
        ->and(importParticipantsOf($training))->toBe([[ParticipantType::Group->value, $sub7->id, null]])
        ->and(HoursRecord::where('meeting_id', importParticipantsMeeting($routes)->id)->sole()->group_id)->toBe($sub1->id);
});

it('gives Executive meetings the Executive and every other meeting the whole Group, once on every run', function () {
    $general = LegacyFixture::meeting(['committee' => 'walker', 'SectionID' => -1]);
    $executive = LegacyFixture::meeting(['committee' => 'walker', 'SectionID' => -2]);
    $coordinators = LegacyFixture::meeting(['committee' => 'walker', 'SectionID' => -3]);
    $hidden = LegacyFixture::meeting(['committee' => 'docent', 'SectionID' => -2, 'ShowHide' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    $walks = importParticipantsCommittee('walker');
    $docents = importParticipantsCommittee('docent');

    expect(importParticipantsOf($general))->toBe([[ParticipantType::Group->value, $walks->id, null]])
        ->and(importParticipantsOf($executive))->toBe([[ParticipantType::Executive->value, $walks->id, null]])
        ->and(importParticipantsOf($coordinators))->toBe([[ParticipantType::Group->value, $walks->id, null]])
        // A hidden Legacy meeting is a draft, with its Participants all the same.
        ->and(importParticipantsMeeting($hidden)->is_published)->toBeFalse()
        ->and(importParticipantsOf($hidden))->toBe([[ParticipantType::Executive->value, $docents->id, null]])
        ->and(importParticipantsRun()->counts['meeting_participants'])->toBe(['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(MeetingParticipant::count())->toBe(4)
        ->and(importParticipantsRun()->counts['meeting_participants'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4]);

    // A meeting Legacy moves to its Executive changes its one entry; one Legacy deleted loses it.
    LegacyFixture::table('Meeting')->where('ID', $general)->update(['SectionID' => -2]);
    LegacyFixture::table('Meeting')->where('ID', $coordinators)->delete();
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(importParticipantsOf($general))->toBe([[ParticipantType::Executive->value, $walks->id, null]])
        ->and(MeetingParticipant::count())->toBe(3)
        ->and(importParticipantsRun()->counts['meeting_participants'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 1, 'unchanged' => 2]);
});

/** Save an imported meeting through the edit dialog's route with the given entries, flag on. */
function importParticipantsEdit(Meeting $meeting, array $entries): void
{
    Feature::for(Rollout::SCOPE)->activate('meetings', ['everyone' => true]);

    test()->actingAs(Member::factory()->superTier()->create())
        ->patch(route('meetings.update', $meeting), [
            'title' => $meeting->title,
            'held_at' => OrgTime::toLocal($meeting->held_at)->format('Y-m-d\TH:i'),
            'participants' => $entries,
        ])
        ->assertSessionHasNoErrors();
}

it('keeps an imported meeting\'s entry through a v2 save of the same Participants and the next run', function () {
    $legacyId = LegacyFixture::meeting(['committee' => 'walker', 'SectionID' => -1]);
    $this->artisan('legacy:import')->assertSuccessful();
    $walks = importParticipantsCommittee('walker');
    $entry = importParticipantsMeeting($legacyId)->participants()->sole();

    importParticipantsEdit(importParticipantsMeeting($legacyId), [['type' => 'group', 'id' => $walks->id]]);

    expect(importParticipantsMeeting($legacyId)->participants()->sole()->id)->toBe($entry->id);

    // The mass-delete pass is for the v2-made super-tier editor, not for the meeting.
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(importParticipantsOf($legacyId))->toBe([[ParticipantType::Group->value, $walks->id, null]])
        ->and(importParticipantsMeeting($legacyId)->participants()->sole()->id)->toBe($entry->id)
        ->and(importParticipantsRun()->counts['meeting_participants'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1]);
});

it('gives an imported meeting Legacy\'s entry back on the next run after a v2 save changed it', function () {
    $legacyId = LegacyFixture::meeting(['committee' => 'walker', 'SectionID' => -1]);
    $this->artisan('legacy:import')->assertSuccessful();
    $walks = importParticipantsCommittee('walker');

    // v2 swaps the whole Group for its Executive; meanwhile Legacy moves the meeting there too.
    // (The mass-delete pass below is for the v2-made super-tier editor.)
    importParticipantsEdit(importParticipantsMeeting($legacyId), [['type' => 'executive', 'id' => $walks->id]]);
    LegacyFixture::table('Meeting')->where('ID', $legacyId)->update(['SectionID' => -2]);

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(importParticipantsOf($legacyId))->toBe([[ParticipantType::Executive->value, $walks->id, null]]);
});
