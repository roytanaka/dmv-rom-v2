<?php

use App\Enums\Category;
use App\Enums\LegacyImportStatus;
use App\Enums\ScheduleState;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftKind;
use App\Models\SignUp;
use Tests\Fixtures\LegacyFixture;
use Tests\Fixtures\Scheduling\ImportedSchedules;
use Tests\Fixtures\Scheduling\VisitorGuidesTables;

/*
 * Visitor Guides' scheduling in the nightly Legacy import (spec #1114, #1129), tested through
 * `legacy:import` on the fixture Legacy schema. The first scheduling Group, so these tests also
 * cover what every Group's scheduling import shares: `vgSchedules` months become Schedules,
 * `vgShiftTypes` the shift kinds, and the `vgscheduledTours` seat rows fold into Shifts with a
 * capacity and one Sign-up per Member who holds a seat.
 */

/** Visitor Guides' `Committee.ID` in the fixture org, as in Legacy. */
const VISITOR_GUIDES_COMMITTEE = 6;

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
    VisitorGuidesTables::seedShiftTypes();
});

/**
 * Seed a Legacy Member on the Visitor Guides roster and return [MemberID, roster row ID], the
 * two ids a seat row names its holder by.
 *
 * @param  array<string, mixed>  $member
 * @param  array<string, mixed>  $roster
 * @return array{MemberID: int, VgID: int}
 */
function visitorGuide(int $memberId, string $lastName, array $member = [], array $roster = []): array
{
    LegacyFixture::member($member + ['MemberID' => $memberId, 'First_Name' => 'Test', 'Last_Name' => $lastName]);

    return ['MemberID' => $memberId, 'VgID' => LegacyFixture::roster('vg', $roster + ['MemberID' => $memberId])];
}

it('imports a day of Shifts and Sign-ups, folding the seat rows of a Shift into its capacity', function () {
    $ada = visitorGuide(10, 'Byron');
    $grace = visitorGuide(11, 'Hopper');

    VisitorGuidesTables::schedule('202612', ['notes' => 'Shifts are now unlimited. Please sign up']);

    // Thursday 10 December, as Legacy shows it: two guides on the desk at 10:00 with a free
    // Shadow seat beside them, and at 11:00 one guide and one free seat.
    VisitorGuidesTables::seat('2026-12-10', '10:00:00', $ada + ['Visitors' => 25, 'Confirmed' => 1]);
    VisitorGuidesTables::seat('2026-12-10', '10:00:00', $grace + ['Visitors' => 7, 'Confirmed' => 1]);
    VisitorGuidesTables::seat('2026-12-10', '10:00:00', ['Type' => 'Shadow']);
    VisitorGuidesTables::seat('2026-12-10', '11:00:00', $ada);
    VisitorGuidesTables::seat('2026-12-10', '11:00:00');
    // The next day is not this day.
    VisitorGuidesTables::seat('2026-12-11', '10:00:00', $grace);

    $this->artisan('legacy:import')->assertSuccessful();

    $visitorGuides = ImportedSchedules::group(VISITOR_GUIDES_COMMITTEE);

    expect(ImportedSchedules::day($visitorGuides, '2026-12-10'))->toBe([
        ['10:00-11:00', 'Desk', 2, ['Byron' => 25, 'Hopper' => 7]],
        ['10:00-11:00', 'Shadow', 1, []],
        ['11:00-12:00', 'Desk', 2, ['Byron' => null]],
    ]);

    $schedule = Schedule::sole();
    expect($schedule->group_id)->toBe($visitorGuides->id)
        ->and($schedule->name)->toBe('December, 2026')
        ->and($schedule->starts_on->toDateString())->toBe('2026-12-01')
        ->and($schedule->ends_on->toDateString())->toBe('2026-12-31')
        ->and($schedule->state)->toBe(ScheduleState::Published)
        ->and($schedule->description)->toBe('Shifts are now unlimited. Please sign up')
        ->and($schedule->group_tour_month)->toBeNull();

    // 10:00 at the museum in December is 15:00 UTC.
    expect(Shift::orderBy('starts_at')->first()->starts_at->toDateTimeString())->toBe('2026-12-10 15:00:00')
        ->and($visitorGuides->shiftKinds()->orderBy('sort_order')->pluck('name')->all())
        ->toBe(['Desk', 'Chen Court Bar', 'Rotunda', 'Shadow', 'Wayfinding'])
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean)
        ->and(ImportedSchedules::counts())->toBe([
            'shift_kinds' => ['inserted' => 5, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'schedules' => ['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'shifts' => ['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'sign_ups' => ['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
        ]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::counts())->toBe([
        'shift_kinds' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 5],
        'schedules' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1],
        'shifts' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4],
        'sign_ups' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4],
    ]);
});

