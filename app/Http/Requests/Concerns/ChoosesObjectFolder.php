<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * An Object's information-package Folder (#1061, ADR-0039 §5), for the Add and Change folder
 * seams: one of the Object's own Group's Folders, never another Group's.
 */
trait ChoosesObjectFolder
{
    /**
     * A Folder of the Group.
     */
    protected function folderOfGroup(int $groupId): Exists
    {
        return Rule::exists('document_folders', 'id')->where('group_id', $groupId);
    }
}
