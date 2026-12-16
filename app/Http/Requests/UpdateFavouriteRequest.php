<?php

namespace App\Http\Requests;

use App\Enums\ObjectStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Changing a Favourite's note (#1062, ADR-0039 §8): the poster only, checked by the
 * FavouritePolicy's `update` gate. 404s while the Group keeps no Objects or the Object is Archived
 * (the Favourite is hidden then).
 */
class UpdateFavouriteRequest extends FormRequest
{
    /**
     * Authorize against the FavouritePolicy on the route-bound Favourite.
     */
    public function authorize(): bool
    {
        $favourite = $this->route('favourite');
        abort_unless($favourite->object->group->has_objects && $favourite->object->status !== ObjectStatus::Archived, 404);

        return $this->user()->can('update', $favourite);
    }

    /**
     * The note only; the Object stays.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'why' => ['required', 'string', 'max:255'],
        ];
    }
}
