<?php

namespace App\Http\Requests;

use App\Enums\ObjectStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Liking a Favourite (#1062, ADR-0039 §8): once, with no unlike. The FavouritePolicy's `like` gate
 * refuses the poster (their like came with posting) and anyone outside the Group; a second like is
 * a validation error. 404s while the Group keeps no Objects or the Object is Archived.
 */
class LikeFavouriteRequest extends FormRequest
{
    /**
     * Authorize against the FavouritePolicy on the route-bound Favourite.
     */
    public function authorize(): bool
    {
        $favourite = $this->route('favourite');
        abort_unless($favourite->object->group->has_objects && $favourite->object->status !== ObjectStatus::Archived, 404);

        return $this->user()->can('like', $favourite);
    }

    /**
     * No input.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Refuse a second like by the same Member.
     *
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->route('favourite')->likers()->whereKey($this->user()->getKey())->exists()) {
                    $validator->errors()->add('favourite', __('group.favourites.error.already_liked'));
                }
            },
        ];
    }
}
