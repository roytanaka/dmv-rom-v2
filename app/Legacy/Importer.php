<?php

namespace App\Legacy;

/**
 * One area of the Legacy import (spec #1114): Groups, Members, hours and so on. An importer reads
 * its Legacy tables through `$run->legacy` and writes each row to v2 through `$run->sync()`. It
 * never deletes: the run deletes what no importer saw, after the last importer.
 *
 * Add a new importer to {@see Import::IMPORTERS}, after the areas its rows point at.
 */
interface Importer
{
    public function import(Run $run): void;
}
