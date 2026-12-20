<?php

namespace App\Http\Controllers;

use App\Http\Requests\CopyMeetingRequest;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Copy a meeting (#1197, ADR-0044 §5), so a recurring meeting takes seconds to set up. The copy
 * is a new draft of the same Group with the dialog's title, date, location and video link and
 * every Participant entry of the source. It has no description and no files. The source is
 * left as it is. Behind the `meetings` flag (404 off).
 */
class CopyMeetingController extends Controller
{
    public function __invoke(CopyMeetingRequest $request, Meeting $meeting): RedirectResponse
    {
        DB::transaction(function () use ($request, $meeting): void {
            $copy = $meeting->group->meetings()->create([
                ...$request->validated(),
                'is_published' => false,
            ]);

            $copy->participants()->createMany($meeting->participants
                ->map(fn (MeetingParticipant $entry) => $entry->only(['type', 'group_id', 'member_id']))
                ->all());
        });

        return back();
    }
}
