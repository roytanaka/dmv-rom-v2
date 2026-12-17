<?php

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;

/*
 * The Legacy import's schedule (spec #1114, #1121): nightly at 04:30 in the org timezone, after
 * the Legacy app's own 03:00 job, under an overlap lock. It runs only where
 * LEGACY_IMPORT_ENABLED is on (Beta). Prior art: DailyPassScheduleTest.
 */

/** The scheduled `legacy:import` event. */
function legacyImportEvent(): Event
{
    return collect(app(Schedule::class)->events())
        ->sole(fn (Event $event) => str_contains($event->command ?? '', 'legacy:import'));
}

it('is off unless the setting turns it on', function () {
    expect(config('legacy.import_enabled'))->toBeFalse();
});

it('runs at 04:30 in the org timezone', function () {
    $event = legacyImportEvent();

    expect($event->expression)->toBe('30 4 * * *')
        ->and($event->timezone)->toBe(config('app.org_timezone'));
});

it('locks against overlap for six hours, above a worst-case first run', function () {
    $event = legacyImportEvent();

    expect($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(360);
});

it('does nothing on schedule while the setting is off', function () {
    config(['legacy.import_enabled' => false]);

    expect(legacyImportEvent()->filtersPass(app()))->toBeFalse();
});

it('runs on schedule where the setting is on', function () {
    config(['legacy.import_enabled' => true]);

    expect(legacyImportEvent()->filtersPass(app()))->toBeTrue();
});
