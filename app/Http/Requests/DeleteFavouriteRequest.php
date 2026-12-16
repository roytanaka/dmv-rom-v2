<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Removing a Favourite (#1062, ADR-0039 §8, §11): the poster, or a manager of the Group's Objects
 * (the moderator), checked by the FavouritePolicy's `delete` gate. 404s while the Group keeps no
 * Objects.
 */
class DeleteFavouriteRequest extends FormRequest
{
    /**
     * Authorize against the FavouritePolicy on the route-bound Favourite.
     */
    public function authorize(): bool
    {
        abort_unless($this->route('favourite')->object->group->has_objects, 404);

        return $this->user()->can('delete', $this->route('favourite'));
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
}
