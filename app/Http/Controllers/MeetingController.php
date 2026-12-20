<?php

namespace App\Http\Controllers;

use App\Enums\MeetingFileKind;
use App\Enums\ParticipantType;
use App\Features\Meetings;
use App\Http\Requests\DeleteMeetingRequest;
use App\Http\Requests\PublishMeetingRequest;
use App\Http\Requests\StoreMeetingRequest;
use App\Http\Requests\UpdateMeetingRequest;
use App\Models\Group;
use App\Models\Meeting;
use App\Support\Meetings\MeetingFiles;
use App\Support\Meetings\MeetingParticipants;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Officer meetings CRUD (#193, PRD #186) — the write seam for a Group's meetings,
 * parallel to the read surface on {@see GroupController::show}. Every mutation is
 * structurally authorized in its Form Request, which delegates to the MeetingPolicy
 * (a Secretary or Chair of the Group, plus the super-tier, and only while the
 * Group's meetings capability is on). The `can` props on the Meetings tab are UI
 * hints only — the server enforces here regardless.
 */
class MeetingController extends Controller
{
    /**
     * Add a meeting to a Group. The owning Group comes from the route; the fields
     * and links come from the Form Request whitelist. Links (the conventional
     * agenda / minutes / report set) are written alongside the meeting.
     *
     * Behind the `meetings` flag (ADR-0044 §2, §5) the meeting starts as a draft, whatever the
     * request says, with the picked Participant entries and perhaps its agenda. Flag off, it is
     * for its own Group, so it has its Participants when the flag turns on.
     */
    public function store(StoreMeetingRequest $request, Group $group, MeetingFiles $files): RedirectResponse
    {
        $flagOn = Meetings::isOnFor($request->user());
        $data = Arr::except($request->validated(), ['links', 'agenda', 'participants']);

        if ($flagOn) {
            $data['is_published'] = false;
        }

        $meeting = DB::transaction(function () use ($request, $group, $data): Meeting {
            $meeting = $group->meetings()->create($data);
            $this->syncLinks($meeting, $request->validated('links', []));
            MeetingParticipants::sync($meeting, $request->validated('participants', [['type' => ParticipantType::Group->value, 'id' => $group->id]]));

            return $meeting;
        });

        // The agenda may come with the new meeting (ADR-0044 §4); minutes and reports come later.
        if ($flagOn && $request->hasFile('agenda')) {
            $files->attach($meeting, MeetingFileKind::Agenda, $request->file('agenda'), $request->user());
        }

        return back();
    }

    /**
     * Edit a meeting — its fields, its published/hidden state, and its links. The
     * owning Group is fixed at creation. Links are synced wholesale only when the
     * request carries them, so a field-only edit never silently drops them.
     */
    public function update(UpdateMeetingRequest $request, Meeting $meeting): RedirectResponse
    {
        $data = $request->validated();
        $hasLinks = array_key_exists('links', $data);
        $links = $data['links'] ?? [];
        $participants = $data['participants'] ?? null;
        unset($data['links'], $data['participants']);

        // Behind the `meetings` flag, publishing has its own actions (ADR-0044 §5).
        if (Meetings::isOnFor($request->user())) {
            unset($data['is_published']);
        }

        $meeting->update($data);

        if ($hasLinks) {
            $this->syncLinks($meeting, $links);
        }

        // Only present behind the `meetings` flag; left out, the entries stay as they are.
        if ($participants !== null) {
            MeetingParticipants::sync($meeting, $participants);
        }

        return back();
    }

    /**
     * Publish a draft (ADR-0044 §5): it joins the Group's Meetings tab and its Participants'
     * My Calendar. No email is sent. Behind the `meetings` flag (404 off).
     */
    public function publish(PublishMeetingRequest $request, Meeting $meeting): RedirectResponse
    {
        $meeting->update(['is_published' => true]);

        return back();
    }

    /**
     * Move a published meeting back to draft (ADR-0044 §5), keeping the Meeting hours that point
     * at it. Behind the `meetings` flag (404 off).
     */
    public function unpublish(PublishMeetingRequest $request, Meeting $meeting): RedirectResponse
    {
        $meeting->update(['is_published' => false]);

        return back();
    }

    /**
     * Delete a meeting. Its links, Participant entries and file rows cascade at the database,
     * and its stored files are deleted (#1195). Behind the `meetings` flag only a draft may be
     * deleted (DeleteMeetingRequest).
     */
    public function destroy(DeleteMeetingRequest $request, Meeting $meeting, MeetingFiles $files): RedirectResponse
    {
        $files->deleteMeeting($meeting);

        return back();
    }

    /**
     * Replace a meeting's links with the supplied set — the simplest sync for the
     * fixed agenda / minutes / report trio, where each save sends the complete
     * intended state.
     *
     * @param  list<array{kind: string, url: string}>  $links
     */
    private function syncLinks(Meeting $meeting, array $links): void
    {
        $meeting->links()->delete();
        $meeting->links()->createMany($links);
    }
}
