<?php

namespace App\Http\Requests;

use App\Enums\PostAudience;
use App\Http\Requests\Concerns\ValidatesPostContent;
use App\Models\Group;
use App\Models\Post;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Posting to News (ADR-0040, ADR-0017 §4). `authorize()` resolves the chosen Audience from the
 * request and re-asks the PostPolicy, so a Member can never post to an Audience the composer
 * would not have offered. An unknown Audience or Group fails closed. A body with nothing left
 * after sanitising is refused ({@see ValidatesPostContent}).
 */
class StorePostRequest extends FormRequest
{
    use ValidatesPostContent;

    public function authorize(): bool
    {
        $audience = PostAudience::tryFrom((string) $this->input('audience'));

        if ($audience === PostAudience::AllMembers) {
            return $this->user()->can('create', [Post::class, null]);
        }

        $group = $audience === PostAudience::Group ? $this->group() : null;

        return $group !== null && $this->user()->can('create', [Post::class, $group]);
    }

    /** The Group a Group Post names, or null. */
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
            ...$this->postContentRules(),
            // "Also email it" (#983): also send the Post as a Broadcast to the same Audience.
            'email' => ['sometimes', 'boolean'],
            // "Pin it" (#985): pin the new Post, replacing its Audience's previous pin.
            'pinned' => ['sometimes', 'boolean'],
        ];
    }
}
