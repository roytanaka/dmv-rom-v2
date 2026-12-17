<?php

namespace App\Legacy\Importers;

use App\Enums\ObjectStatus;
use App\Legacy\DeletionBrake;
use App\Legacy\Importer;
use App\Legacy\Run;
use App\Legacy\TableSync;
use App\Models\Favourite;
use App\Models\HandlingObject;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gallery Interpreters' Objects and Favourites (spec #1114, #1063, ADR-0039 "Interaction with the
 * import"). After {@see MemberImporter} and {@see DocumentImporter}: a Favourite points at a
 * Member, and an Object may point at a Folder.
 *
 * - `giArtefact` is GI's catalogue. A row with an object (`hasObject` 1, and not an `Original`,
 *   as Legacy's own lists read it) is an Object of the GI Group, Available, with its `Comment`.
 *   The other rows are documents. The Object's Folder link is v2's.
 * - `giFavourite` is a Favourite, posted by a `gi` roster row (`GIID`, not a MemberID). v2 has
 *   no gallery, so the gallery's name goes at the front of the note. v2 keeps one Favourite per
 *   Member per Object: the earliest holds the others' notes after its own.
 * - `giFavouriteLikes` holds the likes, the poster's own among them. v2 gives every Favourite its
 *   poster's like, as it does on post, so Legacy's own like is not doubled.
 */
final class ObjectImporter implements Importer
{
    public const SOURCE = 'giArtefact';

    /** Key: `<Legacy MemberID>:<giArtefact ID>`, the pair that defines a v2 Favourite. */
    public const FAVOURITE = 'giFavourite';

    public const OBJECT_OWNED = ['group_id', 'name', 'status', 'comment'];

    public const FAVOURITE_OWNED = ['object_id', 'member_id', 'why'];

    private const LIKES = 'favourite_likes';

    /** The longest note `favourites.why` holds. */
    private const NOTE_MAX = 255;

    /** Between two notes a Member wrote on one Object. */
    private const NOTE_GLUE = ' / ';

    private const BATCH = 500;

    private Run $run;

    public function import(Run $run): void
    {
        $this->run = $run;
        $groupId = GroupImporter::committeeIds($run)['gi'] ?? null;

        if ($groupId === null) {
            if ($run->legacy->table(self::SOURCE)->where('hasObject', 1)->exists()) {
                $run->error('objects', 'Legacy has no committee "gi": no Objects or Favourites imported.');
            }

            return;
        }

        $objects = $this->objects($groupId);
        $this->favourites($objects);
    }

    /**
     * The Objects, by Legacy `giArtefact` ID.
     *
     * @return array<int, int> giArtefact ID => v2 Object id
     */
    private function objects(int $groupId): array
    {
        $sync = $this->run->sync(HandlingObject::class, self::OBJECT_OWNED);

        $rows = $this->run->legacy->rows($this->run->legacy->table(self::SOURCE)
            ->select(['ID', 'Name', 'Comment'])
            ->where('hasObject', 1)
            ->where('Original', 0)
            ->orderBy('ID'));

        // Names are unique in the Group, as MariaDB compares them: without case or accents.
        $names = [];

        foreach ($rows as $row) {
            $name = trim((string) $row->Name);
            $key = self::nameKey($name);

            if (isset($names[$key])) {
                $name = "{$name} ({$row->ID})";
                $this->run->warn('objects', self::SOURCE." {$row->ID}: the name \"".trim((string) $row->Name)."\" is already an Object's: imported as \"{$name}\".");
                $key = self::nameKey($name);
            }

            $names[$key] = ['id' => (int) $row->ID, 'name' => $name, 'comment' => trim((string) $row->Comment) ?: null];
        }

        $existing = $this->releaseNames($sync, $groupId, $names);
        $ids = [];

        foreach ($names as $key => $object) {
            $owned = [
                'group_id' => $groupId,
                'name' => $object['name'],
                'status' => ObjectStatus::Available,
                'comment' => $object['comment'],
            ];

            $made = $existing[$key] ?? null;

            $ids[$object['id']] = $made !== null && ! $sync->has(self::SOURCE, $object['id']) && ! $sync->isKeyed($made)
                ? $sync->adopt(self::SOURCE, $object['id'], $made, $owned)
                : $sync->put(self::SOURCE, $object['id'], $owned);
        }

        return $ids;
    }

