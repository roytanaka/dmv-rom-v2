<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Publishing or unpublishing a meeting (#1193, ADR-0044 §5). Each route asks its own ability —
 * `publish` or `unpublish` — of the MeetingPolicy, named by the route's action. The Group must
 * still run meetings: the super-tier's `Gate::before` grant skips the policy's capability guard,
 * so it is checked here too (404, as the Meetings tab answers).
 */
class PublishMeetingRequest extends FormRequest
{
    /**
     * Authorize against the MeetingPolicy ability the route's action names.
     */
    public function authorize(): bool
    {
        $meeting = $this->route('meeting');

        abort_unless($meeting->group->has_meetings, 404);

        return $this->user()->can($this->route()->getActionMethod(), $meeting);
    }

    /**
     * No body fields accompany a publish or unpublish.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
