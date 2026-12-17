<?php

namespace App\Legacy\Importers;

use App\Legacy\Importer;
use App\Legacy\Maps\SavedQueryMap;
use App\Legacy\Run;
use App\Models\Group;
use App\Models\SavedQuery;

/**
 * Saved queries (spec #1114, #1126, ADR-0038 §7): each `MembersQueries` row whose clauses
 * translate into v2's ({@see SavedQueryMap}) becomes a v2 Saved query, found again by its ID. A
 * query that does not translate is not imported, with a warning; one that loses a column v2
 * does not show, or its sort, is imported with a warning. After {@see GroupImporter}: a
 * committee clause names a v2 Group. Who made or last edited a query is v2's.
 */
final class SavedQueryImporter implements Importer
{
    public const SOURCE = 'MembersQueries';

    public const OWNED = ['name', 'clauses', 'conjunction', 'sort', 'output_columns'];

    public function import(Run $run): void
    {
        $queries = $run->sync(SavedQuery::class, self::OWNED);
        $map = new SavedQueryMap(Group::query()->pluck('name', 'slug')->all());

        foreach ($run->legacy->rows($run->legacy->table(self::SOURCE)->orderBy('ID')) as $row) {
            $translated = $map->translate($row);
            $named = "Saved query {$row->ID} \"".trim((string) $row->Name).'"';

            if ($translated['query'] === null) {
                $run->warn('saved_queries', "{$named}: {$translated['skipped']}: not imported.");

                continue;
            }

            if ($translated['changes'] !== []) {
                $run->warn('saved_queries', "{$named}: ".implode(', and ', $translated['changes']).'.');
            }

            $queries->put(self::SOURCE, $row->ID, $translated['query']);
        }
    }
}
