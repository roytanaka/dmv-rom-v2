<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\RefusesGroupTourKind;
use App\Http\Requests\Concerns\ValidatesShiftAudience;
use App\Models\Shift;
use App\Rules\OnMinuteGrid;
use App\Support\OrgTime;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Adding a Shift to a Schedule (#356, PRD #352, ADR-0021 §2). The mutation is authorized
 * structurally here — `authorize()` resolves the route-bound Schedule and delegates to
 * the ShiftPolicy, never returning `true` blindly — and `rules()` is a whitelist of
 * exactly the Shift's authored fields. The controller passes `validated()`, never
 * `all()`.
 *
 * The date range is enforced at authoring time: a Shift whose times fall outside its
 * Schedule's `[starts_on, ends_on]` is rejected, so the range and its contents can never
 * disagree (ADR-0021 §2). An optional `shift_kind_id` must name one of the owning Group's
 * own kinds. `capacity` and `audience` fall to the database defaults (1, `group`) when
 * absent — the permissive `open` case is always a deliberate choice.
 */
class StoreShiftRequest extends FormRequest
{
    use RefusesGroupTourKind;
    use ValidatesShiftAudience;

    /**
     * Authorize against the ShiftPolicy: the actor must be able to add a Shift to the
     * route-bound Schedule (a Scheduler / Chair / super-tier of its Group, scheduling on).
     */
    public function authorize(): bool
    {
        return $this->user()->can('create', [Shift::class, $this->route('schedule')]);
    }

    /**
     * Read `starts_at` / `ends_at` as the organization's wall clock and hand the validator
     * the equivalent UTC instants, which is how they are stored ({@see OrgTime}). The
     * client's `<input type="datetime-local">` sends a bare `Y-m-d\TH:i` with no offset,
     * so without this the app timezone (UTC) would be assumed and a 9am Shift at the
     * museum would be stored — and read back — as 5am. (Prior art: `held_at` on
     * {@see StoreMeetingRequest}.)
     */
    protected function prepareForValidation(): void
    {
        foreach (['starts_at', 'ends_at'] as $field) {
            if ($this->has($field)) {
                $this->merge([$field => OrgTime::toUtc($this->input($field))]);
            }
        }
    }

    /**
     * The whitelist of fields a Shift may set. `ends_at` is required and must fall after
     * `starts_at` — a Shift has a positive duration and duration is always derived from
     * the pair. Both instants must sit inside the Schedule's date range
     * ({@see Schedule::coversInterval}). `shift_kind_id` is optional and, when given, must
     * be one of the owning Group's kinds. `capacity` defaults to 1 and `audience` to
     * `group` when absent.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $schedule = $this->route('schedule');

        return [
            'starts_at' => ['required', 'date', new OnMinuteGrid],
            'ends_at' => ['required', 'date', 'after:starts_at', new OnMinuteGrid, $this->withinRange()],
            'capacity' => ['sometimes', 'integer', 'min:1'],
            'shift_kind_id' => [
                'nullable',
                // Only an *active* kind may go on a new Shift — a retired kind still labels the
                // Shifts already carrying it, but is no longer offered (#567, ADR-0021 §3).
                Rule::exists('shift_kinds', 'id')
                    ->where('group_id', $schedule->group_id)
                    ->where('active', true),
                $this->notTheGroupTourKind($schedule),
            ],
            ...$this->audienceRules($schedule->group),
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
     * A closure rule rejecting a Shift whose instants fall outside the Schedule's date
     * range. Resolved in PHP against the route-bound Schedule so the comparison never
     * depends on the database engine.
     */
    private function withinRange(): callable
    {
        return function (string $attribute, mixed $value, callable $fail): void {
            $schedule = $this->route('schedule');
            $startsAt = $this->date('starts_at');

            if ($startsAt === null || ! $schedule->coversInterval($startsAt, $this->date('ends_at'))) {
                $fail('group.scheduling_panel.shift_outside_range')->translate();
            }
        };
    }

    /**
     * Refuse a hand-made Shift on a month's group-tour Schedule (#795, ADR-0032 §4): its Shifts
     * come only from Bookings. A validation rule, not the policy, so it binds super-tier too.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->route('schedule')->isGroupTour()) {
                $validator->errors()->add('schedule', trans('group.bookings.group_tour_schedule_locked'));
            }
        });
    }
}
