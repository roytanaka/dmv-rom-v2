<?php

namespace App\Http\Requests;

use App\Enums\ObjectStatus;
use App\Http\Requests\Concerns\ChoosesObjectFolder;
use App\Models\HandlingObject;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Adding an Object to a Group's handling collection (#584, #1058, #1061, ADR-0026 §3) — a name, an
 * optional comment and an optional information-package Folder of the Group's own. The
 * mutation is authorized structurally here: `authorize()` 404s while the route-bound Group keeps no
 * Objects (ADR-0039 §1), then delegates to the HandlingObjectPolicy's `manage` gate (a Scheduler or
 * Chair of the Group, plus the super-tier), never returning `true` blindly. The controller makes
 * the new Object Available.
 *
 * The name and comment are officer-authored content, stored as-authored — never translated
 * (ADR-0004). The name must be unique within the Group, Archived Objects included (ADR-0039 §3a);
 * the same name is free in a different Group, so the uniqueness is scoped to `group_id`. A name an
 * Archived Object already has is refused with that Object's id on `archived`, so the Add dialog can
 * offer to restore it instead (ADR-0039 §3a).
 */
class StoreObjectRequest extends FormRequest
{
    use ChoosesObjectFolder;

    /**
     * Authorize against the HandlingObjectPolicy on the route-bound Group; the policy is resolved
     * by the class name passed alongside it.
     */
    public function authorize(): bool
    {
        abort_unless($this->route('group')->has_objects, 404);

        return $this->user()->can('manage', [HandlingObject::class, $this->route('group')]);
    }

    /**
     * The whitelist is the Object's authored fields. The name is required and unique among *this*
     * Group's Objects in every status — a duplicate within the Group is rejected, the same name in
     * a different Group is allowed. The comment is optional, up to 255 characters. The Folder is
     * optional and must be one of the Group's own.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('objects', 'name')
                    ->where('group_id', $this->route('group')->getKey())
                    ->whereNot('status', ObjectStatus::Archived->value),
            ],
            'comment' => ['nullable', 'string', 'max:255'],
            'folder_id' => ['nullable', 'integer', $this->folderOfGroup($this->route('group')->getKey())],
        ];
    }

    /**
     * The Archived name clash: the name error, plus the Archived Object's id on `archived` so the
     * dialog can offer Restore. Skipped when the name already failed its own rules.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('name')) {
                return;
            }

            $archived = $this->route('group')->objects()
                ->where('status', ObjectStatus::Archived)
                ->where('name', $this->string('name')->toString())
                ->first();

            if ($archived !== null) {
                $validator->errors()->add('name', __('group.objects_page.add.archived_clash', ['name' => $archived->name]));
                $validator->errors()->add('archived', (string) $archived->id);
            }
        }];
    }
}
