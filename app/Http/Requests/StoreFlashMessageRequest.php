<?php

namespace App\Http\Requests;

use App\Enums\PostAudience;
use App\Http\Requests\Concerns\ValidatesFlashMessageContent;
use App\Models\FlashMessage;
use App\Models\Group;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Writing a Flash Message (ADR-0043 §3–§4). `authorize()` resolves the chosen Audience and
 * re-asks the FlashMessagePolicy, so nobody sends to an Audience the form would not have offered.
 * An unknown Audience or Group fails closed.
 */
class StoreFlashMessageRequest extends FormRequest
{
    use ValidatesFlashMessageContent;

    public function authorize(): bool
    {
        $audience = PostAudience::tryFrom((string) $this->input('audience'));

        if ($audience === PostAudience::AllMembers) {
            return $this->user()->can('create', [FlashMessage::class, null]);
        }

        $group = $audience === PostAudience::Group ? $this->group() : null;

        return $group !== null && $this->user()->can('create', [FlashMessage::class, $group]);
    }

    /** The Group a Group message names, or null. */
    public function group(): ?Group
    {
        $id = $this->input('group_id');

        return is_numeric($id) ? Group::find((int) $id) : null;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'audience' => ['required', Rule::enum(PostAudience::class)],
            'group_id' => ['nullable', 'required_if:audience,'.PostAudience::Group->value, 'integer', 'exists:groups,id'],
            ...$this->flashContentRules(),
        ];
    }
}
