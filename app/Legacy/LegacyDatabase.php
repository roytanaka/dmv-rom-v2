<?php

namespace App\Legacy;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\LazyCollection;

/**
 * The Legacy database, read-only (spec #1114, ADR-0035 §4). The one place that names the `legacy`
 * connection; importers reach it as `$run->legacy`. Its database user can only SELECT.
 */
final class LegacyDatabase
{
    public const CONNECTION = 'legacy';

    /**
     * A query on one Legacy table, named without its `dmv_` prefix (the connection adds it).
     * For reads only. Pass it to {@see rows()} to get the rows with their text converted.
     */
    public function table(string $table): Builder
    {
        return DB::connection(self::CONNECTION)->table($table);
    }

    /**
     * The rows of a Legacy table or query, read once, with every text field converted to UTF-8
     * ({@see Text}). Legacy tables are MyISAM, so a read is not a snapshot: a row written during
     * the run arrives the next night.
     *
     * @return LazyCollection<int, object>
     */
    public function rows(string|Builder $source): LazyCollection
    {
        $query = is_string($source) ? $this->table($source) : $source;

        return $query->cursor()->map(function (object $row): object {
            foreach (get_object_vars($row) as $field => $value) {
                if (is_string($value)) {
                    $row->{$field} = Text::toUtf8($value);
                }
            }

            return $row;
        });
    }
}
