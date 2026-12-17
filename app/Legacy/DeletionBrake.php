<?php

namespace App\Legacy;

use RuntimeException;

/**
 * The deletion brake tripped (spec #1114): the run would delete more than 5% of a table, which
 * is what a Legacy read that came back empty or cut short looks like. Thrown inside the run's
 * transaction, so the run rolls back. `--allow-mass-delete` lets one run through.
 */
final class DeletionBrake extends RuntimeException
{
    public function __construct(string $table, int $doomed, int $total)
    {
        $share = round($doomed / $total * 100, 1);

        parent::__construct(
            "The run would delete {$doomed} of {$total} rows in {$table} ({$share}%), more than the "
            .(Run::BRAKE * 100).'% deletion brake allows. If Legacy really lost these rows, run it again with --allow-mass-delete.'
        );
    }
}
