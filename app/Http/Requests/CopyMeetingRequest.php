<?php

namespace App\Http\Requests;

use App\Policies\MeetingPolicy;
use App\Rules\MeetingParticipantEntry;
use App\Rules\OnMinuteGrid;
use App\Support\OrgTime;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Copying a meeting into a new draft (#1197, ADR-0044 §5). The dialog opens on the copy with the
 * source's title, location and video link and a blank date; the copy is saved only once the
 * Secretary chooses that date, so no dateless meeting is ever stored. The Participant entries
 * start as the source's; the dialog's picker may change them (#1194), and left out, the source's
 * are copied server-side. The description and files never carry over.
 *
 * The Group must still run meetings: the super-tier's `Gate::before` grant skips the policy's
 * capability guard, so it is checked here too (404, as the Meetings tab answers).
 */
class CopyMeetingRequest extends FormRequest
{
    /**
     * Authorize against the MeetingPolicy's `copy` ability on the route-bound source meeting.
     */
    public function authorize(): bool
    {
        $meeting = $this->route('meeting');

        MeetingPolicy::abortUnlessGroupRunsMeetings($meeting);

        return $this->user()->can('copy', $meeting);
    }

    /**
     * Read `held_at` as the organization's wall clock ({@see StoreMeetingRequest}).
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('held_at')) {
            $this->merge(['held_at' => OrgTime::toUtc($this->input('held_at'))]);
        }
    }

    /**
     * The fields the copy dialog edits. The date is required: it is the reason for the dialog.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'held_at' => ['required', 'date', new OnMinuteGrid],
            'location' => ['nullable', 'string', 'max:255'],
            'video_url' => ['nullable', 'url', 'max:2048'],
            ...MeetingParticipantEntry::fieldRules(required: false),
        ];
    }

    /**
     * Messages for the Participant entries, in the reader's language.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return MeetingParticipantEntry::messages();
    }
}