    /**
     * Free each name this run gives to another Object: an Object renamed in Legacy may take the
     * name another one still has until the end of the run. The name is parked (plain query, no
     * events); the owned columns rewrite it or the run deletes the row. An Object made in v2
     * keeps its name, so the Legacy row with that name takes it over.
     *
     * @param  array<string, array{id: int, name: string, comment: ?string}>  $names
     * @return array<string, int> name key => id of the Object made in v2 with that name
     */
    private function releaseNames(TableSync $sync, int $groupId, array $names): array
    {
        $made = [];
        $parked = [];

        foreach (HandlingObject::where('group_id', $groupId)->toBase()->get(['id', 'name']) as $object) {
            $key = self::nameKey($object->name);
            $id = (int) $object->id;

            if (! isset($names[$key])) {
                continue;
            }

            $owner = $sync->knownId(self::SOURCE, $names[$key]['id']);

            if ($owner === $id) {
                continue;
            }

            if ($owner === null && ! $sync->isKeyed($id)) {
                $made[$key] = $id;

                continue;
            }

            $parked[] = $id;
        }

        foreach ($parked as $id) {
            DB::table('objects')->where('id', $id)->update(['name' => "legacy-import-parked-{$id}"]);
        }

        return $made;
    }

    /**
     * The Favourites and their likes.
     *
     * @param  array<int, int>  $objects  giArtefact ID => v2 Object id
     */
    private function favourites(array $objects): void
    {
        $sync = $this->run->sync(Favourite::class, self::FAVOURITE_OWNED);
        $roster = $this->run->legacy->table('gi')->pluck('MemberID', 'ID')->map(fn ($id) => (int) $id)->all();
        $galleries = [];

        foreach ($this->run->legacy->rows($this->run->legacy->table('giGalleryTheme')->select(['ID', 'Name'])) as $row) {
            $galleries[(int) $row->ID] = trim((string) $row->Name);
        }

        // Fold first: one v2 Favourite per Member per Object, the earliest Legacy row first.
        $folded = [];
        $noPoster = [];
        $noObject = [];

        foreach ($this->run->legacy->rows($this->run->legacy->table(self::FAVOURITE)->orderBy('ID')) as $row) {
            $legacyMemberId = $roster[(int) $row->GIID] ?? null;
            $memberId = $this->memberId($legacyMemberId);

            if ($memberId === null) {
                $noPoster[] = (int) $row->GIID;

                continue;
            }

            $objectId = $objects[(int) $row->ObjectID] ?? null;

            if ($objectId === null) {
                $noObject[] = (int) $row->ID;

                continue;
            }

            $key = "{$legacyMemberId}:{$row->ObjectID}";
            $folded[$key] ??= ['member_id' => $memberId, 'object_id' => $objectId, 'notes' => [], 'legacy' => []];
            $folded[$key]['legacy'][] = (int) $row->ID;
            $gallery = $galleries[(int) $row->GalleryID] ?? '';
            $why = trim((string) $row->WhyLike);
            $folded[$key]['notes'][] = $gallery === '' ? $why : ($why === '' ? $gallery : "{$gallery}: {$why}");
        }

        // v2 allows one Favourite per Member per Object, so one made in v2 is taken over.
        $made = [];

        foreach (Favourite::query()->toBase()->get(['id', 'member_id', 'object_id']) as $favourite) {
            $made["{$favourite->member_id}|{$favourite->object_id}"] = (int) $favourite->id;
        }

        $likes = [];
        $byLegacyId = [];

        foreach ($folded as $key => $favourite) {
            $why = implode(self::NOTE_GLUE, array_filter($favourite['notes'], fn (string $note) => $note !== ''));

            if (mb_strlen($why) > self::NOTE_MAX) {
                $this->run->warn('favourites', self::FAVOURITE." {$favourite['legacy'][0]}: the note with its gallery is ".mb_strlen($why).' characters, and v2 holds '.self::NOTE_MAX.': cut.');
                $why = rtrim(mb_substr($why, 0, self::NOTE_MAX));
            }

            $owned = ['object_id' => $favourite['object_id'], 'member_id' => $favourite['member_id'], 'why' => $why];
            $id = $made["{$favourite['member_id']}|{$favourite['object_id']}"] ?? null;

            $id = $id !== null && ! $sync->has(self::FAVOURITE, $key) && ! $sync->isKeyed($id)
                ? $sync->adopt(self::FAVOURITE, $key, $id, $owned)
                : $sync->put(self::FAVOURITE, $key, $owned);

            // The poster's own like, as v2 adds it on post.
            $likes["{$id}|{$favourite['member_id']}"] = [$id, $favourite['member_id']];

            foreach ($favourite['legacy'] as $legacyId) {
                $byLegacyId[$legacyId] = $id;
            }
        }

        $this->reportMissing('favourites', count($noPoster).' '.self::FAVOURITE, $noPoster, 'a poster');

        if ($noObject !== []) {
            $rows = count($noObject);
            $this->run->warn('favourites', $rows.' '.self::FAVOURITE.($rows === 1 ? ' row is' : ' rows are').' on catalogue rows that are not Objects ('.self::FAVOURITE.' IDs '.implode(', ', $noObject).'): not imported.');
        }

        $noLiker = [];

        foreach ($this->run->legacy->table('giFavouriteLikes')->orderBy('FavouriteID')->orderBy('GIID')->get() as $row) {
            $favouriteId = $byLegacyId[(int) $row->FavouriteID] ?? null;

            // A like on a Favourite that is not imported goes with it, already reported.
            if ($favouriteId === null) {
                continue;
            }

            $memberId = $this->memberId($roster[(int) $row->GIID] ?? null);

            if ($memberId === null) {
                $noLiker[] = (int) $row->GIID;

                continue;
            }

            $likes["{$favouriteId}|{$memberId}"] = [$favouriteId, $memberId];
        }

        $this->reportMissing(self::LIKES, count($noLiker).' giFavouriteLikes', $noLiker, 'a Member');
        $this->syncLikes($likes);
    }

