<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RefusesGroupTourKind;
use App\Http\Requests\Concerns\ValidatesShiftAudience;
use App\Rules\OnMinuteGrid;
use App\Support\OrgTime;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Editing a Shift (#356, PRD #352, ADR-0021 §2) — its times, capacity, kind or audience.
 * Authorization is structural here, delegating to the ShiftPolicy (the schedule-admin
 * gate on the owning Group). The controller passes `validated()`, never `all()`.
 *
 * Every field is `sometimes`, so a partial payload is valid: raising capacity sends only
 * `capacity`, and it is a single update that disturbs nothing else. When either time is
 * touched, {@see prepareForValidation} backfills the other from the stored Shift so the
 * ordering and Schedule-range rules always see a complete pair — an edit can never move a
 * Shift outside its Schedule. Lowering capacity below the current Sign-up count is blocked
 * once Sign-ups exist (#357).
 */
class UpdateShiftRequest extends FormRequest
{
    use RefusesGroupTourKind;
    use ValidatesShiftAudience;

    /**
     * Authorize against the ShiftPolicy: the actor must be able to edit the route-bound
     * Shift (a schedule admin of its owning Group).
     */
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('shift'));
    }

    /**
     * Backfill the untouched endpoint of the time pair from the stored Shift whenever
     * either endpoint is edited, so the ordering (`after`) and range rules below always
     * validate a complete pair — a partial time edit is still checked against the fixed
     * endpoint it did not send.
     *
     * The two sources carry different zones and must not be treated alike. An endpoint the
     * client sent is a bare `Y-m-d\TH:i` on the organization's wall clock, so it is
     * converted to its UTC instant ({@see OrgTime}); an endpoint backfilled from the stored
     * Shift is already UTC and is taken as-is. Running the stored value through the
     * conversion as well would reinterpret UTC as museum time and walk the Shift five
     * hours earlier on every capacity edit.
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('starts_at') && ! $this->has('ends_at')) {
            return;
        }

        $shift = $this->route('shift');

        $this->merge([
            'starts_at' => $this->has('starts_at')
                ? OrgTime::toUtc($this->input('starts_at'))
                : $shift->starts_at->toDateTimeString(),
            'ends_at' => $this->has('ends_at')
                ? OrgTime::toUtc($this->input('ends_at'))
                : $shift->ends_at->toDateTimeString(),
        ]);
    }

    /**
     * The whitelist of editable fields. Each is `sometimes` so a partial payload is
     * valid. When the times are present (either edited directly or backfilled), `ends_at`
     * must fall after `starts_at` and the pair must sit inside the Schedule's date range
     * ({@see withinRange}). `shift_kind_id`, when present, must still name one of the
     * owning Group's kinds.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $shift = $this->route('shift');
        $groupId = $shift->schedule->group_id;

        return [
            'starts_at' => ['sometimes', 'required', 'date', new OnMinuteGrid],
            'ends_at' => ['sometimes', 'required', 'date', 'after:starts_at', new OnMinuteGrid, $this->withinRange()],
            'capacity' => ['sometimes', 'integer', 'min:1', $this->coversSignUps()],
            'shift_kind_id' => [
                'sometimes',
                'nullable',
                // An active kind, or the Shift's own current kind even when it is retired — so an
                // old Shift stays editable, but a new one can never be moved onto a *different*
                // retired kind (#567, ADR-0021 §3).
                Rule::exists('shift_kinds', 'id')
                    ->where('group_id', $groupId)
                    ->where(fn ($query) => $query->where('active', true)->orWhere('id', $shift->shift_kind_id)),
                $this->notTheGroupTourKind($shift->schedule, $shift->shift_kind_id),
            ],
            ...$this->audienceRules($shift->schedule->group),
        ];
    }

    /**
     * The end-before-start message the Shift dialog shows on its End time field (#1003).
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ends_at.after' => trans('group.scheduling_panel.shift_ends_before_start'),
            ...$this->audienceMessages(),
        ];
    }

    /**
     * A closure rule rejecting a Shift whose instants fall outside its Schedule's date
     * range. Resolved in PHP against the route-bound Shift's Schedule so the comparison
     * never depends on the database engine.
     */
    private function withinRange(): callable
    {
        return function (string $attribute, mixed $value, callable $fail): void {
            $schedule = $this->route('shift')->schedule;
            $startsAt = $this->date('starts_at');

            if ($startsAt === null || ! $schedule->coversInterval($startsAt, $this->date('ends_at'))) {
                $fail('group.scheduling_panel.shift_outside_range')->translate();
            }
        };
    }

    /**
     * A closure rule rejecting a capacity below the Shift's current Sign-up count (#357,
     * ADR-0021 §2). Raising capacity is a single, harmless update; lowering it below the
     * seats already taken would silently strand a Member, so the Scheduler must remove
     * people first, visibly. Counts against the route-bound Shift's live Sign-ups.
     */
    private function coversSignUps(): callable
    {
        return function (string $attribute, mixed $value, callable $fail): void {
            if ((int) $value < $this->route('shift')->signUps()->count()) {
                $fail('group.scheduling_panel.capacity_below_signups')->translate();
            }
        };
    }

    /**
     * Refuse a Booking's Shift (#795, ADR-0032 §1): its times and docents needed are the
     * Booking's, changed through the Booking. A validation rule, not the policy, so it binds
     * super-tier too, while the schedule-admin gate still opens the Shift's seats.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->route('shift')->isBooking()) {
                $validator->errors()->add('shift', trans('group.bookings.booking_shift_locked'));
            }
        });
    }
}
