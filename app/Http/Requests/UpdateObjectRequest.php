<?php

namespace App\Http\Requests;

use App\Enums\ObjectStatus;
use App\Http\Requests\Concerns\ChoosesObjectFolder;
use App\Models\HandlingObject;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Renaming an Object, editing its comment, changing its Folder or its status (#584, #1058, #1061,
 * ADR-0026 §3, ADR-0039 §3a, §5). The mutation is authorized
 * structurally here: `authorize()` resolves the route-bound Object's Group, 404s while it keeps no
 * Objects (ADR-0039 §1), and delegates to the HandlingObjectPolicy's `manage` gate — so an admin of
 * a different Group is refused, authority never leaking across Groups.
 *
 * Every field is `sometimes`, so a partial payload is valid: a rename sends `name`, a comment edit
 * `comment` (empty clears it), a Folder change `folder_id` (null clears it), a status change
 * `status`. The name stays unique within the Group,
 * Archived included, ignoring this Object's own row so a no-op rename is not a self-collision.
 */
class UpdateObjectRequest extends FormRequest
{
    use ChoosesObjectFolder;

    /**
     * Authorize against the HandlingObjectPolicy on the route-bound Object's Group; the policy is
     * resolved by the class name passed alongside it.
     */
    public function authorize(): bool
    {
        $group = $this->route('object')->group;
        abort_unless($group->has_objects, 404);

        return $this->user()->can('manage', [HandlingObject::class, $group]);
    }

    /**
     * The whitelist of editable fields. `name`, when sent, is required and unique among the
     * Group's other Objects; `comment` is optional, up to 255 characters; `status` is one of the
     * three {@see ObjectStatus} values; `folder_id` is null or one of the Group's own Folders.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $object = $this->route('object');

        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('objects', 'name')
                    ->where('group_id', $object->group_id)
                    ->ignore($object->getKey()),
            ],
            'comment' => ['sometimes', 'nullable', 'string', 'max:255'],
            'status' => ['sometimes', 'required', Rule::enum(ObjectStatus::class)],
            'folder_id' => ['sometimes', 'nullable', 'integer', $this->folderOfGroup($object->group_id)],
        ];
    }
}
