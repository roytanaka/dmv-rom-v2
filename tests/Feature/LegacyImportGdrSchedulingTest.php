<?php

use App\Enums\LegacyImportStatus;
use App\Enums\ScheduleState;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\SignUp;
use Tests\Fixtures\LegacyFixture;
use Tests\Fixtures\Scheduling\GdrTables;
use Tests\Fixtures\Scheduling\ImportedSchedules;

/*
 * GDR's daily tours in the nightly Legacy import (spec #1114, #1132), tested through
 * `legacy:import` on the fixture Legacy schema. GDR's seat rows name the guide by the `gdr`
 * roster row only, keep a start and no length, and record where the visitors came from.
 */

/** GDR's `Committee.ID` in the fixture org, as in Legacy. */
const GDR_COMMITTEE = 4;

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
    GdrTables::seedSignupTours();
});

/**
 * Seed a Legacy Member on the GDR roster and return the roster row ID, which is how a GDR seat
 * row names its guide.
 */
function gdrGuide(int $memberId, string $lastName): int
{
    LegacyFixture::member(['MemberID' => $memberId, 'First_Name' => 'Test', 'Last_Name' => $lastName]);

    return LegacyFixture::roster('gdr', ['MemberID' => $memberId]);
}

it('imports a day of tours, one hour each, folding the seat rows of a tour into its capacity', function () {
    $ada = gdrGuide(10, 'Byron');
    $grace = gdrGuide(11, 'Hopper');

    GdrTables::schedule('202701', ['notes' => 'Vous pouvez prendre n’importe quelle plage.']);

    // Thursday 14 January, as Legacy shows it: two "Les trésors" seats at 14:00, one taken,
    // and a "Le choix du guide" tour at 14:00 and at 11:30.
    GdrTables::seat('2027-01-14', '14:00:00', ['GDRID' => $ada, 'Visitors' => 12]);
    GdrTables::seat('2027-01-14', '14:00:00');
    GdrTables::seat('2027-01-14', '14:00:00', ['GDRID' => $grace, 'SignupTourID' => 1, 'TourID' => 7]);
    GdrTables::seat('2027-01-14', '11:30:00', ['GDRID' => $grace, 'SignupTourID' => 1]);
    // The next day is not this day.
    GdrTables::seat('2027-01-15', '14:00:00', ['GDRID' => $ada]);

    $this->artisan('legacy:import')->assertSuccessful();

    $gdr = ImportedSchedules::group(GDR_COMMITTEE);

    expect(ImportedSchedules::day($gdr, '2027-01-14'))->toBe([
        ['11:30-12:30', 'Le choix du guide', 1, ['Hopper' => null]],
        ['14:00-15:00', 'Le choix du guide', 1, ['Hopper' => null]],
        ['14:00-15:00', 'Les trésors du musée', 2, ['Byron' => 12]],
    ]);

    $schedule = Schedule::sole();
    expect($schedule->group_id)->toBe($gdr->id)
        ->and($schedule->name)->toBe('January, 2027')
        ->and($schedule->starts_on->toDateString())->toBe('2027-01-01')
        ->and($schedule->ends_on->toDateString())->toBe('2027-01-31')
        ->and($schedule->state)->toBe(ScheduleState::Published)
        ->and($schedule->description)->toBe('Vous pouvez prendre n’importe quelle plage.')
        ->and($schedule->group_tour_month)->toBeNull();

    // 14:00 at the museum in January is 19:00 UTC. The slot names lose Legacy's padding and
    // its "pick a tour" arrow.
    expect(Shift::orderByDesc('starts_at')->first()->starts_at->toDateTimeString())->toBe('2027-01-15 19:00:00')
        ->and($gdr->shiftKinds()->orderBy('sort_order')->pluck('name')->all())
        ->toBe(['Le choix du guide', 'Les trésors du musée', 'Le Canada au musée', 'Gallerie ou Musee'])
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean)
        ->and(ImportedSchedules::counts())->toBe([
            'shift_kinds' => ['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'schedules' => ['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'shifts' => ['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'sign_ups' => ['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
        ]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::counts())->toBe([
        'shift_kinds' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4],
        'schedules' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1],
        'shifts' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4],
        'sign_ups' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4],
    ]);
});

