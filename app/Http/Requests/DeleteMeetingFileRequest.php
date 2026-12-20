<?php

namespace App\Http\Requests;

use App\Policies\MeetingPolicy;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Removing one file from a meeting (#1195, ADR-0044 §4). Authorized against the MeetingPolicy on
 * the file's meeting; the Group must still run meetings, checked here as well because the
 * super-tier's `Gate::before` grant skips the policy (404, as the Meetings tab answers).
 */
class DeleteMeetingFileRequest extends FormRequest
{
    /**
     * Authorize against the MeetingPolicy: the actor must manage the file's meeting's Group.
     */
    public function authorize(): bool
    {
        $meeting = $this->route('meetingFile')->meeting;

        MeetingPolicy::abortUnlessGroupRunsMeetings($meeting);

        return $this->user()->can('removeFile', $meeting);
    }

    /**
     * No body fields accompany a removal.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
