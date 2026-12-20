<?php

namespace App\Legacy;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use Throwable;

/**
 * One run of the Legacy import, as the importers see it (spec #1114): where to read Legacy,
 * where to write v2, and where to report a problem. {@see Import} makes it and hands it to each
 * {@see Importer} in turn.
 */
final class Run
{
    /** The deletion brake: a run that would delete more than this share of a table rolls back. */
    public const BRAKE = 0.05;

    /** How many rows or ids the import writes, deletes or looks up in one query. */
    public const BATCH = 500;

    /**
     * The level of a row that points at a Member Legacy does not have ({@see missingMembers()}):
     * a warning, like every row left over from something Legacy deleted, so it never blocks the
     * Beta and Cutover gates. Set here only, for every importer.
     */
    private const MISSING_MEMBER_LEVEL = 'warning';

    public readonly LegacyDatabase $legacy;

    /** @var array<class-string<Model>, TableSync> in the order the importers first used them */
    private array $syncs = [];

    /** @var array<string, Counts> by v2 table */
    private array $counts = [];

    /** @var list<array{level: string, area: string, message: string}> */
    private array $problems = [];

    /** @var list<callable(): void> */
    private array $afterCommit = [];

    /** @var array<int, ?int> a position account's Legacy MemberID => its officeholder's, or null (#1224) */
    private array $positionAccounts = [];

    public function __construct(
        public readonly int $id,
        public readonly bool $final = false,
        public readonly bool $allowMassDelete = false,
    ) {
        $this->legacy = new LegacyDatabase;
    }

    /**
     * The v2 table behind a model, kept in step with Legacy: write each Legacy row to it with
     * {@see TableSync::put()}.
     *
     * `$owned` lists the columns the import owns. Only they are compared and rewritten on a row
     * that already exists, so every other column is v2's and survives each run. Several
     * importers may write one table; they must name the same owned columns.
     *
     * `$parentColumn` names a column that points at a parent row in the same table
     * (`groups.parent_id`), so children are deleted before their parent.
     *
     * @param  class-string<Model>  $model
     * @param  list<string>  $owned
     */
    public function sync(string $model, array $owned, ?string $parentColumn = null): TableSync
    {
        if (! isset($this->syncs[$model])) {
            return $this->syncs[$model] = new TableSync($this, $model, $owned, $parentColumn);
        }

        if ($this->syncs[$model]->owned !== $owned) {
            throw new LogicException("Two importers name different owned columns for {$model}.");
        }

        return $this->syncs[$model];
    }

    /**
     * Make a pivot table exactly the pairs Legacy has, with the deletion brake
     * ({@see PivotSync}). `$columns` names its two id columns; `$timestamps` says whether it has
     * `created_at` and `updated_at`. With `$within`, only the rows whose first column is one of
     * those ids are compared.
     *
     * @param  array{string, string}  $columns
     * @param  iterable<array{int, int}>  $pairs
     * @param  ?list<int>  $within
     *
     * @throws DeletionBrake
     */
    public function syncPivot(string $table, array $columns, iterable $pairs, bool $timestamps = false, ?array $within = null): void
    {
        (new PivotSync($this, $table, $columns, $timestamps))->sync($pairs, $within);
    }

    /**
     * The v2 id a Legacy row was imported as in this run, or null when this run did not see it.
     * For an importer whose rows point at another area's rows (a membership at its Group).
     *
     * @param  class-string<Model>  $model
     */
    public function idOf(string $model, string $source, int|string $key): ?int
    {
        if (! isset($this->syncs[$model])) {
            throw new LogicException("{$model} is not imported yet in this run: check the order of Import::IMPORTERS.");
        }

        return $this->syncs[$model]->idOf($source, $key);
    }

    /**
     * The report's numbers for one v2 table. {@see TableSync} counts for itself; an importer
     * that writes a table another way counts here.
     */
    public function counts(string $table): Counts
    {
        return $this->counts[$table] ??= new Counts;
    }

    /**
     * Report something the Support-operator should read, on a run that is still good: text that
     * does not parse, an unknown code, a missing file, or a row left over from something Legacy
     * deleted (a Member, a roster row, a committee, a meeting). `$area` is the v2 table or the
     * area's name. With `--final`, a warning is an error.
     */
    public function warn(string $area, string $message): void
    {
        $this->problems[] = ['level' => $this->final ? 'error' : 'warning', 'area' => $area, 'message' => $message];
    }

