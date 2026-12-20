<?php

namespace App\Rules;

use App\Enums\ParticipantType;
use App\Models\Member;
use App\Support\Meetings\MeetingParticipants;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * One picked Participant entry, `{type, id}` (#1194, ADR-0044 §2): a `group` or `executive`
 * entry must name a Group the picker offers ({@see MeetingParticipants::pickableGroups()}), so an
 * unknown, archived or expired Group is refused; a `member` entry must name a Member with a
 * record. The picker offers only these; this is the server's copy of that rule.
 */
class MeetingParticipantEntry implements ValidationRule
{
    /**
     * The `participants` field's rules for a meeting Form Request, behind the `meetings` flag: at
     * least one entry, each one the picker could offer. `required` on create; on edit the field
     * may be left out (the entries stay), but sent empty it fails.
     *
     * @return array<string, array<mixed>>
     */
    public static function fieldRules(bool $required): array
    {
        return [
            'participants' => [$required ? 'required' : 'sometimes', 'array', 'min:1'],
            'participants.*' => [new self],
        ];
    }

    /**
     * The `participants` field's messages, in the reader's language.
     *
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'participants.required' => __('group.meetings.participants_required'),
            'participants.min' => __('group.meetings.participants_required'),
        ];
    }

    /**
     * Fail when the entry's shape, type or target is not one the picker could have offered.
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = is_array($value) && is_string($value['type'] ?? null) ? ParticipantType::tryFrom($value['type']) : null;
        $id = is_array($value) ? filter_var($value['id'] ?? null, FILTER_VALIDATE_INT) : false;

        $known = match (true) {
            $type === null, $id === false => false,
            $type === ParticipantType::Member => Member::query()->whereKey($id)->exists(),
            default => MeetingParticipants::pickableGroups()->whereKey($id)->exists(),
        };

        if (! $known) {
            $fail('group.meetings.participant_unknown')->translate();
        }
    }
}
