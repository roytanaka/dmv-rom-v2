<?php

namespace App\Http\Requests;

use App\Models\Schedule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Turning a Group's "Choose who can sign up" setting on or off (#1012, ADR-0021 §4). Authorized
 * structurally on the SchedulePolicy's `updateAudiences` gate (a Scheduler or Chair of the Group,
 * plus the super-tier, only while scheduling is on). The controller passes `validated()`.
 */
class UpdateAudienceSettingsRequest extends FormRequest
{
    /** Authorize against the SchedulePolicy, reached on the route-bound Group. */
    public function authorize(): bool
    {
        return $this->user()->can('updateAudiences', [Schedule::class, $this->route('group')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'chosen_audiences' => ['required', 'boolean'],
        ];
    }
}