it('imports a month the Scheduler is still building as a draft, and every other month as published', function () {
    VisitorGuidesTables::schedule('202702', ['status' => 'edit', 'notes' => '']);
    VisitorGuidesTables::schedule('202701', ['status' => 'final']);
    VisitorGuidesTables::schedule('202611', ['status' => 'confirm', 'MONTH_YEAR' => '']);

    $this->artisan('legacy:import')->assertSuccessful();

    $states = Schedule::orderBy('starts_on')->get()->mapWithKeys(fn (Schedule $schedule) => [$schedule->name => $schedule->state])->all();

    // A month with no name of its own takes its month's.
    expect($states)->toBe([
        'November 2026' => ScheduleState::Published,
        'January, 2027' => ScheduleState::Published,
        'February, 2027' => ScheduleState::Draft,
    ])->and(Schedule::where('name', 'February, 2027')->sole()->description)->toBeNull()
        ->and(Schedule::where('name', 'February, 2027')->sole()->ends_on->toDateString())->toBe('2027-02-28');
});

it('imports Shadow Shifts, which a Provisional Member training as a Visitor Guide can take', function () {
    $this->travelTo('2026-12-16 09:00:00');

    $guide = visitorGuide(10, 'Byron');
    // A Provisional Member of the DMV, a Trainee on the Visitor Guides roster.
    $trainee = visitorGuide(11, 'Hopper', ['Category' => 'Prov'], ['StatusID' => 4, 'Status' => 'Trainee']);
    // A Provisional Member who is not a Visitor Guide.
    LegacyFixture::member(['MemberID' => 12, 'First_Name' => 'Test', 'Last_Name' => 'Lovelace', 'Category' => 'Prov']);

    VisitorGuidesTables::schedule('202701');
    VisitorGuidesTables::seat('2027-01-05', '10:00:00', $guide);
    VisitorGuidesTables::seat('2027-01-05', '10:00:00', ['Type' => 'Shadow']);
    // Legacy's Shadow sign-up writes the Member alone, never the roster row.
    VisitorGuidesTables::seat('2027-01-05', '11:00:00', ['Type' => 'Shadow', 'MemberID' => $trainee['MemberID']]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(VISITOR_GUIDES_COMMITTEE), '2027-01-05'))->toBe([
        ['10:00-11:00', 'Desk', 1, ['Byron' => null]],
        ['10:00-11:00', 'Shadow', 1, []],
        ['11:00-12:00', 'Shadow', 1, ['Hopper' => null]],
    ]);

    $free = Shift::whereDoesntHave('signUps')->sole();
    $provisional = Member::where('last_name', 'Hopper')->sole();

    expect($provisional->category)->toBe(Category::Provisional)
        ->and($provisional->can('create', [SignUp::class, $free]))->toBeTrue()
        ->and(Member::where('last_name', 'Lovelace')->sole()->can('create', [SignUp::class, $free]))->toBeFalse();
});

