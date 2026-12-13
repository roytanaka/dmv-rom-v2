<?php

namespace App\Http\Requests;

use App\Models\Group;
use App\Models\GroupList;
use App\Rules\AudienceChoiceGroups;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Creating or editing a saved group list (#1012, ADR-0021 §4). Super-tier only, through the
 * Group-less `administer-groups` gate (DMV Settings, ADR-0036). A list has a unique name and one
 * or more Groups a Chosen Shift may name ({@see Group::scopeAudienceChoices()}).
 */
class SaveGroupListRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('administer-groups') ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $list = $this->route('groupList');

        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('group_lists', 'name')->ignore($list instanceof GroupList ? $list->id : null)],
            'group_ids' => [
                'bail',
                'required',
                'array',
                'min:1',
                new AudienceChoiceGroups,
            ],
            'group_ids.*' => ['integer'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'group_ids.required' => trans('group.scheduling_panel.audience_groups_required'),
            'group_ids.min' => trans('group.scheduling_panel.audience_groups_required'),
        ];
    }
}
