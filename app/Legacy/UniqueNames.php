<?php

namespace App\Legacy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Names that are unique in a Group (spec #1114): Objects, Tours and booking types. Legacy does
 * not hold its names unique, and a row renamed in Legacy may take a name another row still has
 * until the end of the run, which would trip v2's unique index.
 */
final class UniqueNames
{
    /** A name as v2's unique index compares it: no case, no accents, no outer spaces. */
    public static function key(string $name): string
    {
        return Str::lower(Str::ascii(trim($name)));
    }

    /**
     * Free each name this run gives to another row of the Group. The name is parked as
     * `legacy-import-parked-<id>` (plain query, no events); the owned columns rewrite it, or the
     * run deletes the row. A row made in v2 with a name this run gives keeps it, so the Legacy
     * row with that name can take it over.
     *
     * @param  array<string, array{id: int, name: string}>  $named  name key ({@see key()}) => the Legacy row this run gives the name to
     * @return array<string, int> name key => id of the row made in v2 with that name
     */
    public static function release(TableSync $sync, string $table, string $source, int $groupId, array $named): array
    {
        $made = [];

        foreach (DB::table($table)->where('group_id', $groupId)->get(['id', 'name']) as $row) {
            $key = self::key($row->name);
            $id = (int) $row->id;

            if (! isset($named[$key])) {
                continue;
            }

            $owner = $sync->knownId($source, $named[$key]['id']);

            if ($owner === $id) {
                continue;
            }

            if ($owner === null && ! $sync->isKeyed($id)) {
                $made[$key] = $id;

                continue;
            }

            DB::table($table)->where('id', $id)->update(['name' => "legacy-import-parked-{$id}"]);
        }

        return $made;
    }
}
