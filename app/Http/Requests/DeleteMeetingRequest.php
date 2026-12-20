<?php

namespace App\Http\Requests;

use App\Features\Meetings;
use App\Policies\MeetingPolicy;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Deleting a meeting (#193, PRD #186). Authorization lives here, delegating to the
 * MeetingPolicy (an officer of the owning Group, or the super-tier); there are no
 * fields to validate. Deleting a meeting cascades to its links at the database.
 */
class DeleteMeetingRequest extends FormRequest
{
    /**
     * Authorize against the MeetingPolicy: the actor must be able to delete the
     * route-bound meeting. Behind the `meetings` flag only a draft may be deleted (ADR-0044 §5),
     * checked here as well as in the policy because the super-tier's `Gate::before` grant skips
     * the policy.
     */
    public function authorize(): bool
    {
        $meeting = $this->route('meeting');

        MeetingPolicy::abortUnlessGroupRunsMeetings($meeting);

        if (Meetings::isOnFor($this->user()) && $meeting->is_published) {
            return false;
        }

        return $this->user()->can('delete', $meeting);
    }

    /**
     * No body fields accompany a delete.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
