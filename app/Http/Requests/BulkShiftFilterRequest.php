<?php

namespace App\Http\Requests;

use App\Rules\OnMinuteGrid;
use App\Support\Scheduling\BulkShiftMatch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The filter that names existing Shifts for a bulk action on a Schedule (ADR-0021 §2, §5):
 * the same whitelist as {@see BulkStoreShiftRequest}, so re-submitting the create filter
 * selects the rows it made. {@see BulkShiftMatch} applies it. Each bulk action extends this
 * with its own authorization and any extra fields.
 */
abstract class BulkShiftFilterRequest extends FormRequest
{
    /**
     * The start / end time pairs, capacity, kind, days of week, and the date range that
     * together name the rows to act on.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $schedule = $this->route('schedule');

        return [
            'times' => ['required', 'array', 'min:1'],
            'times.*.starts_time' => ['required', 'date_format:H:i', new OnMinuteGrid],
            'times.*.ends_time' => ['required', 'date_format:H:i', 'after:times.*.starts_time', new OnMinuteGrid],
            'capacity' => ['sometimes', 'integer', 'min:1'],
            'shift_kind_id' => [
                'nullable',
                Rule::exists('shift_kinds', 'id')->where('group_id', $schedule->group_id),
            ],
            'days_of_week' => ['required', 'array', 'min:1'],
            'days_of_week.*' => ['integer', 'between:0,6'],
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
        ];
    }
}
