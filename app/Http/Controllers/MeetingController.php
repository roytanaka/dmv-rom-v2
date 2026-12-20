<?php

namespace App\Http\Controllers;

use App\Enums\ParticipantType;
use App\Http\Requests\DeleteMeetingRequest;
use App\Http\Requests\PublishMeetingRequest;
use App\Http\Requests\StoreMeetingRequest;
use App\Http\Requests\UpdateMeetingRequest;
use App\Models\Group;
use App\Models\Meeting;
use App\Policies\MeetingPolicy;
use Illuminate\Http\RedirectResponse;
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
     * request says, with the picked Participant entries (the dialog starts them as its own Group).
     */
    public function store(StoreMeetingRequest $request, Group $group): RedirectResponse
    {
        $data = $request->validated();
        $links = $data['links'] ?? [];
        $participants = $data['participants'] ?? [];
        unset($data['links'], $data['participants']);

        $flagOn = MeetingPolicy::flagOn($request->user());
        if ($flagOn) {
            $data['is_published'] = false;
        }

        DB::transaction(function () use ($group, $data, $links, $participants, $flagOn): void {
            $meeting = $group->meetings()->create($data);
            $this->syncLinks($meeting, $links);

            if ($flagOn) {
                $this->syncParticipants($meeting, $participants);
            }
        });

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
        if (MeetingPolicy::flagOn($request->user())) {
            unset($data['is_published']);
        }

        $meeting->update($data);

        if ($hasLinks) {
            $this->syncLinks($meeting, $links);
        }

        // Only present behind the `meetings` flag; left out, the entries stay as they are.
        if ($participants !== null) {
            $this->syncParticipants($meeting, $participants);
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
     * Delete a meeting. Its links and Participant entries cascade at the database. Behind the
     * `meetings` flag only a draft may be deleted (DeleteMeetingRequest).
     */
    public function destroy(DeleteMeetingRequest $request, Meeting $meeting): RedirectResponse
    {
        $meeting->delete();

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

    /**
     * Replace a meeting's Participant entries with the picked set (#1194, ADR-0044 §2), each save
     * sending the whole intended set. A repeated pick is kept once.
     *
     * @param  list<array{type: string, id: int|string}>  $entries
     */
    private function syncParticipants(Meeting $meeting, array $entries): void
    {
        $rows = collect($entries)
            ->map(function (array $entry): array {
                $type = ParticipantType::from($entry['type']);

                return [
                    'type' => $type,
                    'group_id' => $type === ParticipantType::Member ? null : (int) $entry['id'],
                    'member_id' => $type === ParticipantType::Member ? (int) $entry['id'] : null,
                ];
            })
            ->unique(fn (array $row): string => $row['type']->value.':'.($row['group_id'] ?? $row['member_id']))
            ->values()
            ->all();

        $meeting->participants()->delete();
        $meeting->participants()->createMany($rows);
    }
}
