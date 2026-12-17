<?php

use App\Enums\LegacyImportStatus;
use App\Enums\ScheduleState;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\SignUp;
use Tests\Fixtures\LegacyFixture;
use Tests\Fixtures\Scheduling\DocentsTables;
use Tests\Fixtures\Scheduling\ImportedSchedules;

/*
 * Docents' daily-tour scheduling in the nightly Legacy import (spec #1114, #1130), tested through
 * `legacy:import` on the fixture Legacy schema. Each `docentscheduledTours` row is one tour,
 * so one seat; the tours that agree on day, time and tour slot fold into one Shift.
 */

/** Docents' `Committee.ID` in the fixture org, as in Legacy. */
const DOCENTS_COMMITTEE = 2;

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
    DocentsTables::seedSignupTours();
});

/**
 * Seed a Legacy Member on the Docents roster and return the roster row's ID, which is how a
 * tour row names its docent.
 *
 * @param  array<string, mixed>  $member
 * @return array{DocentID: int}
 */
function docent(int $memberId, string $lastName, array $member = []): array
{
    LegacyFixture::member($member + ['MemberID' => $memberId, 'First_Name' => 'Test', 'Last_Name' => $lastName]);

    return ['DocentID' => LegacyFixture::roster('docent', ['MemberID' => $memberId])];
}

it('imports a day of tours, folding the tours of one slot at one time into a Shift', function () {
    $ada = docent(10, 'Byron');
    $grace = docent(11, 'Hopper');
    $mary = docent(12, 'Somerville');

    DocentsTables::schedule('202612', ['status' => 'final', 'notes' => 'The schedule has been finalized.']);

    // Thursday 10 December, as Legacy shows it: two Highlights tours at 11:00, one free, and
    // two Gallery/Theme tours at 13:00, each docent giving the tour they picked.
    DocentsTables::tour('2026-12-10', '11:00:00', $ada + ['Visitors' => 22, 'Interactions' => 4, 'Confirmed' => 1, 'TourID' => 7]);
    DocentsTables::tour('2026-12-10', '11:00:00', $grace + ['Visitors' => 15, 'Interactions' => 0, 'Confirmed' => 1, 'TourID' => 7]);
    DocentsTables::tour('2026-12-10', '11:00:00');
    DocentsTables::tour('2026-12-10', '13:30:00', $mary + ['SignupTourID' => 1, 'TourID' => 25]);
    DocentsTables::tour('2026-12-10', '13:30:00', $ada + ['SignupTourID' => 1, 'TourID' => 31]);
    // The next day is not this day.
    DocentsTables::tour('2026-12-11', '11:00:00', $grace);

    $this->artisan('legacy:import')->assertSuccessful();

    $docents = ImportedSchedules::group(DOCENTS_COMMITTEE);

    // A tour is an hour: Legacy credits one hour for each tour given.
    expect(ImportedSchedules::day($docents, '2026-12-10'))->toBe([
        ['11:00-12:00', 'Museum Highlights', 3, ['Byron' => 22, 'Hopper' => 15]],
        ['13:30-14:30', 'Gallery/Theme >', 2, ['Byron' => null, 'Somerville' => null]],
    ]);

    $schedule = Schedule::sole();
    expect($schedule->group_id)->toBe($docents->id)
        ->and($schedule->name)->toBe('December, 2026')
        ->and($schedule->starts_on->toDateString())->toBe('2026-12-01')
        ->and($schedule->ends_on->toDateString())->toBe('2026-12-31')
        ->and($schedule->state)->toBe(ScheduleState::Published)
        ->and($schedule->description)->toBe('The schedule has been finalized.');

    // The talked-to number beside the tour's visitors, zero included when it was typed.
    expect(SignUp::whereRelation('member', 'last_name', 'Byron')->whereNotNull('visitor_count')->sole()->extra_interaction_count)->toBe(4)
        ->and(SignUp::whereRelation('member', 'last_name', 'Hopper')->whereNotNull('visitor_count')->sole()->extra_interaction_count)->toBe(0)
        // Legacy's 0 on a tour nobody signed out of is not a number anyone typed.
        ->and(SignUp::whereNull('visitor_count')->pluck('extra_interaction_count')->unique()->all())->toBe([null])
        // 11:00 at the museum in December is 16:00 UTC.
        ->and(Shift::orderBy('starts_at')->first()->starts_at->toDateTimeString())->toBe('2026-12-10 16:00:00')
        ->and($docents->shiftKinds()->orderBy('sort_order')->pluck('active', 'name')->all())->toBe([
            'Gallery/Theme >' => true, 'Museum Highlights' => true, 'Family Museum' => true, 'Water' => false,
        ])
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean)
        ->and(ImportedSchedules::counts())->toBe([
            'shift_kinds' => ['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'schedules' => ['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'shifts' => ['inserted' => 3, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'sign_ups' => ['inserted' => 5, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
        ]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::counts())->toBe([
        'shift_kinds' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4],
        'schedules' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1],
        'shifts' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3],
        'sign_ups' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 5],
    ]);
});

