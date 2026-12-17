<?php

namespace App\Legacy\Scheduling;

use App\Legacy\Importers\SchedulingImporter;

/**
 * Visitor Wayfinders' scheduling (spec #1114, #1133): Legacy's events, see {@see EventScheduling}
 * for the field map. Wayfinders own the activity list, the events of a committee no other
 * class imports, and the seat rows of events Legacy deleted.
 */
final class WayfindersScheduling extends EventScheduling
{
    public function symbol(): string
    {
        return 'special';
    }

    protected function takes(string $committee): bool
    {
        return $committee === $this->symbol() || ! in_array($committee, self::othersCommittees(), true);
    }

    protected function takesSeatsWithNoEvent(): bool
    {
        return true;
    }

    protected function ownsActivities(): bool
    {
        return true;
    }

    protected function kindSource(): string
    {
        return self::ACTIVITIES;
    }

    /**
     * The committees whose events another class imports.
     *
     * @return list<string>
     */
    private static function othersCommittees(): array
    {
        $others = array_filter(SchedulingImporter::GROUPS, fn (string $class) => is_subclass_of($class, EventScheduling::class) && $class !== self::class);

        return array_values(array_map(fn (string $class) => app($class)->symbol(), $others));
    }
}