it('gives a Member who holds two seats of one Shift one Sign-up, with their visitors added up', function () {
    $ada = visitorGuide(10, 'Byron');
    $grace = visitorGuide(11, 'Hopper');

    VisitorGuidesTables::schedule('202612');
    VisitorGuidesTables::seat('2026-12-10', '10:00:00', $ada + ['Visitors' => 25]);
    VisitorGuidesTables::seat('2026-12-10', '10:00:00', $ada + ['Visitors' => 30]);
    // Nobody typed a number on either row: still nothing recorded, not zero.
    VisitorGuidesTables::seat('2026-12-10', '11:00:00', $grace);
    VisitorGuidesTables::seat('2026-12-10', '11:00:00', $grace);
    // One row has a number.
    VisitorGuidesTables::seat('2026-12-10', '12:00:00', $grace + ['Visitors' => 0]);
    VisitorGuidesTables::seat('2026-12-10', '12:00:00', $grace);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(VISITOR_GUIDES_COMMITTEE), '2026-12-10'))->toBe([
        ['10:00-11:00', 'Desk', 2, ['Byron' => 55]],
        ['11:00-12:00', 'Desk', 2, ['Hopper' => null]],
        ['12:00-13:00', 'Desk', 2, ['Hopper' => 0]],
    ])->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean);
});

it('finds the holder through the roster row when the seat names no Member, and reports a holder Legacy has lost', function () {
    $ada = visitorGuide(10, 'Byron');

    VisitorGuidesTables::schedule('201410');
    // The oldest rows name the roster row only.
    VisitorGuidesTables::seat('2014-10-01', '10:00:00', ['VgID' => $ada['VgID'], 'MemberID' => 0, 'Count' => 2]);
    // A roster row that is gone, twice, and a Member who is gone.
    VisitorGuidesTables::seat('2014-10-01', '10:00:00', ['VgID' => 77, 'MemberID' => 0, 'Count' => 2]);
    VisitorGuidesTables::seat('2014-10-02', '10:00:00', ['VgID' => 77, 'MemberID' => 0, 'Count' => 2]);
    VisitorGuidesTables::seat('2014-10-02', '10:00:00', ['VgID' => 78, 'MemberID' => 99, 'Count' => 2]);

    $this->artisan('legacy:import')->assertFailed();

    $visitorGuides = ImportedSchedules::group(VISITOR_GUIDES_COMMITTEE);

    // The seats stay, free: the Shift ran with that many people.
    expect(ImportedSchedules::day($visitorGuides, '2014-10-01'))->toBe([['10:00-12:00', 'Desk', 2, ['Byron' => null]]])
        ->and(ImportedSchedules::day($visitorGuides, '2014-10-02'))->toBe([['10:00-12:00', 'Desk', 2, []]])
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Errors)
        ->and(ImportedSchedules::problems('error', 'sign_ups'))->toBe([
            '3 vgscheduledTours rows are held by someone Legacy no longer has (MemberID 99, VgID 77): imported as free seats.',
        ]);
});

it('reports the scheduling of a committee Legacy no longer has, and imports none of it', function () {
    LegacyFixture::table('Committee')->where('symbol', 'vg')->delete();

    VisitorGuidesTables::schedule('202612');
    VisitorGuidesTables::seat('2026-12-10', '10:00:00');

    $this->artisan('legacy:import')->assertFailed();

    expect(Schedule::count())->toBe(0)
        ->and(Shift::count())->toBe(0)
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Errors)
        ->and(ImportedSchedules::problems('error', 'schedules'))->toBe([
            'The committee "vg" was not imported, so its Schedules, Shifts and Sign-ups are not.',
        ]);
});

