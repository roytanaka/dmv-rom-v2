<?php

namespace App\Legacy\Importers;

use App\Legacy\Importer;
use App\Legacy\Run;
use App\Legacy\Scheduling\DocentsScheduling;
use App\Legacy\Scheduling\FriendsOfEarthAndSpaceScheduling;
use App\Legacy\Scheduling\FriendsOfPalaeontologyScheduling;
use App\Legacy\Scheduling\FriendsOfTextilesAndCostumeScheduling;
use App\Legacy\Scheduling\GalleryInterpretersScheduling;
use App\Legacy\Scheduling\GdrScheduling;
use App\Legacy\Scheduling\GroupScheduling;
use App\Legacy\Scheduling\ReceptionScheduling;
use App\Legacy\Scheduling\ScheduleWriter;
use App\Legacy\Scheduling\VisitorGuidesScheduling;
use App\Legacy\Scheduling\WayfindersScheduling;

/**
 * Schedules, Shifts, Sign-ups and shift kinds (spec #1114, #1129), all of history. After
 * {@see GroupImporter}, {@see MemberImporter} and {@see MembershipImporter}.
 *
 * Each Group stores its schedule in its own Legacy tables, so each has a
 * {@see GroupScheduling} class that reads them. What happens to the rows after that is shared:
 * the {@see ScheduleWriter} folds seat rows into Shifts with a capacity and writes the four v2
 * tables.
 */
final class SchedulingImporter implements Importer
{
    /**
     * The Groups whose scheduling imports, one class each.
     *
     * @var list<class-string<GroupScheduling>>
     */
    public const GROUPS = [
        VisitorGuidesScheduling::class,
        DocentsScheduling::class,
        GdrScheduling::class,
        ReceptionScheduling::class,
        WayfindersScheduling::class,
        FriendsOfEarthAndSpaceScheduling::class,
        FriendsOfPalaeontologyScheduling::class,
        FriendsOfTextilesAndCostumeScheduling::class,
        GalleryInterpretersScheduling::class,
    ];

    public function import(Run $run): void
    {
        // Every run syncs the four tables, so a Group whose Legacy rows are all gone still has
        // its v2 rows deleted.
        ScheduleWriter::syncs($run);

        $groupIds = GroupImporter::committeeIds($run);

        foreach (self::GROUPS as $class) {
            $group = app($class);
            $writer = new ScheduleWriter($run, $group->symbol(), $groupIds[$group->symbol()] ?? null);

            $group->import($run, $writer);
            $writer->write();
        }
    }
}
