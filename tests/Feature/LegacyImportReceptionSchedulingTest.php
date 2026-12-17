<?php

use App\Enums\LegacyImportStatus;
use App\Enums\ScheduleState;
use App\Models\Schedule;
use App\Models\Shift;
use Tests\Fixtures\LegacyFixture;
use Tests\Fixtures\Scheduling\ImportedSchedules;
use Tests\Fixtures\Scheduling\ReceptionTables;

/*
 * Reception's scheduling in the nightly Legacy import (spec #1114, #1134), tested through
 * `legacy:import` on the fixture Legacy schema. `receptionSchedules` months become Schedules and
 * the `receptionscheduledTours` seat rows fold into Shifts with no kind. A seat names its holder
 * by the `reception` roster row only.
 */

/** Reception's `Committee.ID` in the fixture org, as in Legacy. */
const RECEPTION_COMMITTEE = 10;

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
});

/**
 * Seed a Legacy Member on the Reception roster and return the `commID` a seat row names them by.
 *
 * @return array{commID: int}
 */
function receptionist(int $memberId, string $lastName): array
{
    LegacyFixture::member(['MemberID' => $memberId, 'First_Name' => 'Test', 'Last_Name' => $lastName]);

    return ['commID' => LegacyFixture::roster('reception', ['MemberID' => $memberId])];
}

it('imports a day of Shifts and Sign-ups as Legacy shows it, and a run straight after changes nothing', function () {
    $ada = receptionist(10, 'Byron');
    $grace = receptionist(11, 'Hopper');

    ReceptionTables::schedule('202612', ['notes' => 'There are no Monday shifts on Boxing Day.']);

    // Monday 21 December: Ada on the morning desk and the afternoon desk free. The next
    // morning has two seats.
    ReceptionTables::seat('2026-12-21', '09:30:00', '12:30:00', $ada + ['Confirmed' => 1]);
    ReceptionTables::seat('2026-12-21', '12:30:00', '15:30:00');
    ReceptionTables::seat('2026-12-22', '09:30:00', '12:30:00', $grace);
    ReceptionTables::seat('2026-12-22', '09:30:00', '12:30:00', $ada);

    $this->artisan('legacy:import')->assertSuccessful();

    $reception = ImportedSchedules::group(RECEPTION_COMMITTEE);

    expect(ImportedSchedules::day($reception, '2026-12-21'))->toBe([
        ['09:30-12:30', null, 1, ['Byron' => null]],
        ['12:30-15:30', null, 1, []],
    ])->and(ImportedSchedules::day($reception, '2026-12-22'))->toBe([
        ['09:30-12:30', null, 2, ['Byron' => null, 'Hopper' => null]],
    ]);

    $schedule = Schedule::sole();
    expect($schedule->group_id)->toBe($reception->id)
        ->and($schedule->name)->toBe('December, 2026')
        ->and($schedule->starts_on->toDateString())->toBe('2026-12-01')
        ->and($schedule->ends_on->toDateString())->toBe('2026-12-31')
        ->and($schedule->state)->toBe(ScheduleState::Published)
        ->and($schedule->description)->toBe('There are no Monday shifts on Boxing Day.')
        ->and($reception->shiftKinds()->count())->toBe(0)
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean)
        ->and(ImportedSchedules::counts())->toBe([
            'shift_kinds' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'schedules' => ['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'shifts' => ['inserted' => 3, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'sign_ups' => ['inserted' => 3, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
        ]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::counts())->toBe([
        'shift_kinds' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
        'schedules' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1],
        'shifts' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3],
        'sign_ups' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3],
    ]);
});

it('reports a seat held by a roster row Legacy no longer has, and imports it as a free seat', function () {
    $ada = receptionist(10, 'Byron');

    ReceptionTables::schedule('201810');
    ReceptionTables::seat('2018-10-27', '11:00:00', '14:30:00', $ada);
    ReceptionTables::seat('2018-10-27', '11:00:00', '14:30:00', ['commID' => 57]);
    ReceptionTables::seat('2018-10-28', '11:00:00', '14:30:00', ['commID' => 57]);

    $this->artisan('legacy:import')->assertSuccessful();

    $reception = ImportedSchedules::group(RECEPTION_COMMITTEE);

    expect(ImportedSchedules::day($reception, '2018-10-27'))->toBe([['11:00-14:30', null, 2, ['Byron' => null]]])
        ->and(ImportedSchedules::day($reception, '2018-10-28'))->toBe([['11:00-14:30', null, 1, []]])
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(ImportedSchedules::problems('warning', 'sign_ups'))->toBe([
            '2 receptionscheduledTours rows are held by someone Legacy no longer has (commID 57): imported as free seats.',
        ]);
});

it('ends a Shift at TimeEnd, not at the hours the Statistician credited, and warns about an end that is no time', function () {
    $ada = receptionist(10, 'Byron');

    ReceptionTables::schedule('201507');
    // Legacy's monthly schedule shows the Saturday desk as 11:00 to 2:30; Count says 3 hours.
    ReceptionTables::seat('2015-07-04', '11:00:00', '14:30:00', $ada + ['Count' => 3]);
    // Typing errors in Legacy: an end of 230 hours, and an end before the start.
    $noTime = ReceptionTables::seat('2015-07-06', '09:30:00', '230:00:00', $ada);
    $before = ReceptionTables::seat('2015-07-06', '12:30:00', '09:30:00', $ada);

    $this->artisan('legacy:import')->assertSuccessful();

    $reception = ImportedSchedules::group(RECEPTION_COMMITTEE);

    expect(ImportedSchedules::day($reception, '2015-07-04'))->toBe([['11:00-14:30', null, 1, ['Byron' => null]]])
        ->and(ImportedSchedules::day($reception, '2015-07-06'))->toBe([
            ['09:30-09:30', null, 1, ['Byron' => null]],
            ['12:30-12:30', null, 1, ['Byron' => null]],
        ])
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
            "2 receptionscheduledTours rows have no length (ID {$noTime}, {$before}): imported with the end at the start.",
        ]);
});

it('imports a month the Scheduler is still building as a draft', function () {
    ReceptionTables::schedule('202702', ['status' => 'edit']);
    ReceptionTables::schedule('202611', ['status' => 'confirm', 'MONTH_YEAR' => '']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Schedule::orderBy('starts_on')->get()->mapWithKeys(fn (Schedule $schedule) => [$schedule->name => $schedule->state])->all())->toBe([
        'November 2026' => ScheduleState::Published,
        'February, 2027' => ScheduleState::Draft,
    ])->and(Shift::count())->toBe(0);
});
