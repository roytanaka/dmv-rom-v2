<?php

namespace App\Support\Objects;

use App\Enums\ObjectStatus;
use App\Models\DocumentFolder;
use App\Models\Group;
use App\Models\HandlingObject;
use App\Models\Member;
use App\Models\SignUp;
use Carbon\CarbonImmutable;

/**
 * The Objects tab's payload (#1059, ADR-0039 §3), built by the Group page once its gates have
 * passed. Keyed so the detail (#1060) and the Favourites view (#1062) can ride beside the list.
 */
class ObjectPayloads
{
    /**
     * The tab: the Group's listed Objects (Available and Unavailable, never Archived), A to Z, and
     * the detail of the Object the address selects (`?object=<id>`, #1060). The name and comment
     * are officer-authored content, shown as authored (ADR-0004).
     *
     * A manager (#1061) also gets the Archived Objects for the closed Archived (n) line, and the
     * Group's Folders for the Add and Change folder pickers; a Member gets null for both.
     * `can.manage` is a UI hint only; the Object Form Requests re-check the gate on write.
     *
     * @return array{list: list<array{id: int, name: string, status: string, comment: string|null}>, selected: array<string, mixed>|null, archived: list<array{id: int, name: string}>|null, folders: list<array{id: int, path: string}>|null, can: array{manage: bool}}
     */
    public static function tab(Group $group, Member $viewer, ?int $objectId = null): array
    {
        $manages = $viewer->can('manage', [HandlingObject::class, $group]);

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
            'selected' => self::selected($group, $viewer, $objectId, $manages),
            'archived' => $manages
                ? $group->objects()->where('status', ObjectStatus::Archived)->ordered()->get(['id', 'name'])
                    ->map(fn (HandlingObject $object): array => ['id' => $object->id, 'name' => $object->name])
                    ->all()
                : null,
            'folders' => $manages ? self::folders($group) : null,
            'can' => ['manage' => $manages],
        ];
    }

    /**
     * The Group's own Folders as the Object's Folder choices (#1061, ADR-0039 §5): id and full
     * path of names, in tree order, siblings A to Z. Folder names are content, as authored.
     *
     * @return list<array{id: int, path: string}>
     */
    private static function folders(Group $group): array
    {
        $children = $group->documentFolders()->get(['id', 'parent_id', 'name'])
            ->groupBy(fn (DocumentFolder $folder) => $folder->parent_id ?? 0);
        $rows = [];

        $walk = function (int $parentId, array $path) use (&$walk, &$rows, $children): void {
            $siblings = ($children[$parentId] ?? collect())
                ->sortBy(fn (DocumentFolder $folder) => mb_strtolower($folder->name), SORT_NATURAL);

            foreach ($siblings as $folder) {
                $folderPath = [...$path, $folder->name];
                $rows[] = ['id' => $folder->id, 'path' => implode(' / ', $folderPath)];
                $walk($folder->id, $folderPath);
            }
        };
        $walk(0, []);

        return $rows;
    }

    /**
     * The payload on every other section, and behind the join notice.
     *
     * @return array{list: list<never>, selected: null, archived: null, folders: null, can: array{manage: false}}
     */
    public static function empty(): array
    {
        return ['list' => [], 'selected' => null, 'archived' => null, 'folders' => null, 'can' => ['manage' => false]];
    }

    /**
     * The selected Object's detail (#1060, ADR-0039 §3): its fields, its information-package
     * Folder, the two figures and Coming up. Null when the id is not one of the Group's Objects,
     * or names an Archived one and the viewer doesn't manage the Objects.
     *
     * Past 12 months counts the Sign-ups carrying the Object whose Shift started in the last 365
     * days, up to now; Last used is the start of the latest such past Shift. Coming up lists the
     * future carrying Sign-ups, soonest first, and is null while the Group runs no scheduling.
     * Instants cross the wire in UTC; the page formats them in the org timezone.
     *
     * @return array{id: int, name: string, status: string, comment: string|null, folder: array{id: int, name: string, href: string|null}|null, pastYear: int, lastUsed: string|null, comingUp: list<array{id: int, startsAt: string, member: string, kind: string|null}>|null}|null
     */
    private static function selected(Group $group, Member $viewer, ?int $objectId, bool $manages): ?array
    {
        if ($objectId === null) {
            return null;
        }

        $object = $group->objects()->with('folder.group')->find($objectId);

        if ($object === null
            || ($object->status === ObjectStatus::Archived && ! $manages)) {
            return null;
        }

        $now = CarbonImmutable::now()->utc();
        $lastUsed = $object->signUps()
            ->join('shifts', 'shifts.id', '=', 'sign_ups.shift_id')
            ->where('shifts.starts_at', '<=', $now)
            ->max('shifts.starts_at');

        return [
            'id' => $object->id,
            'name' => $object->name,
            'status' => $object->status->value,
            'comment' => $object->comment,
            'folder' => self::folder($object->folder, $viewer),
            'pastYear' => $object->signUps()
                ->whereHas('shift', fn ($shift) => $shift
                    ->where('starts_at', '>=', $now->subDays(365))
                    ->where('starts_at', '<=', $now))
                ->count(),
            'lastUsed' => $lastUsed === null ? null : CarbonImmutable::parse($lastUsed, 'UTC')->toIso8601String(),
            'comingUp' => $group->has_scheduling ? self::comingUp($object) : null,
        ];
    }

    /**
     * The information package: the Folder's name, linked only for a reader who may open it.
     *
     * @return array{id: int, name: string, href: string|null}|null
     */
    private static function folder(?DocumentFolder $folder, Member $viewer): ?array
    {
        if ($folder === null) {
            return null;
        }

        // Its Group's tree, ancestors preloaded, so the visibility check answers from memory.
        $tree = DocumentFolder::query()->where('group_id', $folder->group_id)->get()->keyBy('id');
        DocumentFolder::preloadAncestors($tree);
        $folder = $tree[$folder->id]->setRelation('group', $folder->group);

        $readable = $folder->group->has_documents && $viewer->can('view', $folder);

        return [
            'id' => $folder->id,
            // Content, as-authored (ADR-0004).
            'name' => $folder->name,
            'href' => $readable
                ? route('groups.documents.folder', ['group' => $folder->group, 'folder' => $folder], absolute: false)
                : null,
        ];
    }

    /**
     * The future Sign-ups carrying the Object, soonest first.
     *
     * @return list<array{id: int, startsAt: string, member: string, kind: string|null}>
     */
    private static function comingUp(HandlingObject $object): array
    {
        return $object->signUps()
            ->select('sign_ups.*')
            ->join('shifts', 'shifts.id', '=', 'sign_ups.shift_id')
            ->where('shifts.starts_at', '>', CarbonImmutable::now()->utc())
            ->orderBy('shifts.starts_at')
            ->orderBy('sign_ups.id')
            ->with(['shift.kind', 'member'])
            ->get()
            ->map(fn (SignUp $signUp): array => [
                'id' => $signUp->id,
                'startsAt' => $signUp->shift->starts_at->toIso8601String(),
                'member' => $signUp->member->fullName(),
                // Content, as-authored (ADR-0004).
                'kind' => $signUp->shift->kind?->name,
            ])
            ->all();
    }
}