it('leaves out a seat row it cannot place on a Schedule, and says so unless the seat is free', function () {
    $ada = visitorGuide(10, 'Byron');

    VisitorGuidesTables::schedule('202612');
    VisitorGuidesTables::seat('2026-12-10', '10:00:00', $ada);

    // A Wayfinders event leaves free rows with no month behind. Legacy's schedule never shows
    // them, so they are nothing.
    VisitorGuidesTables::seat('2026-12-10', '10:00:00', ['YYYYMM' => '']);
    // Someone holds these two, and their month has no Schedule.
    $noMonth = VisitorGuidesTables::seat('2026-12-10', '11:00:00', ['YYYYMM' => ''] + $ada);
    $otherMonth = VisitorGuidesTables::seat('2026-11-10', '10:00:00', $ada);
    // No day, no time, and a day outside the month the row names.
    $noDate = VisitorGuidesTables::seat('2026-12-10', '12:00:00', ['Date' => null]);
    $noTime = VisitorGuidesTables::seat('2026-12-10', '12:00:00', ['Time' => null]);
    $outside = VisitorGuidesTables::seat('2027-01-02', '10:00:00', ['YYYYMM' => '202612']);

    $this->artisan('legacy:import')->assertFailed();

    expect(ImportedSchedules::day(ImportedSchedules::group(VISITOR_GUIDES_COMMITTEE), '2026-12-10'))->toBe([['10:00-11:00', 'Desk', 1, ['Byron' => null]]])
        ->and(Shift::count())->toBe(1)
        ->and(ImportedSchedules::problems('error', 'shifts'))->toBe([
            "2 vgscheduledTours rows that someone holds are on no Schedule (ID {$noMonth}, {$otherMonth}): not imported.",
        ])
        ->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
            "2 vgscheduledTours rows have no day or no time (ID {$noDate}, {$noTime}): not imported.",
            "1 vgscheduledTours row is on a day outside its Schedule (ID {$outside}): not imported.",
        ]);
});

it('takes a Shift\'s end from its length in hours, and warns about a seat with no length', function () {
    $ada = visitorGuide(10, 'Byron');
    $grace = visitorGuide(11, 'Hopper');

    VisitorGuidesTables::schedule('202508');
    VisitorGuidesTables::seat('2025-08-28', '10:00:00', $ada + ['Count' => 2]);
    VisitorGuidesTables::seat('2025-08-28', '12:00:00', $ada + ['Count' => 1.5]);
    // The same start and kind, another length: another Shift, as on Legacy's schedule.
    VisitorGuidesTables::seat('2025-08-28', '12:00:00', $grace + ['Count' => 1]);
    $noLength = VisitorGuidesTables::seat('2025-08-28', '14:00:00', $grace + ['Count' => 0, 'Visitors' => 83]);

    $this->artisan('legacy:import')->assertSuccessful();

    // August is daylight time: 10:00 at the museum is 14:00 UTC.
    expect(ImportedSchedules::day(ImportedSchedules::group(VISITOR_GUIDES_COMMITTEE), '2025-08-28'))->toBe([
        ['10:00-12:00', 'Desk', 1, ['Byron' => null]],
        ['12:00-13:00', 'Desk', 1, ['Hopper' => null]],
        ['12:00-13:30', 'Desk', 1, ['Byron' => null]],
        ['14:00-14:00', 'Desk', 1, ['Hopper' => 83]],
    ])->and(Shift::orderBy('starts_at')->first()->starts_at->toDateTimeString())->toBe('2025-08-28 14:00:00')
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
            "1 vgscheduledTours row has no length (ID {$noLength}): imported with the end at the start.",
        ]);
});

