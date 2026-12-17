<?php

namespace App\Legacy\Scheduling;

/**
 * The events of Friends of Earth and Space, which the Visitor Wayfinders Scheduler built in Legacy's event
 * tool (#1133). See {@see EventScheduling} for the field map.
 */
final class FriendsOfEarthAndSpaceScheduling extends EventScheduling
{
    public function symbol(): string
    {
        return 'fes';
    }
}
