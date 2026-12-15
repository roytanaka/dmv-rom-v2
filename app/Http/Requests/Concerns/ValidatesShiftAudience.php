<?php

namespace App\Http\Requests\Concerns;

use App\Enums\ShiftAudience;
use App\Models\Group;
use App\Rules\AudienceChoiceGroups;
use Illuminate\Validation\Rule;

/**
 * The `audience` and `audience_group_ids` rules the three Shift write seams share (#1012,
 * ADR-0021 §4): New shift, Edit shift and Bulk create.
 *
 * - `chosen` is accepted only while the owning Group has `chosen_audiences` on. Turning the
 *   setting off leaves existing Chosen Shifts as saved, but an edit that sends `chosen` must
 *   then pick `group` or `open`.
 * - `chosen` needs one or more pickable Groups ({@see Group::scopeAudienceChoices()}). For `group`
 *   and `open` the Groups are excluded from `validated()`, so nothing stale is stored.
 */
trait ValidatesShiftAudience
{
    /**
     * @return array<string, array<mixed>>
     */
    protected function audienceRules(Group $owner): array
    {
        return [
            'audience' => [
                'sometimes',
                Rule::enum(ShiftAudience::class),
                function (string $attribute, mixed $value, callable $fail) use ($owner): void {
                    if ($value === ShiftAudience::Chosen->value && ! $owner->chosen_audiences) {
                        $fail('group.scheduling_panel.audience_chosen_off')->translate();
                    }
                },
            ],
            'audience_group_ids' => [
                'exclude_unless:audience,'.ShiftAudience::Chosen->value,
                'required',
                'array',
                'min:1',
                new AudienceChoiceGroups,
            ],
            'audience_group_ids.*' => ['exclude_unless:audience,'.ShiftAudience::Chosen->value, 'integer'],
        ];
    }

    /**
     * One message for an empty pick, whichever rule caught it.
     *
     * @return array<string, string>
     */
    protected function audienceMessages(): array
    {
        return [
            'audience_group_ids.required' => trans('group.scheduling_panel.audience_groups_required'),
            'audience_group_ids.min' => trans('group.scheduling_panel.audience_groups_required'),
        ];
    }
}
