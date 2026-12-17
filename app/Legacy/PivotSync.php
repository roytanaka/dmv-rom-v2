<?php

namespace App\Legacy;

use Illuminate\Support\Facades\DB;

/**
 * A pivot table kept in step with Legacy (spec #1114): `member_skill`, `favourite_likes`,
 * `object_sign_up`, `shift_kind_tour`, `group_shift`, `guest_option`. A pivot row has no Legacy row
 * of its own, so it cannot have a Legacy key: the table is compared whole with the pairs Legacy
 * gives, and a pair made in v2 goes like any other v2-born row. Get it through
 * {@see Run::syncPivot()}.
 *
 * The deletion brake applies as it does to a keyed table ({@see TableSync::deleteUnseen()}): a
 * compare that would delete more than {@see Run::BRAKE} of the rows it covers throws
 * {@see DeletionBrake}, unless the run has `--allow-mass-delete`.
 */
final class PivotSync
{
    /**
     * @param  array{string, string}  $columns  the pivot's two id columns
     * @param  bool  $timestamps  whether the table has `created_at` and `updated_at`
     */
    public function __construct(
        private readonly Run $run,
        private readonly string $table,
        private readonly array $columns,
        private readonly bool $timestamps = false,
    ) {}

    /**
     * Make the table exactly `$pairs`. With `$within`, only the rows whose first column is one of
     * those ids are compared (one Group's Shifts in `group_shift`); a compare that finds no row
     * there and has no pair to write leaves no line in the report.
     *
     * @param  iterable<array{int, int}>  $pairs
     * @param  ?list<int>  $within
     *
     * @throws DeletionBrake
     */
    public function sync(iterable $pairs, ?array $within = null): void
    {
        [$first, $second] = $this->columns;

        $wanted = [];

        foreach ($pairs as [$a, $b]) {
            $wanted["{$a}|{$b}"] = [$a, $b];
        }

        $scope = $within === null ? null : array_flip($within);
        $unchanged = 0;
        /** @var array<int, list<int>> first column => second-column values to delete */
        $stale = [];
        $deleted = 0;

        foreach (DB::table($this->table)->orderBy($first)->orderBy($second)->get([$first, $second]) as $row) {
            [$a, $b] = [(int) $row->{$first}, (int) $row->{$second}];

            if ($scope !== null && ! isset($scope[$a])) {
                continue;
            }

            if (isset($wanted["{$a}|{$b}"])) {
                unset($wanted["{$a}|{$b}"]);
                $unchanged++;
            } else {
                $stale[$a][] = $b;
                $deleted++;
            }
        }

        if ($scope !== null && $unchanged === 0 && $deleted === 0 && $wanted === []) {
            return;
        }

        $total = $unchanged + $deleted;

        if (! $this->run->allowMassDelete && $deleted > $total * Run::BRAKE) {
            throw new DeletionBrake($this->table, $deleted, $total);
        }

        foreach ($stale as $a => $bs) {
            foreach (array_chunk($bs, Run::BATCH) as $chunk) {
                DB::table($this->table)->where($first, $a)->whereIn($second, $chunk)->delete();
            }
        }

        $now = now();

        foreach (array_chunk(array_values($wanted), Run::BATCH) as $chunk) {
            DB::table($this->table)->insert(array_map(fn (array $pair) => [$first => $pair[0], $second => $pair[1]]
                + ($this->timestamps ? ['created_at' => $now, 'updated_at' => $now] : []), $chunk));
        }

        $counts = $this->run->counts($this->table);
        $counts->unchanged += $unchanged;
        $counts->deleted += $deleted;
        $counts->inserted += count($wanted);
    }
}
