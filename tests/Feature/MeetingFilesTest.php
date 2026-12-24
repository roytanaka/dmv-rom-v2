<?php

use App\Enums\LifecycleState;
use App\Enums\Role;
use App\Models\Document;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Meeting;
use App\Models\MeetingFile;
use App\Models\Member;
use App\Support\Flags\Rollout;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * Meeting files (#1195, spec #1192, ADR-0044 §4): a meeting's agenda, minutes and named reports
 * are uploads that belong to the meeting, open only to its Participants and whoever manages its
 * Group. Asserted from outside: HTTP responses, Inertia props, rows and the faked private disk.
 */

beforeEach(function () {
    Storage::fake('local');
    Feature::for(Rollout::SCOPE)->activate('meetings', ['everyone' => true]);
});

function meetingFilesGroup(array $attributes = []): Group
{
    return Group::factory()->workingGroup()->create($attributes);
}

function meetingFilesMemberOf(Group $group, ?Role $role = null): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);

    if ($role !== null) {
        $membership->roles()->create(['role' => $role]);
    }

    return $member;
}

/** A meeting of the Group with the Group as its one Participant entry. */
function meetingFilesMeeting(Group $group, array $attributes = []): Meeting
{
    $meeting = Meeting::factory()->create(['group_id' => $group->id, ...$attributes]);
    $meeting->participants()->create(['type' => 'group', 'group_id' => $group->id]);

    return $meeting;
}

/** A stored file of the meeting with its bytes on the faked private disk. */
function meetingFilesStored(Meeting $meeting, array $attributes = []): MeetingFile
{
    $path = 'documents/'.fake()->uuid();
    Storage::disk('local')->put($path, 'file-bytes');

    return $meeting->files()->create([
        'kind' => 'minutes',
        'original_filename' => 'Minutes.pdf',
        'storage_path' => $path,
        'mime_type' => 'application/pdf',
        'size_bytes' => 10,
        ...$attributes,
    ]);
}

function meetingFilesPdf(string $name = 'Agenda.pdf'): UploadedFile
{
    return UploadedFile::fake()->create($name, 40, 'application/pdf');
}

/** The Meetings tab props for one meeting, as the viewer gets them. */
function meetingFilesTabMeeting(Member $viewer, Group $group): array
{
    $meeting = [];
    test()->actingAs($viewer)
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$meeting) {
            $meeting = $page->toArray()['props']['meetings'][0];
        });

    return $meeting;
}

// --- Upload ---------------------------------------------------------------------

