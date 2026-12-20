<?php

namespace App\Http\Requests;

use App\Enums\MeetingLinkKind;
use App\Models\Group;
use App\Models\Meeting;
use App\Policies\MeetingPolicy;
use App\Rules\DocumentFile;
use App\Rules\MeetingParticipantEntry;
use App\Rules\OnMinuteGrid;
use App\Support\OrgTime;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding a meeting to a Group (#193, PRD #186). The mutation is authorized
 * structurally here — `authorize()` resolves the route-bound Group and delegates to
 * the MeetingPolicy, never returning `true` blindly — and `rules()` is a whitelist
 * of exactly the meeting fields plus its labelled links. The controller passes
 * `validated()`, never `all()`.
 */
class StoreMeetingRequest extends FormRequest
{
    /**
     * Authorize against the MeetingPolicy: the actor must be able to add a meeting
     * to the route-bound Group (Secretary / Chair / super-tier, meetings on).
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', [Meeting::class, $this->route('group')]);
    }

    /**
     * Read `held_at` as the organization's wall clock and hand the validator the
     * equivalent UTC instant, which is how it is stored ({@see OrgTime}). The
     * client's `<input type="datetime-local">` sends a bare `Y-m-d\TH:i` with no
     * offset, so without this the app timezone (UTC) would be assumed and 11am at
     * the museum would be stored — and read back — as 7am.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('held_at')) {
            $this->merge(['held_at' => OrgTime::toUtc($this->input('held_at'))]);
        }
    }

    /**
     * The whitelist of fields a meeting may set. `title` / `description` /
     * `location` are member-authored content; `video_url` is a plain external link;
     * `is_published` is the drafting flag (defaults published at the DB). `links`
     * is the conventional agenda / minutes / report set — each a labelled URL, with
     * at most one of each kind.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:10000'],
            'held_at' => ['required', 'date', new OnMinuteGrid],
            'location' => ['nullable', 'string', 'max:255'],
            'video_url' => ['nullable', 'url', 'max:2048'],
            'is_published' => ['sometimes', 'boolean'],
            'links' => ['sometimes', 'array'],
            'links.*.kind' => ['required', Rule::enum(MeetingLinkKind::class), 'distinct'],
            'links.*.url' => ['required', 'url', 'max:2048'],
            // Behind the `meetings` flag, who the meeting is for (#1194, ADR-0044 §2).
            ...(MeetingPolicy::flagOn($this->user()) ? MeetingParticipantEntry::fieldRules(required: true) : []),
            // Behind the `meetings` flag (#1195, ADR-0044 §4): an optional agenda, with the
            // Document library's types and size limit. Skipped when none is sent.
            'agenda' => [Rule::excludeIf(! $this->hasFile('agenda') && blank($this->input('agenda'))), new DocumentFile],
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
