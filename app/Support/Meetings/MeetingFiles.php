<?php

namespace App\Support\Meetings;

use App\Enums\MeetingFileKind;
use App\Models\Meeting;
use App\Models\MeetingFile;
use App\Models\Member;
use App\Support\DocumentStorage;
use Illuminate\Http\UploadedFile;

/**
 * A meeting's files (#1195, ADR-0044 §4): the one place that writes them, so the New meeting
 * dialog's agenda and the files routes keep the same rules. An agenda or minutes upload replaces
 * the meeting's earlier one, and the old stored file goes only once the new row is in place.
 */
final class MeetingFiles
{
    public function __construct(private DocumentStorage $storage) {}

    /**
     * Store an already validated upload as the meeting's file of the given kind.
     */
    public function attach(Meeting $meeting, MeetingFileKind $kind, UploadedFile $file, Member $uploader, ?string $name = null): MeetingFile
    {
        $replaced = $kind->isSingle()
            ? $meeting->files()->where('kind', $kind)->get()
            : collect();

        $stored = $meeting->files()->create([
            ...$this->storage->store($file),
            'kind' => $kind,
            'name' => $kind === MeetingFileKind::Report ? $name : null,
            'uploaded_by_id' => $uploader->id,
        ]);

        $replaced->each(fn (MeetingFile $old) => $this->remove($old));

        return $stored;
    }

    /**
     * Remove one file and its stored copy.
     */
    public function remove(MeetingFile $file): void
    {
        $file->delete();

        if ($file->storage_path !== null) {
            $this->storage->delete($file->storage_path);
        }
    }

    /**
     * Delete a meeting and every stored file it held. The rows cascade at the database.
     */
    public function deleteMeeting(Meeting $meeting): void
    {
        $paths = $meeting->files()->whereNotNull('storage_path')->pluck('storage_path');

        $meeting->delete();

        $paths->each(fn (string $path) => $this->storage->delete($path));
    }
}
