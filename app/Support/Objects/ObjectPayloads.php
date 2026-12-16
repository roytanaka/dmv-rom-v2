<?php

namespace App\Support\Objects;

use App\Models\Group;
use App\Models\HandlingObject;

/**
 * The Objects tab's payload (#1059, ADR-0039 §3), built by the Group page once its gates have
 * passed. Keyed so the detail (#1060) and the Favourites view (#1062) can ride beside the list.
 */
class ObjectPayloads
{
    /**
     * The tab: the Group's listed Objects (Available and Unavailable, never Archived), A to Z. The
     * name and comment are officer-authored content, shown as authored (ADR-0004).
     *
     * @return array{list: list<array{id: int, name: string, status: string, comment: string|null}>}
     */
    public static function tab(Group $group): array
    {
        return [
            'list' => $group->objects()->listed()->ordered()
                ->get(['id', 'name', 'status', 'comment'])
                ->map(fn (HandlingObject $object): array => [
                    'id' => $object->id,
                    'name' => $object->name,
                    'status' => $object->status->value,
                    'comment' => $object->comment,
                ])
                ->all(),
        ];
    }

    /**
     * The payload on every other section, and behind the join notice.
     *
     * @return array{list: list<never>}
     */
    public static function empty(): array
    {
        return ['list' => []];
    }
}
