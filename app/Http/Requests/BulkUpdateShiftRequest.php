<?php

namespace App\Http\Requests;

use App\Http\Controllers\ShiftController;
use App\Http\Requests\Concerns\RefusesGroupTourKind;
use App\Models\Shift;
use App\Policies\ShiftPolicy;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Bulk Change kind on a Schedule's Shifts (#1097, PRD #1094, ADR-0021 §5) — bulk Delete's
 * filter, which names the Shifts by their *current* kind, plus a required `new_shift_kind_id`.
 *
 * The new kind is held to the same rule as a bulk-created Shift's kind: an active kind of the
 * Schedule's own Group, never the Booking-only group-tour kind. It may not be null (a month of
 * Shifts never loses its kind by mistake) and must differ from the current kind, so a run that
 * would change nothing is refused. The current kind in the filter stays nullable.
 *
 * Authorization is the schedule-admin gate ({@see ShiftPolicy::updateAny}); the per-row rules
 * (no Sign-ups, not started) are skipped and reported ({@see ShiftController::bulkUpdate}).
 */
class BulkUpdateShiftRequest extends BulkShiftFilterRequest
{
    use RefusesGroupTourKind;

    public function authorize(): bool
    {
        return $this->user()->can('updateAny', [Shift::class, $this->route('schedule')]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $schedule = $this->route('schedule');

        return [
            ...parent::rules(),
            'new_shift_kind_id' => [
                'required',
                'integer',
                Rule::exists('shift_kinds', 'id')
                    ->where('group_id', $schedule->group_id)
                    ->where('active', true),
                $this->notTheGroupTourKind($schedule),
                function (string $attribute, mixed $value, callable $fail): void {
                    $current = $this->input('shift_kind_id');

                    if ($current !== null && (int) $value === (int) $current) {
                        $fail('group.scheduling_panel.bulk.same_kind_refused')->translate();
                    }
                },
            ],
        ];
    }
}