it('imports each month\'s daily-tour row, and leaves its group-tour row to the Bookings import, and the placeholder alone', function () {
    DocentsTables::schedule('202702', ['status' => 'signup']);
    DocentsTables::schedule('202702', ['status' => 'group', 'notes' => '']);
    DocentsTables::schedule('202612', ['status' => 'freeze']);
    DocentsTables::schedule('202102', ['status' => 'edit', 'notes' => '']);
    DocentsTables::schedule('201108', ['status' => 'final']);
    DocentsTables::schedule('201107', ['status' => 'dummy', 'notes' => 'Dummy info']);

    $this->artisan('legacy:import')->assertSuccessful();

    $states = Schedule::whereNull('group_tour_month')->orderBy('starts_on')->get()->mapWithKeys(fn (Schedule $schedule) => [$schedule->name => $schedule->state])->all();

    expect($states)->toBe([
        'August, 2011' => ScheduleState::Published,
        'February, 2021' => ScheduleState::Draft,
        'December, 2026' => ScheduleState::Published,
        'February, 2027' => ScheduleState::Published,
    ])->and(Schedule::where('name', 'February, 2021')->sole()->description)->toBeNull()
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean);
});

it('reports a tour whose docent Legacy has lost, and a tour with no day', function () {
    $ada = docent(10, 'Byron');

    DocentsTables::schedule('201211', ['status' => 'final']);
    DocentsTables::tour('2012-11-07', '14:00:00', $ada + ['Visitors' => 10, 'Confirmed' => 1]);
    // A roster row that is gone: the tour ran, with someone.
    DocentsTables::tour('2012-11-07', '14:00:00', ['DocentID' => 77, 'Visitors' => 12, 'Confirmed' => 1]);
    // Legacy holds a zero-date.
    $zeroDate = DocentsTables::tour('2012-11-07', '14:00:00', $ada + ['Date' => '0000-00-00 00:00:00']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(DOCENTS_COMMITTEE), '2012-11-07'))->toBe([
        ['14:00-15:00', 'Museum Highlights', 2, ['Byron' => 10]],
    ])->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(ImportedSchedules::problems('warning', 'sign_ups'))->toBe([
            '1 docentscheduledTours row is held by someone Legacy no longer has (DocentID 77): imported as free seats.',
        ])
        ->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
            "1 docentscheduledTours row has no day or no time (ID {$zeroDate}): not imported.",
        ]);
});

it('imports a tour whose slot Legacy has deleted with no kind, and says so', function () {
    DocentsTables::schedule('202612');
    DocentsTables::tour('2026-12-10', '11:00:00', ['SignupTourID' => 41]);
    DocentsTables::tour('2026-12-10', '12:00:00', ['SignupTourID' => 41]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(DOCENTS_COMMITTEE), '2026-12-10'))->toBe([
        ['11:00-12:00', null, 1, []],
        ['12:00-13:00', null, 1, []],
    ])->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
        '2 docentscheduledTours rows have the shift kind "41", which Legacy\'s list of kinds does not have: imported with no kind.',
    ]);
});

it('follows a swap, a sign-out and a removed tour the next night', function () {
    $ada = docent(10, 'Byron');
    $grace = docent(11, 'Hopper');

    DocentsTables::schedule('202612', ['status' => 'final']);
    $adaAtEleven = DocentsTables::tour('2026-12-10', '11:00:00', $ada);
    $graceAtEleven = DocentsTables::tour('2026-12-10', '11:00:00', $grace);
    $free = DocentsTables::tour('2026-12-10', '11:00:00');

    $this->artisan('legacy:import')->assertSuccessful();

    // Overnight: Ada signs out with 18 visitors and 3 talked to, Grace moves to a tour
    // at 14:00, and the free tour is removed.
    LegacyFixture::table('docentscheduledTours')->where('ID', $adaAtEleven)->update(['Visitors' => 18, 'Interactions' => 3, 'Confirmed' => 1]);
    LegacyFixture::table('docentscheduledTours')->where('ID', $graceAtEleven)->update(['Time' => '1899-12-30 14:00:00']);
    LegacyFixture::table('docentscheduledTours')->where('ID', $free)->delete();

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(DOCENTS_COMMITTEE), '2026-12-10'))->toBe([
        ['11:00-12:00', 'Museum Highlights', 1, ['Byron' => 18]],
        ['14:00-15:00', 'Museum Highlights', 1, ['Hopper' => null]],
    ])->and(SignUp::whereRelation('member', 'last_name', 'Byron')->sole()->extra_interaction_count)->toBe(3)
        ->and(ImportedSchedules::counts()['shifts'])->toBe(['inserted' => 1, 'updated' => 1, 'deleted' => 0, 'unchanged' => 0])
        ->and(ImportedSchedules::counts()['sign_ups'])->toBe(['inserted' => 1, 'updated' => 1, 'deleted' => 1, 'unchanged' => 0]);
});
