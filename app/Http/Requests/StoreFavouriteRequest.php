<?php

namespace App\Http\Requests;

use App\Enums\ObjectStatus;
use App\Models\Favourite;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Posting a Favourite (#1062, ADR-0039 §8): an Available or Unavailable Object of the route-bound
 * Group and a note of up to 255 characters. One per Member per Object. 404s while the Group keeps
 * no Objects, then delegates to the FavouritePolicy's `create` gate (a Member of the Group). The
 * controller adds the poster's own like.
 */
class StoreFavouriteRequest extends FormRequest
{
    /**
     * Authorize against the FavouritePolicy on the route-bound Group.
     */
    public function authorize(): bool
    {
        abort_unless($this->route('group')->has_objects, 404);

        return $this->user()->can('create', [Favourite::class, $this->route('group')]);
    }

    /**
     * The Object must be one of this Group's listed Objects (never Archived), and the poster must
     * not have a Favourite on it yet. The note is Member-authored content (ADR-0004).
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'object_id' => [
                'required',
                'integer',
                Rule::exists('objects', 'id')
                    ->where('group_id', $this->route('group')->getKey())
                    ->whereIn('status', array_map(fn (ObjectStatus $status) => $status->value, ObjectStatus::listed())),
                Rule::unique('favourites', 'object_id')->where('member_id', $this->user()->getKey()),
            ],
            'why' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * The duplicate reads as the rule it breaks.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'object_id.unique' => __('group.favourites.error.duplicate'),
        ];
    }
}