it('takes the shift kinds from vgShiftTypes, and imports a seat of a kind the list lacks with no kind', function () {
    LegacyFixture::table('vgShiftTypes')->where('Shift', 'Rotunda')->update(['Active' => 0]);

    VisitorGuidesTables::schedule('202612');
    // Legacy matches the text without regard to case.
    VisitorGuidesTables::seat('2026-12-10', '10:00:00', ['Type' => 'desk']);
    VisitorGuidesTables::seat('2026-12-10', '11:00:00', ['Type' => 'Greeter']);
    VisitorGuidesTables::seat('2026-12-10', '12:00:00', ['Type' => 'Greeter']);

    $this->artisan('legacy:import')->assertSuccessful();

    $visitorGuides = ImportedSchedules::group(VISITOR_GUIDES_COMMITTEE);

    // The row with no name is not a kind.
    expect($visitorGuides->shiftKinds()->orderBy('sort_order')->pluck('active', 'name')->all())->toBe([
        'Desk' => true, 'Chen Court Bar' => true, 'Rotunda' => false, 'Shadow' => true, 'Wayfinding' => true,
    ])->and(ImportedSchedules::day($visitorGuides, '2026-12-10'))->toBe([
        ['10:00-11:00', 'Desk', 1, []],
        ['11:00-12:00', null, 1, []],
        ['12:00-13:00', null, 1, []],
    ])->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
        '2 vgscheduledTours rows have the shift kind "Greeter", which Legacy\'s list of kinds does not have: imported with no kind.',
    ]);

    // A kind renamed in Legacy is the same kind in v2, and keeps what v2 set on it.
    $visitorGuides->shiftKinds()->where('name', 'Desk')->update(['alert_when_empty' => true]);
    LegacyFixture::table('vgShiftTypes')->where('Shift', 'Desk')->update(['Shift' => 'Front desk']);
    LegacyFixture::table('vgscheduledTours')->where('Type', 'desk')->update(['Type' => 'Front desk']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect($visitorGuides->shiftKinds()->where('name', 'Front desk')->sole()->alert_when_empty)->toBeTrue()
        ->and(ImportedSchedules::day($visitorGuides, '2026-12-10')[0])->toBe(['10:00-11:00', 'Front desk', 1, []])
        ->and(ImportedSchedules::counts()['shift_kinds'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 0, 'unchanged' => 4])
        ->and(ImportedSchedules::counts()['shifts'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3]);
});

it('follows the next day\'s changes in Legacy, and keeps what v2 wrote on a Sign-up', function () {
    $ada = visitorGuide(10, 'Byron');
    $grace = visitorGuide(11, 'Hopper');

    VisitorGuidesTables::schedule('202612');
    $adaAtTen = VisitorGuidesTables::seat('2026-12-10', '10:00:00', $ada);
    $graceAtTen = VisitorGuidesTables::seat('2026-12-10', '10:00:00', $grace);
    $freeAtTen = VisitorGuidesTables::seat('2026-12-10', '10:00:00');
    $atEleven = VisitorGuidesTables::seat('2026-12-10', '11:00:00', $grace);

    $this->artisan('legacy:import')->assertSuccessful();

    // v2's own columns on Ada's Sign-up.
    $signUp = SignUp::whereRelation('member', 'last_name', 'Byron')->sole();
    $signUp->forceFill(['comment' => 'A school group asked about the dinosaurs.', 'last_edited_at' => '2026-12-10 21:00:00'])->save();

    // Overnight: Ada signs out with her visitors, Grace drops 10:00, the free
    // seat is removed, and the 11:00 Shift is deleted.
    LegacyFixture::table('vgscheduledTours')->where('ID', $adaAtTen)->update(['Visitors' => 31, 'Confirmed' => 1]);
    LegacyFixture::table('vgscheduledTours')->where('ID', $graceAtTen)->update(['VgID' => 0, 'MemberID' => 0]);
    LegacyFixture::table('vgscheduledTours')->where('ID', $freeAtTen)->delete();
    LegacyFixture::table('vgscheduledTours')->where('ID', $atEleven)->delete();

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(VISITOR_GUIDES_COMMITTEE), '2026-12-10'))->toBe([
        ['10:00-11:00', 'Desk', 2, ['Byron' => 31]],
    ])->and($signUp->fresh()->comment)->toBe('A school group asked about the dinosaurs.')
        ->and($signUp->fresh()->last_edited_at->toDateTimeString())->toBe('2026-12-10 21:00:00')
        ->and(ImportedSchedules::counts())->toBe([
            'shift_kinds' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 5],
            'schedules' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1],
            'shifts' => ['inserted' => 0, 'updated' => 1, 'deleted' => 1, 'unchanged' => 0],
            'sign_ups' => ['inserted' => 0, 'updated' => 1, 'deleted' => 2, 'unchanged' => 0],
        ]);
});

