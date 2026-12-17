<?php

namespace App\Legacy\Scheduling;

use App\Legacy\Importers\SchedulingImporter;
use App\Legacy\Run;

/**
 * One Group's scheduling in the Legacy import (spec #1114, #1129). Each Group keeps its
 * schedule in its own Legacy tables, with its own columns, so each has a class that reads them
 * and hands what it finds to a {@see ScheduleWriter}: the shift kinds, the Schedules, and one
 * {@see Seat} per Legacy seat row. The writer does the rest, the same way for every Group.
 *
 * List a new Group in {@see SchedulingImporter::groups()}.
 */
interface GroupScheduling
{
    /** The Group's committee symbol in Legacy (`vg`), lowercase. */
    public function symbol(): string;

    /** Read the Group's Legacy scheduling tables and give every kind, Schedule and seat to the writer. */
    public function import(Run $run, ScheduleWriter $to): void;
}
