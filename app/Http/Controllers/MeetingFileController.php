<?php

namespace App\Http\Controllers;

use App\Enums\MeetingFileKind;
use App\Http\Requests\DeleteMeetingFileRequest;
use App\Http\Requests\StoreMeetingFileRequest;
use App\Models\Meeting;
use App\Models\MeetingFile;
use App\Support\Meetings\MeetingFiles;
use Illuminate\Http\RedirectResponse;

/**
 * A meeting's files (#1195, ADR-0044 §4): upload (an agenda or minutes replaces the earlier
 * one; reports accumulate) and remove. Each write is authorized in its Form Request through the
 * MeetingPolicy. Behind the `meetings` flag (404 off). Downloads are
 * {@see DownloadMeetingFileController}.
 */
class MeetingFileController extends Controller
{
    public function store(StoreMeetingFileRequest $request, Meeting $meeting, MeetingFiles $files): RedirectResponse
    {
        $files->attach(
            $meeting,
            MeetingFileKind::from($request->validated('kind')),
            $request->file('file'),
            $request->user(),
            $request->validated('name'),
        );

        return back();
    }

    public function destroy(DeleteMeetingFileRequest $request, MeetingFile $meetingFile, MeetingFiles $files): RedirectResponse
    {
        $files->remove($meetingFile);

        return back();
    }
}