it('deletes scheduling made in v2, and takes over a Sign-up v2 made that Legacy now has too', function () {
    $ada = visitorGuide(10, 'Byron');
    $grace = visitorGuide(11, 'Hopper');

    VisitorGuidesTables::schedule('202612');
    VisitorGuidesTables::seat('2026-12-10', '10:00:00', $ada);
    $free = VisitorGuidesTables::seat('2026-12-10', '10:00:00');

    $this->artisan('legacy:import')->assertSuccessful();

    // In Beta, Grace takes the free seat and writes a comment; a Scheduler adds a Shift of
    // their own, on a Schedule of their own, of a kind of their own, and seats Ada on it.
    $visitorGuides = ImportedSchedules::group(VISITOR_GUIDES_COMMITTEE);
    $imported = Shift::sole();
    $taken = SignUp::factory()->for($imported)->for(Member::where('last_name', 'Hopper')->sole())->create(['comment' => 'Mine.']);
    $own = Shift::factory()
        ->for(Schedule::factory()->for($visitorGuides)->create(['name' => 'Made in v2']))
        ->for(ShiftKind::factory()->for($visitorGuides)->create(['name' => 'Made in v2']), 'kind')
        ->create();
    SignUp::factory()->for($own)->for(Member::where('last_name', 'Byron')->sole())->create();

    // The same night Grace takes the same seat in Legacy.
    LegacyFixture::table('vgscheduledTours')->where('ID', $free)->update($grace);

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(ImportedSchedules::day($visitorGuides, '2026-12-10'))->toBe([['10:00-11:00', 'Desk', 2, ['Byron' => null, 'Hopper' => null]]])
        ->and($taken->fresh()->comment)->toBe('Mine.')
        ->and(Schedule::pluck('name')->all())->toBe(['December, 2026'])
        ->and($visitorGuides->shiftKinds()->where('name', 'Made in v2')->exists())->toBeFalse()
        ->and(ImportedSchedules::counts())->toBe([
            'shift_kinds' => ['inserted' => 0, 'updated' => 0, 'deleted' => 1, 'unchanged' => 5],
            'schedules' => ['inserted' => 0, 'updated' => 0, 'deleted' => 1, 'unchanged' => 1],
            'shifts' => ['inserted' => 0, 'updated' => 0, 'deleted' => 1, 'unchanged' => 1],
            'sign_ups' => ['inserted' => 0, 'updated' => 0, 'deleted' => 1, 'unchanged' => 2],
        ]);

    // And the night after, nothing changes.
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::counts()['sign_ups'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2]);
});

it('leaves out a vgSchedules row that names no month, or a month an earlier row has', function () {
    $december = VisitorGuidesTables::schedule('202612');
    $again = VisitorGuidesTables::schedule('202612', ['MONTH_YEAR' => 'December again']);
    $noMonth = VisitorGuidesTables::schedule('202613');
    VisitorGuidesTables::seat('2026-12-10', '10:00:00');

    $this->artisan('legacy:import')->assertSuccessful();

    // Legacy reads the first row of a month, so the seats are that row's.
    expect(Schedule::sole()->name)->toBe('December, 2026')
        ->and(Shift::sole()->schedule_id)->toBe(Schedule::sole()->id)
        ->and($december)->toBeLessThan($again)
        ->and(ImportedSchedules::problems('warning', 'schedules'))->toBe([
            "vgSchedules row {$again} is a second row for 202612: not imported.",
            "vgSchedules row {$noMonth} names no month (\"202613\"): not imported.",
        ]);
});
