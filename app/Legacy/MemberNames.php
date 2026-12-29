<?php

namespace App\Legacy;

use App\Legacy\Importers\MemberImporter;

/**
 * The imported Members by "first last" name. Legacy signs a News item and a Flash Message with the
 * poster's name (`createdby`), not an id. A name two Members share names nobody for sure, so it is
 * left out, and so is an exec position account's (#1224): the caller signs those as the DMV.
 */
final class MemberNames
{
    /** @param  array<string, int>  $ids  name key => v2 Member id */
    private function __construct(private readonly array $ids) {}

    /** Read Legacy's Members. After {@see MemberImporter}. */
    public static function of(Run $run): self
    {
        $legacyIds = [];

        $query = $run->legacy->table(MemberImporter::SOURCE)->select('MemberID', 'First_Name', 'Last_Name');

        foreach ($run->legacy->rows($query) as $row) {
            $legacyIds[self::key($row->First_Name.' '.$row->Last_Name)][] = (int) $row->MemberID;
        }

        $ids = [];

        foreach ($legacyIds as $name => $memberIds) {
            $id = count($memberIds) === 1 ? MemberImporter::memberId($run, $memberIds[0]) : null;

            if ($id !== null) {
                $ids[$name] = $id;
            }
        }

        return new self($ids);
    }

    /** The v2 Member a name names, or null for a blank name and one that names nobody for sure. */
    public function idOf(string $name): ?int
    {
        return $this->ids[self::key($name)] ?? null;
    }

    private static function key(string $name): string
    {
        return mb_strtolower((string) preg_replace('/\s+/', ' ', trim($name)));
    }
}
