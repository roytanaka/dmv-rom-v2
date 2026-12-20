<?php

namespace App\Http\Requests;

use App\Enums\MeetingFileKind;
use App\Policies\MeetingPolicy;
use App\Rules\DocumentFile;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Uploading one file to a meeting (#1195, ADR-0044 §4): its agenda or minutes, which replace any
 * earlier one, or a named report. The file takes the Document library's types and size limit
 * ({@see DocumentFile}). The Group must still run meetings: the super-tier's `Gate::before` grant
 * skips the policy's capability guard, so it is checked here too (404, as the Meetings tab answers).
 */
class StoreMeetingFileRequest extends FormRequest
{
    /**
     * Authorize against the MeetingPolicy: the actor must manage the route-bound meeting's Group.
     */
    public function authorize(): bool
    {
        $meeting = $this->route('meeting');

        MeetingPolicy::abortUnlessGroupRunsMeetings($meeting);

        return $this->user()->can('uploadFile', $meeting);
    }

    /**
     * The kind, a report's name, and the file.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(MeetingFileKind::class)],
            'name' => [Rule::requiredIf($this->input('kind') === MeetingFileKind::Report->value), 'nullable', 'string', 'max:255'],
            'file' => [new DocumentFile],
        ];
    }
}
