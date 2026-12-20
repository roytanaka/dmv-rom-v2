<?php

namespace App\Http\Controllers;

use App\Models\MeetingFile;
use App\Policies\MeetingPolicy;
use App\Support\FileResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serve one meeting file (#1195, ADR-0044 §4) under its original filename, after
 * {@see MeetingPolicy::viewFiles()}: a meeting's Participants (once published), whoever manages its
 * Group, and the super-tier. A PDF or image opens in the browser, anything else downloads;
 * `?download=1` always downloads. A report the Legacy import found as a web address redirects
 * after the same check. Not written to the Download log, which stays the Document library's.
 * Behind the `meetings` flag (404 off).
 */
class DownloadMeetingFileController extends Controller
{
    public function __invoke(Request $request, MeetingFile $meetingFile): StreamedResponse|RedirectResponse
    {
        $meeting = $meetingFile->meeting;

        // The capability check comes first so it holds for the super-tier too.
        MeetingPolicy::abortUnlessGroupRunsMeetings($meeting);

        Gate::authorize('viewFiles', $meeting);

        if ($meetingFile->url !== null) {
            return redirect()->away($meetingFile->url);
        }

        abort_unless(
            $meetingFile->storage_path !== null && Storage::disk('local')->exists($meetingFile->storage_path),
            404,
        );

        return FileResponse::make(
            $meetingFile->storage_path,
            $meetingFile->original_filename,
            $meetingFile->mime_type,
            ['application/pdf', ...FileResponse::INLINE_IMAGE_MIMES],
            $request->boolean('download'),
        );
    }
}