    /**
     * Make `favourite_likes` exactly the likes Legacy has. A like has no Legacy row of its own
     * (Legacy keeps the pair, sometimes twice), so the table is compared whole, as
     * `member_skill` is, and a like made in v2 goes like any other v2-born row.
     *
     * @param  array<string, array{int, int}>  $likes  "favourite|member" => [favourite id, member id]
     *
     * @throws DeletionBrake
     */
    private function syncLikes(array $likes): void
    {
        $counts = $this->run->counts(self::LIKES);
        $stale = [];

        foreach (DB::table(self::LIKES)->orderBy('id')->get(['id', 'favourite_id', 'member_id']) as $row) {
            if (isset($likes["{$row->favourite_id}|{$row->member_id}"])) {
                unset($likes["{$row->favourite_id}|{$row->member_id}"]);
                $counts->unchanged++;
            } else {
                $stale[] = (int) $row->id;
            }
        }

        $total = $counts->unchanged + count($stale);

        if (! $this->run->allowMassDelete && count($stale) > $total * Run::BRAKE) {
            throw new DeletionBrake(self::LIKES, count($stale), $total);
        }

        foreach (array_chunk($stale, self::BATCH) as $chunk) {
            DB::table(self::LIKES)->whereIn('id', $chunk)->delete();
        }

        $now = now();

        foreach (array_chunk(array_values($likes), self::BATCH) as $rows) {
            DB::table(self::LIKES)->insert(array_map(fn (array $like) => [
                'favourite_id' => $like[0],
                'member_id' => $like[1],
                'created_at' => $now,
                'updated_at' => $now,
            ], $rows));
        }

        $counts->deleted += count($stale);
        $counts->inserted += count($likes);
    }

    /** The v2 Member of a Legacy MemberID, or null when there is none or Legacy no longer has it. */
    private function memberId(?int $legacyId): ?int
    {
        return $legacyId === null || $legacyId === 0 ? null : $this->run->idOf(Member::class, MemberImporter::SOURCE, $legacyId);
    }

    /**
     * One error line for the rows whose `gi` roster row names no Member v2 has: Legacy deletes a
     * Member and leaves what hung off them.
     *
     * @param  list<int>  $giIds  one per row
     */
    private function reportMissing(string $area, string $rows, array $giIds, string $who): void
    {
        if ($giIds === []) {
            return;
        }

        $ids = array_unique($giIds);
        sort($ids);

        $this->run->error($area, $rows.(count($giIds) === 1 ? ' row points' : ' rows point')." at {$who} Legacy does not have (gi roster IDs ".implode(', ', $ids).'): not imported.');
    }

    /** A name as v2's unique index compares it: no case, no accents, no outer spaces. */
    private static function nameKey(string $name): string
    {
        return Str::lower(Str::ascii(trim($name)));
    }
}
