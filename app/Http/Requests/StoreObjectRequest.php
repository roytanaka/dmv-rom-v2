<?php

namespace App\Http\Requests;

use App\Models\Schedule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Adding an Object to a Group's handling collection (#584, #1058, ADR-0026 §3) — a name and an
 * optional comment. The
 * mutation is authorized structurally here: `authorize()` resolves the route-bound Group and
 * delegates to the SchedulePolicy's `manageObjects` gate (a Scheduler or Chair of the Group, plus
 * the super-tier, only while scheduling is on), never returning `true` blindly. The controller
 * makes the new Object Available.
 *
 * The name and comment are officer-authored content, stored as-authored — never translated
 * (ADR-0004). The name must be unique within the Group, Archived Objects included (ADR-0039 §3a);
 * the same name is free in a different Group, so the uniqueness is scoped to `group_id`.
 */
class StoreObjectRequest extends FormRequest
{
    /**
     * Authorize against the SchedulePolicy on the route-bound Group; the policy is resolved by the
     * class name passed alongside it.
     */
    public function authorize(): bool
    {
        return $this->user()->can('manageObjects', [Schedule::class, $this->route('group')]);
    }

    /**
     * The whitelist is the Object's authored fields. The name is required and unique among *this*
     * Group's Objects in every status — a duplicate within the Group is rejected, the same name in
     * a different Group is allowed. The comment is optional, up to 255 characters.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('objects', 'name')->where('group_id', $this->route('group')->getKey()),
            ],
            'comment' => ['nullable', 'string', 'max:255'],
        ];
    }
}
