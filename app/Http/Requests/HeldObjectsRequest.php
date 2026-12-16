<?php

namespace App\Http\Requests;

use App\Models\HandlingObject;
use App\Models\Shift;
use App\Rules\OnMinuteGrid;
use App\Support\Objects\HeldObjects;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Asking which of a Group's Objects are already held at a time the picker is about to reserve them
 * for (#1061, ADR-0039 §7). The time is an existing Shift (`shift`: a take or a placement) or a
 * written one (`starts_at` on the org wall clock, `units`, optional `shift_kind_id`: write my
 * shift). `editing` names the Shift an owner is editing. Gated like the tab: 404 unless the Group
 * keeps Objects and runs scheduling, then the HandlingObjectPolicy's `view` (current Members).
 */
class HeldObjectsRequest extends FormRequest
{
    /**
     * Authorize against the HandlingObjectPolicy on the route-bound Group.
     */
    public function authorize(): bool
    {
        $group = $this->route('group');
        abort_unless($group->has_objects && $group->has_scheduling, 404);

        return $this->user()->can('view', [HandlingObject::class, $group]);
    }

    /**
     * Either an existing Shift or a written start and length; ids are resolved against the Group
     * by {@see HeldObjects}, so another Group's Shift is a 404 there.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'shift' => ['required_without:starts_at', 'integer'],
            // On the write-my-shift grid, as the save requires (ADR-0028).
            'starts_at' => ['required_without:shift', 'date', new OnMinuteGrid(15)],
            'units' => ['required_with:starts_at', 'integer', 'min:1', 'max:'.Shift::SELF_SERVE_MAX_UNITS],
            'shift_kind_id' => ['nullable', 'integer'],
            'editing' => ['nullable', 'integer'],
        ];
    }
}
