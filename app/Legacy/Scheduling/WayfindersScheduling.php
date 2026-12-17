<?php

namespace App\Legacy\Scheduling;

/**
 * Visitor Wayfinders' scheduling (spec #1114, #1133): Legacy's events, see {@see EventScheduling}
 * for the field map. Wayfinders own the activity list, the events of a committee no other
 * class imports, and the seat rows of events Legacy deleted.
 */
final class WayfindersScheduling extends EventScheduling
{
    public function __construct()
    {
        parent::__construct(self::WAYFINDERS);
    }

    protected function takes(string $committee): bool
    {
        return $committee === $this->symbol() || ! in_array($committee, self::FRIENDS, true);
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
}
