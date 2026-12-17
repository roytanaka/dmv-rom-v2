<?php

namespace App\Legacy\Importers;

use App\Enums\ObjectStatus;
use App\Legacy\Importer;
use App\Legacy\Run;
use App\Legacy\Scheduling\GalleryInterpretersScheduling;
use App\Legacy\UniqueNames;
use App\Models\Favourite;
use App\Models\HandlingObject;

/**
 * Gallery Interpreters' Objects and Favourites (spec #1114, #1063, ADR-0039 "Interaction with the
 * import"). After {@see MemberImporter} and {@see DocumentImporter}: a Favourite points at a
 * Member, and an Object may point at a Folder.
 *
 * - `giArtefact` is GI's catalogue. A row with an object (`hasObject` 1, and not an `Original`,
 *   as Legacy's own lists read it) is an Object of the GI Group, Available, with its `Comment`.
 *   A retired row (`hasObject` 0) that a Favourite or a GI Sign-up (`gischeduledTours.ObjectID`)
 *   names is an Archived Object (ADR-0039 §3a, §11.4), so the link stays; so is a row Legacy
 *   deleted, while a GI row that chose it alone still holds its name (`ObjectText`). The other
 *   rows are documents. Live rows take their names first, then the rest in ID order; a name
 *   already taken gets the Legacy ID after it. The Object's Folder link is v2's.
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
     * The Objects, by Legacy `giArtefact` ID: the live rows, then the retired and deleted rows
     * that a Favourite or a GI Sign-up still names.
     *
     * @return array<int, int> giArtefact ID => v2 Object id
     */
    private function objects(int $groupId): array
    {
        $sync = $this->run->sync(HandlingObject::class, self::OBJECT_OWNED);

        $rows = $this->run->legacy->rows($this->run->legacy->table(self::SOURCE)
            ->select(['ID', 'Name', 'Comment', 'hasObject', 'Original'])
            ->orderBy('ID'));

        $live = [];
        $retired = [];
        $catalogue = [];

        foreach ($rows as $row) {
            $object = ['id' => (int) $row->ID, 'name' => trim((string) $row->Name), 'comment' => trim((string) $row->Comment) ?: null];
            $catalogue[$object['id']] = true;

            if ((int) $row->hasObject === 1 && (int) $row->Original === 0) {
                $live[] = $object + ['status' => ObjectStatus::Available];
            } else {
                $retired[$object['id']] = $object + ['status' => ObjectStatus::Archived];
            }
        }

        [$named, $deletedNames] = $this->named();
        $archived = [];

        foreach ($named as $id) {
            if (isset($retired[$id])) {
                $archived[] = $retired[$id];
            } elseif (! isset($catalogue[$id]) && isset($deletedNames[$id])) {
                $archived[] = ['id' => $id, 'name' => $deletedNames[$id], 'comment' => null, 'status' => ObjectStatus::Archived];
            }
        }

        // Names are unique in the Group, as MariaDB compares them: without case or accents. The
        // live rows take theirs first; a retired copy of a live Object (Legacy holds a few) or
        // of another retired row gets its Legacy ID, which is the rule, not a fault to report.
        $names = [];

        foreach ([...$live, ...$archived] as $object) {
            $key = UniqueNames::key($object['name']);

            if (isset($names[$key])) {
                $name = "{$object['name']} ({$object['id']})";

                if ($object['status'] === ObjectStatus::Available) {
                    $this->run->warn('objects', self::SOURCE." {$object['id']}: the name \"{$object['name']}\" is already an Object's: imported as \"{$name}\".");
                }

                $object['name'] = $name;
                $key = UniqueNames::key($name);
            }

            $names[$key] = $object;
        }

        $existing = UniqueNames::release($sync, 'objects', self::SOURCE, $groupId, $names);
        $ids = [];

        foreach ($names as $key => $object) {
            $owned = [
                'group_id' => $groupId,
                'name' => $object['name'],
                'status' => $object['status'],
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
     * The giArtefact IDs a Favourite or a GI Sign-up names, in ID order, and for each the name
     * Legacy last copied (`ObjectText`, read only for a row Legacy deleted) on the latest GI row
     * that chose that artefact alone. A row that chose several holds their names in another
     * order, so it cannot say which is which.
     *
     * @return array{list<int>, array<int, string>}
     */
    private function named(): array
    {
        $named = array_fill_keys($this->run->legacy->table(self::FAVOURITE)->pluck('ObjectID')->map(fn ($id) => (int) $id)->all(), true);
        $names = [];

        $seats = GalleryInterpretersScheduling::seats($this->run)
            ->select(['ID', 'Date', 'ObjectID', 'ObjectText'])
            ->whereNotIn('ObjectID', ['', '0'])
            ->orderBy('Date')->orderBy('ID');

        foreach ($this->run->legacy->rows($seats) as $row) {
            [$ids] = GalleryInterpretersScheduling::objectIds((string) $row->ObjectID);
            $named += array_fill_keys($ids, true);
            $text = trim((string) $row->ObjectText);

            if (count($ids) === 1 && $text !== '') {
                $names[$ids[0]] = $text;
            }
        }

        $named = array_keys($named);
        sort($named);

        return [$named, $names];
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
            $memberId = MemberImporter::memberId($this->run, $legacyMemberId);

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

        $this->run->missingMembers('favourites', self::FAVOURITE, $noPoster, who: 'a poster', idLabel: 'gi roster IDs');

        if ($noObject !== []) {
            $rows = count($noObject);
            $this->run->warn('favourites', $rows.' '.self::FAVOURITE.($rows === 1 ? ' row is on a catalogue row' : ' rows are on catalogue rows').' Legacy deleted ('.self::FAVOURITE.' IDs '.implode(', ', $noObject).'): not imported.');
        }

        $noLiker = [];

        foreach ($this->run->legacy->rows($this->run->legacy->table('giFavouriteLikes')->orderBy('FavouriteID')->orderBy('GIID')) as $row) {
            $favouriteId = $byLegacyId[(int) $row->FavouriteID] ?? null;

            // A like on a Favourite that is not imported goes with it, already reported.
            if ($favouriteId === null) {
                continue;
            }

            $memberId = MemberImporter::memberId($this->run, $roster[(int) $row->GIID] ?? null);

            if ($memberId === null) {
                $noLiker[] = (int) $row->GIID;

                continue;
            }

            $likes["{$favouriteId}|{$memberId}"] = [$favouriteId, $memberId];
        }

        $this->run->missingMembers(self::LIKES, 'giFavouriteLikes', $noLiker, who: 'a Member', idLabel: 'gi roster IDs');

        // A like has no Legacy row of its own (Legacy keeps the pair, sometimes twice), so the table is
        // compared whole: a like made in v2 goes.
        $this->run->syncPivot(self::LIKES, ['favourite_id', 'member_id'], $likes, timestamps: true);
    }
}
