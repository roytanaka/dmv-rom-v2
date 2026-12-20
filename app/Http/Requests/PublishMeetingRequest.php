<?php

namespace App\Http\Requests;

use App\Policies\MeetingPolicy;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Publishing or unpublishing a meeting (#1193, ADR-0044 §5). Each route asks its own ability —
 * `publish` or `unpublish` — of the MeetingPolicy, by route name. The Group must
 * still run meetings: the super-tier's `Gate::before` grant skips the policy's capability guard,
 * so it is checked here too (404, as the Meetings tab answers).
 */
class PublishMeetingRequest extends FormRequest
{
    /** The MeetingPolicy ability each route asks. */
    private const ABILITIES = ['meetings.publish' => 'publish', 'meetings.unpublish' => 'unpublish'];

    /**
     * Authorize against the MeetingPolicy ability the route asks.
     */
    public function authorize(): bool
    {
        $meeting = $this->route('meeting');

        MeetingPolicy::abortUnlessGroupRunsMeetings($meeting);

        return $this->user()->can(self::ABILITIES[$this->route()->getName()], $meeting);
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
