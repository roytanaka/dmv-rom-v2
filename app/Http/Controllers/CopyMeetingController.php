<?php

namespace App\Http\Controllers;

use App\Http\Requests\CopyMeetingRequest;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Support\Meetings\MeetingParticipants;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Copy a meeting (#1197, ADR-0044 §5), so a recurring meeting takes seconds to set up. The copy
 * is a new draft of the same Group with the dialog's title, date, location and video link and
 * the Participant entries the dialog sent, or else every entry of the source. It has no
 * description and no files. The source is left as it is. Behind the `meetings` flag (404 off).
 */
class CopyMeetingController extends Controller
{
    public function __invoke(CopyMeetingRequest $request, Meeting $meeting): RedirectResponse
    {
        $data = $request->validated();
        $participants = $data['participants'] ?? null;
        unset($data['participants']);

        DB::transaction(function () use ($data, $participants, $meeting): void {
            $copy = $meeting->group->meetings()->create([
                ...$data,
                'is_published' => false,
            ]);

            // The entries the dialog's picker sent (#1194); left out, the source's.
            if ($participants !== null) {
                MeetingParticipants::sync($copy, $participants);

                return;
            }

            $copy->participants()->createMany($meeting->participants
                ->map(fn (MeetingParticipant $entry) => $entry->only(['type', 'group_id', 'member_id']))
                ->all());
        });

        return back();
    }
}
