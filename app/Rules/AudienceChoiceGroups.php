<?php

namespace App\Rules;

use App\Models\Group;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A list of Group ids that a Chosen Shift or a saved group list may name (#1012, ADR-0021 §4):
 * each id must be an active Group other than the root and Containers
 * ({@see Group::scopeAudienceChoices()}). One query for the whole list.
 */
class AudienceChoiceGroups implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ids = collect((array) $value)->map(fn ($id) => (int) $id)->unique();

        if (Group::query()->audienceChoices()->whereKey($ids->all())->count() !== $ids->count()) {
            $fail('group.scheduling_panel.audience_groups_invalid')->translate();
        }
    }
}
