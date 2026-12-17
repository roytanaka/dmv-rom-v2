<?php

namespace App\Legacy;

/**
 * What one run did to one v2 table (spec #1114): the four numbers the report shows.
 */
final class Counts
{
    public int $inserted = 0;

    public int $updated = 0;

    public int $deleted = 0;

    public int $unchanged = 0;

    /**
     * @return array{inserted: int, updated: int, deleted: int, unchanged: int}
     */
    public function toArray(): array
    {
        return [
            'inserted' => $this->inserted,
            'updated' => $this->updated,
            'deleted' => $this->deleted,
            'unchanged' => $this->unchanged,
        ];
    }
}
