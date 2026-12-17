<?php

namespace App\Legacy;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * One v2 table kept in step with Legacy (spec #1114, ADR-0035 §4). Get it from
 * {@see Run::sync()}.
 *
 * Every Legacy row is found again through `legacy_keys`: (source, key) names the Legacy row, and
 * the key row names the v2 row it became. {@see put()} inserts the v2 row the first time and
 * afterwards rewrites only the owned columns, and only when one changed. After the last importer,
 * {@see deleteUnseen()} deletes the v2 rows whose key this run did not see, and the rows that
 * have no key at all: those were made in v2, and Legacy is the system of record.
 *
 * Rows are saved through Eloquent, so model events fire (a Member with no email gets its
 * no-email flag). Deletes are plain queries: no model events, the foreign keys cascade.
 */
final class TableSync
{
    private const BATCH = 500;

    private readonly Model $model;

    private readonly string $type;

    private readonly Counts $counts;

    /** @var array<string, array{int, int}> "source|key" => [legacy_keys id, v2 id] */
    private array $keys = [];

    /** @var array<int, true> the v2 ids that have a key */
    private array $keyed = [];

    /** @var array<int, true> the legacy_keys ids this run saw */
    private array $seen = [];

    /** @var array<int, array<string, mixed>> v2 id => owned values, waiting to be compared */
    private array $pending = [];

    /**
     * @param  class-string<Model>  $model
     * @param  list<string>  $owned
     */
    public function __construct(
        private readonly Run $run,
        string $model,
        public readonly array $owned,
        private readonly ?string $parentColumn = null,
    ) {
        $this->model = new $model;
        $this->type = $this->model->getMorphClass();
        $this->counts = $run->counts($this->model->getTable());

        $this->loadKeys();
    }

    /** Whether an earlier run, or this one, already imported this Legacy row. */
    public function has(string $source, int|string $key): bool
    {
        return isset($this->keys["{$source}|{$key}"]);
    }

    /** Whether a v2 row came from Legacy: false for a row made in v2. */
    public function isKeyed(int $id): bool
    {
        return isset($this->keyed[$id]);
    }

    /**
     * The v2 id of a Legacy row an earlier run imported, or this one, whether or not this run
     * has seen it yet. Null for a row that is new. For an importer that must look at the v2 row
     * before it writes it.
     */
    public function knownId(string $source, int|string $key): ?int
    {
        return $this->keys["{$source}|{$key}"][1] ?? null;
    }

    /** The v2 id this run imported a Legacy row as, or null when this run did not see the row. */
    public function idOf(string $source, int|string $key): ?int
    {
        [$keyId, $id] = $this->keys["{$source}|{$key}"] ?? [null, null];

        return $keyId !== null && isset($this->seen[$keyId]) ? $id : null;
    }

    /**
     * Write one Legacy row and return its v2 id.
     *
     * `$source` is the Legacy table without its prefix and `$key` its AUTO_INCREMENT id. Where
     * v2 folds several Legacy rows into one, build the key from the columns that define the v2
     * row, and put that row once.
     *
     * `$owned` gives a value for each owned column, no more and no fewer. `$onInsert` gives the
     * other columns a new row needs (a slug, a kind): they are written once, and are v2's from
     * then on. A change to an existing row waits for {@see flush()}.
     *
     * @param  array<string, mixed>  $owned
     * @param  array<string, mixed>  $onInsert
     */
    public function put(string $source, int|string $key, array $owned, array $onInsert = []): int
    {
        $this->assertOwned($owned);

        if (! $this->has($source, $key)) {
            $row = $this->model->newInstance();
            $row->forceFill($owned + $onInsert)->save();
            $this->counts->inserted++;

            return $this->addKey($source, $key, $row->getKey());
        }

        $id = $this->see($source, $key);
        $this->compareLater($id, $owned);

        return $id;
    }

    /**
     * Take over a row v2 already has as the import of a Legacy row with no key yet: the Group
     * with the slug a committee maps to. Its owned columns are rewritten like any imported row.
     *
     * @param  array<string, mixed>  $owned
     */
    public function adopt(string $source, int|string $key, int $id, array $owned): int
    {
        $this->assertOwned($owned);

        if ($this->has($source, $key) || $this->isKeyed($id)) {
            throw new LogicException("Cannot adopt {$this->model->getTable()} row {$id} as {$source} {$key}: one of them is already imported.");
        }

        $this->addKey($source, $key, $id);
        $this->compareLater($id, $owned);

        return $id;
    }

    /** Compare the rows that are waiting, and save the ones whose owned columns changed. */
    public function flush(): void
    {
        if ($this->pending === []) {
            return;
        }

        $rows = $this->query()->whereKey(array_keys($this->pending))->get()->keyBy($this->model->getKeyName());

        foreach ($this->pending as $id => $owned) {
            $row = $rows[$id];
            $row->forceFill($owned);

            if ($row->isDirty()) {
                $row->save();
                $this->counts->updated++;
            } else {
                $this->counts->unchanged++;
            }
        }

        $this->pending = [];
    }

    /**
     * Delete the v2 rows this run did not see. Called by {@see Run::deleteUnseen()}, once, after
     * the last importer.
     *
     * @throws DeletionBrake
     */
    public function deleteUnseen(): void
    {
        $this->flush();

        $unseenKeys = [];
        $doomed = [];

        foreach ($this->keys as [$keyId, $id]) {
            if (! isset($this->seen[$keyId])) {
                $unseenKeys[] = $keyId;
                $doomed[] = $id;
            }
        }

        // Rows with no key were made in v2, which is Beta work: Legacy is the system of record.
        $keyName = $this->model->getKeyName();
        $doomed = [...$doomed, ...$this->query()->whereNotIn($keyName, $this->keyQuery()->select('model_id'))->pluck($keyName)->all()];

        if ($doomed !== []) {
            $total = $this->query()->count();

            if (! $this->run->allowMassDelete && count($doomed) > $total * Run::BRAKE) {
                throw new DeletionBrake($this->model->getTable(), count($doomed), $total);
            }

            $this->delete($doomed);
            $this->counts->deleted += count($doomed);

            foreach (array_chunk($unseenKeys, self::BATCH) as $chunk) {
                $this->keyQuery()->whereIn('id', $chunk)->delete();
            }
        }

        $this->keyQuery()->update(['last_seen_run_id' => $this->run->id]);
    }

    /**
     * @param  list<int>  $ids
     */
    private function delete(array $ids): void
    {
        if ($this->parentColumn === null) {
            foreach (array_chunk($ids, self::BATCH) as $chunk) {
                $this->query()->whereKey($chunk)->delete();
            }

            return;
        }

        // Children before parents: delete the rows no other doomed row points at, and repeat.
        $parents = $this->query()->whereKey($ids)->pluck($this->parentColumn, $this->model->getKeyName())->all();

        while ($parents !== []) {
            $childless = array_keys(array_diff_key($parents, array_flip(array_filter($parents))));

            if ($childless === []) {
                throw new LogicException("The {$this->model->getTable()} rows to delete point at each other in a circle.");
            }

            $this->query()->whereKey($childless)->delete();
            $parents = array_diff_key($parents, array_flip($childless));
        }
    }

    /**
     * Read the table's keys. A key whose v2 row is gone (deleted in v2 since the last run) is
     * dropped first, so its Legacy row imports again as a new row.
     */
    private function loadKeys(): void
    {
        $this->keyQuery()
            ->whereNotIn('model_id', $this->query()->select($this->model->getKeyName()))
            ->delete();

        foreach ($this->keyQuery()->orderBy('id')->cursor() as $key) {
            $this->keys["{$key->source}|{$key->source_key}"] = [(int) $key->id, (int) $key->model_id];
            $this->keyed[(int) $key->model_id] = true;
        }
    }

    private function addKey(string $source, int|string $key, int $id): int
    {
        $keyId = DB::table('legacy_keys')->insertGetId([
            'source' => $source,
            'source_key' => (string) $key,
            'model_type' => $this->type,
            'model_id' => $id,
            'last_seen_run_id' => $this->run->id,
        ]);

        $this->keys["{$source}|{$key}"] = [$keyId, $id];
        $this->keyed[$id] = true;
        $this->seen[$keyId] = true;

        return $id;
    }

    /** Mark a known Legacy row as seen by this run and return its v2 id. */
    private function see(string $source, int|string $key): int
    {
        [$keyId, $id] = $this->keys["{$source}|{$key}"];

        if (isset($this->seen[$keyId])) {
            throw new LogicException("{$source} {$key} was imported into {$this->model->getTable()} twice in one run.");
        }

        $this->seen[$keyId] = true;

        return $id;
    }

    /**
     * @param  array<string, mixed>  $owned
     */
    private function compareLater(int $id, array $owned): void
    {
        $this->pending[$id] = $owned;

        if (count($this->pending) >= self::BATCH) {
            $this->flush();
        }
    }

    /**
     * @param  array<string, mixed>  $owned
     */
    private function assertOwned(array $owned): void
    {
        $given = array_keys($owned);

        if (array_diff($given, $this->owned) !== [] || array_diff($this->owned, $given) !== []) {
            throw new LogicException(
                "A {$this->model->getTable()} row must give exactly the owned columns: ".implode(', ', $this->owned).'.'
            );
        }
    }

    /**
     * @return Builder<Model>
     */
    private function query(): Builder
    {
        return $this->model->newQueryWithoutScopes();
    }

    private function keyQuery(): QueryBuilder
    {
        return DB::table('legacy_keys')->where('model_type', $this->type);
    }
}