it('imports what the guide recorded: the visitors, where they came from, and the people they talked to', function () {
    $ada = gdrGuide(10, 'Byron');
    $grace = gdrGuide(11, 'Hopper');

    GdrTables::schedule('202611', ['status' => 'final']);
    GdrTables::seat('2026-11-05', '14:00:00', ['GDRID' => $ada, 'Visitors' => 9, 'Visitorsfr' => 2, 'Visitorspq' => 4,
        'Visitorsto' => 1, 'Visitorsroc' => 0, 'Visitorsoth' => 2, 'Interactions' => 5, 'Confirmed' => 1]);
    // Before 2019 a guide typed the visitors only. Legacy cannot tell an empty
    // "interactions" box from a zero.
    GdrTables::seat('2026-11-06', '14:00:00', ['GDRID' => $grace, 'Visitors' => 0, 'Confirmed' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    $recorded = fn (string $lastName) => SignUp::whereRelation('member', 'last_name', $lastName)->sole()
        ->only(['visitor_count', 'extra_interaction_count', 'visitors_france_europe', 'visitors_quebec',
            'visitors_toronto', 'visitors_rest_of_canada', 'visitors_other_countries']);

    expect($recorded('Byron'))->toBe([
        'visitor_count' => 9, 'extra_interaction_count' => 5, 'visitors_france_europe' => 2, 'visitors_quebec' => 4,
        'visitors_toronto' => 1, 'visitors_rest_of_canada' => 0, 'visitors_other_countries' => 2,
    ])->and($recorded('Hopper'))->toBe([
        'visitor_count' => 0, 'extra_interaction_count' => null, 'visitors_france_europe' => null, 'visitors_quebec' => null,
        'visitors_toronto' => null, 'visitors_rest_of_canada' => null, 'visitors_other_countries' => null,
    ]);
});

it('imports a month the Scheduler is building as a draft, and leaves the group-tour month to the Bookings import', function () {
    // Legacy keeps a second row per month for its group tours, often written first.
    GdrTables::schedule('202702', ['status' => 'group', 'MONTH_YEAR' => 'February, 2027']);
    GdrTables::schedule('202702', ['status' => 'edit', 'MONTH_YEAR' => 'Fevrier, 2027']);
    GdrTables::schedule('202701', ['status' => 'signup']);
    GdrTables::schedule('202612', ['status' => 'freeze']);
    GdrTables::schedule('202611', ['status' => 'final']);
    GdrTables::seat('2027-02-04', '14:00:00');

    $this->artisan('legacy:import')->assertSuccessful();

    $states = Schedule::whereNull('group_tour_month')->orderBy('starts_on')->get()->mapWithKeys(fn (Schedule $schedule) => [$schedule->name => $schedule->state])->all();

    expect($states)->toBe([
        'November, 2026' => ScheduleState::Published,
        'December, 2026' => ScheduleState::Published,
        'January, 2027' => ScheduleState::Published,
        'Fevrier, 2027' => ScheduleState::Draft,
    ])->and(Shift::sole()->schedule->name)->toBe('Fevrier, 2027')
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean);
});

it('finds the guide through the roster row, and reports a guide Legacy has lost', function () {
    $ada = gdrGuide(10, 'Byron');

    GdrTables::schedule('201410', ['status' => 'final']);
    GdrTables::seat('2014-10-01', '14:00:00', ['GDRID' => $ada]);
    // A roster row that is gone, twice.
    GdrTables::seat('2014-10-02', '14:00:00', ['GDRID' => 77]);
    GdrTables::seat('2014-10-03', '14:00:00', ['GDRID' => 77]);

    $this->artisan('legacy:import')->assertSuccessful();

    $gdr = ImportedSchedules::group(GDR_COMMITTEE);

    // The seat stays, free: the tour ran.
    expect(ImportedSchedules::day($gdr, '2014-10-01'))->toBe([['14:00-15:00', 'Les trésors du musée', 1, ['Byron' => null]]])
        ->and(ImportedSchedules::day($gdr, '2014-10-02'))->toBe([['14:00-15:00', 'Les trésors du musée', 1, []]])
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(ImportedSchedules::problems('warning', 'sign_ups'))->toBe([
            '2 gdrscheduledTours rows are held by someone Legacy no longer has (GDRID 77): imported as free seats.',
        ]);
});

it('imports a seat whose slot Legacy deleted with no kind, and leaves out a seat with no day', function () {
    GdrTables::schedule('202002', ['status' => 'final']);
    GdrTables::seat('2020-02-06', '14:00:00', ['SignupTourID' => 31]);
    $zeroDate = GdrTables::seat('2020-02-07', '14:00:00', ['Date' => '0000-00-00 00:00:00', 'YYYYMM' => '202002']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(GDR_COMMITTEE), '2020-02-06'))->toBe([['14:00-15:00', null, 1, []]])
        ->and(Shift::count())->toBe(1)
        ->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
            "1 gdrscheduledTours row has no day or no time (ID {$zeroDate}): not imported.",
            '1 gdrscheduledTours row has the shift kind "31", which Legacy\'s list of kinds does not have: imported with no kind.',
        ]);
});