    /**
     * Report a row the import refused to guess about: two sign-in rows of different people that
     * still share an email, or a step after the commit that threw. The run still commits, but an
     * error blocks the Beta and Cutover gates.
     */
    public function error(string $area, string $message): void
    {
        $this->problems[] = ['level' => 'error', 'area' => $area, 'message' => $message];
    }

    /**
     * Report, in one line per Legacy table, the rows left out because they point at a Member
     * Legacy does not have: Legacy deletes a Member and leaves what hung off them, so the line
     * comes back every night until those rows go. For example "3 MembersBoardPositions rows
     * point at Members Legacy does not have (MemberIDs 4, 9): not imported."
     *
     * `$ids` holds one id per row left out: the MemberID, or what the rows name the Member by
     * (`$idLabel`, such as a roster row). `$unit` is what one row is ("row", "month"), and
     * `$who` what the rows point at.
     *
     * @param  list<int>  $ids
     */
    public function missingMembers(string $area, string $table, array $ids, string $unit = 'row', string $who = 'Members', string $idLabel = 'MemberIDs'): void
    {
        // A position account is left out on purpose and reported once, by the Members import.
        if ($idLabel === 'MemberIDs') {
            $ids = array_values(array_filter($ids, fn (int $id) => ! $this->isPositionAccount($id)));
        }

        if ($ids === []) {
            return;
        }

        $count = count($ids);
        $named = array_unique($ids);
        sort($named);

        $this->report(self::MISSING_MEMBER_LEVEL, $area, "{$count} {$table} ".($count === 1 ? "{$unit} points" : "{$unit}s point")
            ." at {$who} Legacy does not have ({$idLabel} ".implode(', ', $named).'): not imported.');
    }

    /**
     * Record a Legacy exec position account the Members import left out (#1224), with the
     * Legacy MemberID of the officeholder its seats and Invitations go to, or null for none.
     */
    public function leaveOutPositionAccount(int $legacyId, ?int $officeholder): void
    {
        $this->positionAccounts[$legacyId] = $officeholder;
    }

    /** Whether a Legacy MemberID is an exec position account the import leaves out (#1224). */
    public function isPositionAccount(int|string|null $legacyId): bool
    {
        return array_key_exists((int) $legacyId, $this->positionAccounts);
    }

    /**
     * Who holds what a Legacy MemberID holds now: the officeholder of a position account (null
     * when the import found none), or the Member themself.
     */
    public function holderOf(int|string|null $legacyId): ?int
    {
        $legacyId = (int) $legacyId;

        return $this->isPositionAccount($legacyId) ? $this->positionAccounts[$legacyId] : $legacyId;
    }

    private function report(string $level, string $area, string $message): void
    {
        $level === 'error' ? $this->error($area, $message) : $this->warn($area, $message);
    }

    /**
     * Do something once the run's transaction has committed, never when it rolled back: the
     * document file copy (#1127), which writes to disk and cannot roll back. It may still report
     * problems through {@see warn()} and {@see error()}.
     *
     * @param  callable(): void  $callback
     */
    public function afterCommit(callable $callback): void
    {
        $this->afterCommit[] = $callback;
    }

    /**
     * Run the after-commit callbacks, for {@see Import} once the transaction committed. The data
     * is in, so a callback that throws is an error in the report, not a failed run.
     */
    public function committed(): void
    {
        foreach ($this->afterCommit as $callback) {
            try {
                $callback();
            } catch (Throwable $e) {
                report($e);
                $this->error('run', 'A step after the commit threw. '.$e::class.': '.$e->getMessage());
            }
        }
    }

    /**
     * Write every row the syncs are still holding back. {@see Import} calls it after each
     * importer, so the next one reads v2 as the last one left it.
     */
    public function flush(): void
    {
        foreach ($this->syncs as $sync) {
            $sync->flush();
        }
    }

    /**
     * Delete, from every imported table, the v2 rows no importer saw (ADR-0035 §4). Tables go in
     * reverse order of first use, so rows are deleted before the rows they point at.
     *
     * @throws DeletionBrake
     */
    public function deleteUnseen(): void
    {
        foreach (array_reverse($this->syncs) as $sync) {
            $sync->deleteUnseen();
        }
    }

    /**
     * @return array<string, array{inserted: int, updated: int, deleted: int, unchanged: int}>
     */
    public function countsByTable(): array
    {
        return array_map(fn (Counts $counts) => $counts->toArray(), $this->counts);
    }

    /**
     * @return list<array{level: string, area: string, message: string}>
     */
    public function problems(): array
    {
        return $this->problems;
    }
}