it('attaches the agenda when a Secretary creates the meeting', function () {
    $group = meetingFilesGroup();
    $secretary = meetingFilesMemberOf($group, Role::Secretary);

    $this->actingAs($secretary)
        ->post(route('meetings.store', $group), [
            'title' => 'March general meeting',
            'held_at' => '2027-03-04T14:00',
            'agenda' => meetingFilesPdf('March agenda.pdf'),
            'participants' => [['type' => 'group', 'id' => $group->id]],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $file = MeetingFile::sole();
    Storage::disk('local')->assertExists($file->storage_path);

    expect($file->meeting_id)->toBe(Meeting::sole()->id)
        ->and($file->kind->value)->toBe('agenda')
        ->and($file->original_filename)->toBe('March agenda.pdf')
        ->and($file->storage_path)->toStartWith('documents/')
        ->and($file->storage_path)->not->toContain('March')
        ->and($file->uploaded_by_id)->toBe($secretary->id);
});

it('creates a meeting without an agenda', function () {
    $group = meetingFilesGroup();

    $this->actingAs(meetingFilesMemberOf($group, Role::Secretary))
        ->post(route('meetings.store', $group), ['title' => 'No agenda yet', 'held_at' => '2027-03-04T14:00', 'participants' => [['type' => 'group', 'id' => $group->id]]])
        ->assertSessionHasNoErrors();

    expect(Meeting::count())->toBe(1)->and(MeetingFile::count())->toBe(0);
});

it('refuses an agenda of a type the Document library refuses', function () {
    $group = meetingFilesGroup();

    $this->actingAs(meetingFilesMemberOf($group, Role::Secretary))
        ->post(route('meetings.store', $group), [
            'title' => 'Bad agenda',
            'held_at' => '2027-03-04T14:00',
            'agenda' => UploadedFile::fake()->create('script.exe', 10, 'application/x-msdownload'),
        ])
        ->assertSessionHasErrors('agenda');

    expect(Meeting::count())->toBe(0);
});

it('adds minutes later and accumulates named reports', function () {
    $group = meetingFilesGroup();
    $meeting = meetingFilesMeeting($group);
    $chair = meetingFilesMemberOf($group, Role::Chair);

    $this->actingAs($chair)
        ->post(route('meeting-files.store', $meeting), ['kind' => 'minutes', 'file' => meetingFilesPdf('Minutes.pdf')])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    foreach (['Treasurer', 'Membership'] as $name) {
        $this->actingAs($chair)
            ->post(route('meeting-files.store', $meeting), ['kind' => 'report', 'name' => $name, 'file' => meetingFilesPdf("{$name}.pdf")])
            ->assertSessionHasNoErrors();
    }

    expect($meeting->files()->where('kind', 'minutes')->count())->toBe(1)
        ->and($meeting->files()->where('kind', 'report')->orderBy('id')->pluck('name')->all())->toBe(['Treasurer', 'Membership']);
});

it('requires a name for a report', function () {
    $group = meetingFilesGroup();
    $meeting = meetingFilesMeeting($group);

    $this->actingAs(meetingFilesMemberOf($group, Role::Secretary))
        ->post(route('meeting-files.store', $meeting), ['kind' => 'report', 'file' => meetingFilesPdf()])
        ->assertSessionHasErrors('name');

    expect(MeetingFile::count())->toBe(0);
});

it('replaces the agenda and deletes the old stored file', function () {
    $group = meetingFilesGroup();
    $meeting = meetingFilesMeeting($group);
    $old = meetingFilesStored($meeting, ['kind' => 'agenda', 'original_filename' => 'Old agenda.pdf']);

    $this->actingAs(meetingFilesMemberOf($group, Role::Secretary))
        ->post(route('meeting-files.store', $meeting), ['kind' => 'agenda', 'file' => meetingFilesPdf('New agenda.pdf')])
        ->assertSessionHasNoErrors();

    $agenda = $meeting->files()->where('kind', 'agenda')->sole();
    expect($agenda->original_filename)->toBe('New agenda.pdf');
    Storage::disk('local')->assertMissing($old->storage_path);
    Storage::disk('local')->assertExists($agenda->storage_path);
});

it('refuses uploads to an ordinary member and to a parent Group Chair', function () {
    $parent = meetingFilesGroup();
    $group = meetingFilesGroup(['parent_id' => $parent->id]);
    $meeting = meetingFilesMeeting($group);

    foreach ([meetingFilesMemberOf($group), meetingFilesMemberOf($parent, Role::Chair)] as $actor) {
        $this->actingAs($actor)
            ->post(route('meeting-files.store', $meeting), ['kind' => 'minutes', 'file' => meetingFilesPdf()])
            ->assertForbidden();
    }

    expect(MeetingFile::count())->toBe(0);
});

it('refuses uploads on an archived Group, even to the super-tier', function () {
    $group = meetingFilesGroup();
    $meeting = meetingFilesMeeting($group);
    $group->update(['lifecycle_state' => LifecycleState::Archived]);

    $this->actingAs(Member::factory()->superTier()->create())
        ->post(route('meeting-files.store', $meeting), ['kind' => 'minutes', 'file' => meetingFilesPdf()])
        ->assertForbidden();

    expect(MeetingFile::count())->toBe(0);
});

// --- Remove ---------------------------------------------------------------------

it('removes a file and its stored copy', function () {
    $group = meetingFilesGroup();
    $file = meetingFilesStored(meetingFilesMeeting($group));

    $this->actingAs(meetingFilesMemberOf($group, Role::Secretary))
        ->delete(route('meeting-files.destroy', $file))
        ->assertRedirect();

    expect(MeetingFile::count())->toBe(0);
    Storage::disk('local')->assertMissing($file->storage_path);
});

it('refuses a member removing a file', function () {
    $group = meetingFilesGroup();
    $file = meetingFilesStored(meetingFilesMeeting($group));

    $this->actingAs(meetingFilesMemberOf($group))
        ->delete(route('meeting-files.destroy', $file))
        ->assertForbidden();

    expect(MeetingFile::count())->toBe(1);
});

it('deletes the stored files with a deleted draft', function () {
    $group = meetingFilesGroup();
    $meeting = meetingFilesMeeting($group, ['is_published' => false]);
    $agenda = meetingFilesStored($meeting, ['kind' => 'agenda']);
    $report = meetingFilesStored($meeting, ['kind' => 'report', 'name' => 'Treasurer']);

    $this->actingAs(meetingFilesMemberOf($group, Role::Secretary))
        ->delete(route('meetings.destroy', $meeting))
        ->assertRedirect();

    expect(MeetingFile::count())->toBe(0);
    Storage::disk('local')->assertMissing($agenda->storage_path);
    Storage::disk('local')->assertMissing($report->storage_path);
});

it('keeps a stored file another meeting file or Document still points at', function () {
    // The Legacy import names a stored file after its Legacy path, so two rows can share one.
    $group = meetingFilesGroup();
    $secretary = meetingFilesMemberOf($group, Role::Secretary);
    $meeting = meetingFilesMeeting($group, ['is_published' => false]);
    $other = meetingFilesMeeting($group);

    $removed = meetingFilesStored($meeting);
    meetingFilesStored($other, ['storage_path' => $removed->storage_path]);
    $replaced = meetingFilesStored($meeting, ['kind' => 'agenda']);
    Document::factory()->create(['storage_path' => $replaced->storage_path]);
    $withMeeting = meetingFilesStored($meeting, ['kind' => 'report', 'name' => 'Treasurer']);
    meetingFilesStored($other, ['kind' => 'report', 'name' => 'Treasurer', 'storage_path' => $withMeeting->storage_path]);

    $this->actingAs($secretary)->delete(route('meeting-files.destroy', $removed))->assertRedirect();
    $this->actingAs($secretary)
        ->post(route('meeting-files.store', $meeting), ['kind' => 'agenda', 'file' => meetingFilesPdf()])
        ->assertSessionHasNoErrors();
    $this->actingAs($secretary)->delete(route('meetings.destroy', $meeting))->assertRedirect();

    expect(MeetingFile::where('meeting_id', $meeting->id)->count())->toBe(0);
    Storage::disk('local')->assertExists($removed->storage_path);
    Storage::disk('local')->assertExists($replaced->storage_path);
    Storage::disk('local')->assertExists($withMeeting->storage_path);
});

// --- Props ------------------------------------------------------------------------

it('lists the files for a Participant with their download links', function () {
    $group = meetingFilesGroup();
    $meeting = meetingFilesMeeting($group);
    $minutes = meetingFilesStored($meeting, ['kind' => 'minutes', 'original_filename' => 'March minutes.pdf']);
    $report = meetingFilesStored($meeting, ['kind' => 'report', 'name' => 'Treasurer', 'original_filename' => 'treasurer.pdf']);

    $props = meetingFilesTabMeeting(meetingFilesMemberOf($group), $group);

    expect($props['files'])->toBe([
        ['id' => $minutes->id, 'kind' => 'minutes', 'name' => null, 'filename' => 'March minutes.pdf', 'href' => "/meeting-files/{$minutes->id}/download", 'is_link' => false],
        ['id' => $report->id, 'kind' => 'report', 'name' => 'Treasurer', 'filename' => 'treasurer.pdf', 'href' => "/meeting-files/{$report->id}/download", 'is_link' => false],
    ]);
});

it('marks a report that is a link and not a file', function () {
    $group = meetingFilesGroup();
    $meeting = meetingFilesMeeting($group);
    meetingFilesStored($meeting, ['kind' => 'report', 'name' => 'Treasurer']);
    $meeting->files()->create(['kind' => 'report', 'name' => 'Budget', 'url' => 'https://example.test/budget']);

    $files = meetingFilesTabMeeting(meetingFilesMemberOf($group), $group)['files'];

    expect(array_column($files, 'is_link', 'name'))->toBe(['Treasurer' => false, 'Budget' => true]);
});

it('sends no files to a Member who is not a Participant', function () {
    $group = meetingFilesGroup();
    meetingFilesStored(meetingFilesMeeting($group));

    $props = meetingFilesTabMeeting(Member::factory()->create(), $group);

    expect($props)->not->toHaveKey('files');
});

// --- Download ---------------------------------------------------------------------

it('streams a file under its original name to a Participant', function () {
    $group = meetingFilesGroup();
    $file = meetingFilesStored(meetingFilesMeeting($group), [
        'original_filename' => 'Treasurer report.docx',
        'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
    ]);

    $response = $this->actingAs(meetingFilesMemberOf($group))
        ->get("/meeting-files/{$file->id}/download")
        ->assertOk()
        ->assertDownload('Treasurer report.docx')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->streamedContent())->toBe('file-bytes');
    $this->assertDatabaseCount('document_downloads', 0);
});

it('opens a PDF inline and serves the French URL', function () {
    $group = meetingFilesGroup();
    $file = meetingFilesStored(meetingFilesMeeting($group), ['original_filename' => 'Minutes.pdf']);

    $member = meetingFilesMemberOf($group);

    $this->withLocaleRoutes('fr', function () use ($file, $member) {
        $this->actingAs($member)
            ->get("/fr/fichiers-de-reunion/{$file->id}/telecharger")
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename=Minutes.pdf');
    });
});

it('refuses the download to a Member who has the URL but is not a Participant', function () {
    $group = meetingFilesGroup();
    $file = meetingFilesStored(meetingFilesMeeting($group));

    $this->actingAs(Member::factory()->create())
        ->get("/meeting-files/{$file->id}/download")
        ->assertForbidden();
});

it('refuses a draft meeting file to a Participant but not to the Secretary', function () {
    $group = meetingFilesGroup();
    $file = meetingFilesStored(meetingFilesMeeting($group, ['is_published' => false]));

    $this->actingAs(meetingFilesMemberOf($group))
        ->get("/meeting-files/{$file->id}/download")
        ->assertForbidden();

    $this->actingAs(meetingFilesMemberOf($group, Role::Secretary))
        ->get("/meeting-files/{$file->id}/download")
        ->assertOk();
});

it('redirects an imported link report after the same check', function () {
    $group = meetingFilesGroup();
    $file = meetingFilesMeeting($group)->files()->create(['kind' => 'report', 'name' => 'Budget', 'url' => 'https://example.test/budget']);

    $this->actingAs(Member::factory()->create())
        ->get("/meeting-files/{$file->id}/download")
        ->assertForbidden();

    $this->actingAs(meetingFilesMemberOf($group))
        ->get("/meeting-files/{$file->id}/download")
        ->assertRedirect('https://example.test/budget');
});

it('answers 404 for a file missing from the disk', function () {
    $group = meetingFilesGroup();
    $file = meetingFilesStored(meetingFilesMeeting($group));
    Storage::disk('local')->delete($file->storage_path);

    $this->actingAs(meetingFilesMemberOf($group))
        ->get("/meeting-files/{$file->id}/download")
        ->assertNotFound();
});

// --- Flag off -----------------------------------------------------------------------

it('answers 404 on every file route with the flag off and takes no agenda', function () {
    Feature::for(Rollout::SCOPE)->activate('meetings', ['everyone' => false]);
    Feature::flushCache();

    $group = meetingFilesGroup();
    $meeting = meetingFilesMeeting($group);
    $file = meetingFilesStored($meeting);
    $secretary = meetingFilesMemberOf($group, Role::Secretary);

    $this->actingAs($secretary)->get("/meeting-files/{$file->id}/download")->assertNotFound();
    $this->actingAs($secretary)
        ->post(route('meeting-files.store', $meeting), ['kind' => 'minutes', 'file' => meetingFilesPdf()])
        ->assertNotFound();
    $this->actingAs($secretary)->delete(route('meeting-files.destroy', $file))->assertNotFound();

    $this->actingAs($secretary)
        ->post(route('meetings.store', $group), ['title' => 'Old way', 'held_at' => '2027-03-04T14:00', 'agenda' => meetingFilesPdf()]);

    expect(MeetingFile::count())->toBe(1);
});
