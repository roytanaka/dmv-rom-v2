<?php

use App\Enums\LegacyImportStatus;
use App\Enums\ScheduleState;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\Group;
use App\Models\Qualification;
use App\Models\Schedule;
use App\Models\ShiftKind;
use App\Models\SignUp;
use App\Models\Tour;
use App\Support\Scheduling\GroupTourSchedule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\LegacyFixture;
use Tests\Fixtures\Scheduling\BookingsTables;
use Tests\Fixtures\Scheduling\DocentsTables;
use Tests\Fixtures\Scheduling\GdrTables;
use Tests\Fixtures\Scheduling\ImportedSchedules;

/*
 * Docents' and GDR's Tours, tour qualifications and Bookings in the nightly Legacy import (spec
 * #1114, #1135, ADR-0032, ADR-0033), tested through `legacy:import` on the fixture Legacy schema.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
});

/**
 * Seed a Legacy Member on a committee's roster (`docent`, `gdr`) and return the roster row's
 * ID, which is how Tours, qualifications and group tours name the person.
 */
function tourGiver(string $symbol, int $memberId, string $lastName, array $roster = []): int
{
    LegacyFixture::member(['MemberID' => $memberId, 'First_Name' => 'Test', 'Last_Name' => $lastName]);

    return LegacyFixture::roster($symbol, $roster + ['MemberID' => $memberId]);
}

/**
 * A Group's Tours as `name => [active, open to all]`, by name.
 *
 * @return array<string, array{bool, bool}>
 */
function toursOf(Group $group): array
{
    return $group->tours()->orderBy('name')->get()
        ->mapWithKeys(fn (Tour $tour) => [$tour->name => [$tour->active, $tour->open_to_all]])
        ->all();
}

it('imports each Group\'s Tours and booking types, and turns bookings and vetting on', function () {
    BookingsTables::tour('docent', 'Museum Highlights', ['ID' => 1]);
    BookingsTables::tour('docent', 'Family Museum', ['ID' => 2]);
    BookingsTables::tour('docent', 'Custom (Group)', ['ID' => 33]);
    BookingsTables::tour('docent', 'Family Museum-ROMCAP', ['ID' => 35]);
    BookingsTables::tour('docent', 'Dinosaurs', ['ID' => 26]);
    BookingsTables::tour('docent', 'Costume and Culture', ['ID' => 4, 'Active' => 0]);
    BookingsTables::tour('docent', ' Climate History, Climate Hope', ['ID' => 113]);
    BookingsTables::tour('gdr', 'Les trésors du musée', ['ID' => 1]);
    BookingsTables::tour('gdr', 'Custom (Group)', ['ID' => 33]);
    // Legacy holds names that only differ by an accent, which v2 compares as one.
    BookingsTables::tour('gdr', 'Mythes et legendes', ['ID' => 54, 'Active' => 0]);
    BookingsTables::tour('gdr', 'Mythes et Légendes', ['ID' => 49]);
    BookingsTables::seedTypes('docent');
    BookingsTables::seedTypes('gdr');

    $this->artisan('legacy:import')->assertSuccessful();

    $docents = ImportedSchedules::group(2);
    $gdr = ImportedSchedules::group(4);

    // The tours Legacy lets anyone give are open to all.
    expect(toursOf($docents))->toBe([
        'Climate History, Climate Hope' => [true, false],
        'Costume and Culture' => [false, false],
        'Custom (Group)' => [true, true],
        'Dinosaurs' => [true, false],
        'Family Museum' => [true, true],
        'Family Museum-ROMCAP' => [true, true],
        'Museum Highlights' => [true, true],
    ])->and(toursOf($gdr))->toBe([
        'Custom (Group)' => [true, true],
        'Les trésors du musée' => [true, true],
        'Mythes et Légendes' => [true, false],
        'Mythes et legendes (54)' => [false, false],
    ])->and($docents->bookingTypes()->ordered()->get()->map(fn (BookingType $type) => [$type->name, $type->rate_per_visitor, $type->rate_per_docent_hour])->all())->toBe([
        ['Tour Paid', '5.00', '0.00'],
        ['Tour Free', '0.00', '0.00'],
        ['Tour Internal', '0.00', '0.00'],
        ['Spot Paid', '0.00', '25.00'],
        ['Spot Free', '0.00', '0.00'],
    ])->and($gdr->bookingTypes()->ordered()->pluck('name')->all())->toBe(['Tour Paid', 'Tour Libre', 'Tour Internal', 'Spot Paid', 'Spot Libre'])
        ->and([$docents->has_bookings, $docents->has_vetting, $gdr->has_bookings, $gdr->has_vetting])->toBe([true, true, true, true])
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::run()->counts['tours'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 11])
        ->and(ImportedSchedules::run()->counts['booking_types'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 10]);
});

it('imports tour qualifications, folding a repeated pair, and warns about rows naming what Legacy lost', function () {
    $ada = tourGiver('docent', 10, 'Byron');
    $guide = tourGiver('gdr', 11, 'Hopper');
    $dinosaurs = BookingsTables::tour('docent', 'Dinosaurs');
    $costume = BookingsTables::tour('docent', 'Costume and Culture', ['Active' => 0]);
    $tresors = BookingsTables::tour('gdr', 'Les trésors du musée');

    BookingsTables::qualification('docent', $ada, $dinosaurs, ['LastVetDate' => '2025-03-04']);
    BookingsTables::qualification('docent', $ada, $costume, ['Active' => 0, 'LastVetDate' => '2012-01-10']);
    // GDR holds the same pair twice: the active one and the latest date win.
    BookingsTables::qualification('gdr', $guide, $tresors, ['Active' => 0, 'LastVetDate' => '2015-06-01']);
    BookingsTables::qualification('gdr', $guide, $tresors, ['Active' => 1, 'LastVetDate' => '2019-09-12']);
    // A Tour and a roster row Legacy deleted.
    BookingsTables::qualification('docent', $ada, 99);
    BookingsTables::qualification('docent', 77, $dinosaurs);

    $this->artisan('legacy:import')->assertSuccessful();

    $held = Qualification::with(['tour', 'membership.member'])->get()
        ->map(fn (Qualification $q) => [$q->membership->member->last_name, $q->tour->name, $q->active, $q->last_vet_date->toDateString()])
        ->sortBy(fn (array $row) => $row[1])->values()->all();

    expect($held)->toBe([
        ['Byron', 'Costume and Culture', false, '2012-01-10'],
        ['Byron', 'Dinosaurs', true, '2025-03-04'],
        ['Hopper', 'Les trésors du musée', true, '2019-09-12'],
    ])->and(ImportedSchedules::problems('warning', 'qualifications'))->toBe([
        '1 docentToTour row names a Tour Legacy no longer has (TourID 99): not imported.',
        '1 docentToTour row names someone Legacy no longer has on the roster (DocentID 77): not imported.',
    ]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::run()->counts['qualifications'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3]);
});

it('imports a month of Docents Bookings, each with its Shift and its docents\' Sign-ups', function () {
    $ada = tourGiver('docent', 10, 'Byron');
    $grace = tourGiver('docent', 11, 'Hopper');
    $dinosaurs = BookingsTables::tour('docent', 'Dinosaurs');
    $highlights = BookingsTables::tour('docent', 'Museum Highlights');
    BookingsTables::seedTypes('docent');
    DocentsTables::schedule('202612', ['status' => 'final']);
    DocentsTables::schedule('202612', ['status' => 'group', 'notes' => '']);

    // A Spot Paid booking for two docents: Legacy's Earned (two docent-shifts at 25) is not what
    // v2 works out for an hour and a half, so it stands as a correction.
    $spot = BookingsTables::booking('docent', '2026-12-10', $dinosaurs, [
        'GroupTourTypeID' => 4, 'Start_Time' => '10:00:00', 'End_Time' => '11:30:00', 'Required' => 2,
        'Visitors' => 40, 'Earned' => 50, 'Client_Name' => ' Tauck Tours ', 'GroupLeader' => 'Ms. Lee',
        'OrderNumber' => 'A-1234', 'OrderDate' => 'November 3, 2026', 'Comments' => 'Meet at the Weston entrance.',
    ]);
    BookingsTables::give('docent', $spot, $ada);
    BookingsTables::give('docent', $spot, $grace);
    // A Tour Paid booking at the same time, nobody on it yet: Legacy's Earned is v2's.
    $school = BookingsTables::booking('docent', '2026-12-10', $highlights, ['Visitors' => 30, 'Earned' => 150, 'Required' => 3]);

    $this->artisan('legacy:import')->assertSuccessful();

    $docents = ImportedSchedules::group(2);
    $kind = ShiftKind::where('group_id', $docents->id)->where('name', 'Group Tour')->sole();

    expect(ImportedSchedules::day($docents, '2026-12-10'))->toBe([
        ['10:00-11:00', 'Group Tour', 3, []],
        ['10:00-11:30', 'Group Tour', 2, ['Byron' => null, 'Hopper' => null]],
    ])->and($docents->fresh()->group_tour_shift_kind_id)->toBe($kind->id);

    $schedule = Schedule::whereNotNull('group_tour_month')->sole();
    expect($schedule->group_id)->toBe($docents->id)
        ->and($schedule->name)->toBe(GroupTourSchedule::nameFor($docents, CarbonImmutable::parse('2026-12-01'), 'en'))
        ->and($schedule->group_tour_month)->toBe('2026-12-01')
        ->and($schedule->state)->toBe(ScheduleState::Published);

    $booking = Booking::with(['shift', 'tour', 'bookingType'])->where('client', 'Tauck Tours')->sole();
    expect($booking->shift->schedule_id)->toBe($schedule->id)
        ->and($booking->tour->name)->toBe('Dinosaurs')
        ->and($booking->bookingType->name)->toBe('Spot Paid')
        ->and($booking->visitors)->toBe(40)
        ->and($booking->leader)->toBe('Ms. Lee')
        ->and($booking->order_number)->toBe('A-1234')
        ->and($booking->order_date->toDateString())->toBe('2026-11-03')
        ->and($booking->comments)->toBe('Meet at the Weston entrance.')
        ->and($booking->earned())->toBe('50.00')
        ->and($booking->isEarnedCorrected())->toBeTrue()
        // A docent on a Booking gives its Tour.
        ->and(SignUp::where('shift_id', $booking->shift_id)->pluck('tour_id')->unique()->all())->toBe([$booking->tour_id]);

    $plain = Booking::where('client', 'Bloor Collegiate')->sole();
    expect($plain->earned())->toBe('150.00')
        ->and($plain->isEarnedCorrected())->toBeFalse()
        ->and($plain->order_date)->toBeNull()
        ->and($plain->leader)->toBeNull()
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();

    $counts = ImportedSchedules::run()->counts;
    expect($counts['bookings'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2])
        ->and(ImportedSchedules::counts())->toBe([
            'shift_kinds' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1],
            'schedules' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2],
            'shifts' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2],
            'sign_ups' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2],
        ]);

    // Overnight the school's booking moves to 14:00 and Grace takes it; the Spot is cancelled.
    LegacyFixture::table('docentgroupTours')->where('ID', $school)->update(['Start_Time' => '14:00:00', 'End_Time' => '15:00:00']);
    LegacyFixture::table('docentgroupTours')->where('ID', $spot)->delete();
    LegacyFixture::table('docentgroupToDocent')->where('GroupTourID', $spot)->delete();
    BookingsTables::give('docent', $school, $grace);

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(ImportedSchedules::day($docents, '2026-12-10'))->toBe([
        ['14:00-15:00', 'Group Tour', 3, ['Hopper' => null]],
    ])->and(Booking::sole()->client)->toBe('Bloor Collegiate');
});

it('imports GDR Bookings in a French group-tour month, reading the order dates Legacy typed', function () {
    $guide = tourGiver('gdr', 10, 'Byron');
    $tresors = BookingsTables::tour('gdr', 'Les trésors du musée');
    BookingsTables::seedTypes('gdr');
    GdrTables::schedule('202612', ['status' => 'group']);

    $one = BookingsTables::booking('gdr', '2026-12-05', $tresors, ['OrderDate' => 'Friday, March 1', 'Earned' => 0, 'Visitors' => 0]);
    BookingsTables::give('gdr', $one, $guide);
    $two = BookingsTables::booking('gdr', '2026-12-12', $tresors, ['OrderDate' => 'N/A', 'Earned' => 0, 'Visitors' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    $gdr = ImportedSchedules::group(4);

    expect(Schedule::sole()->name)->toBe(GroupTourSchedule::nameFor($gdr, CarbonImmutable::parse('2026-12-01'), 'fr'))
        ->and(ImportedSchedules::day($gdr, '2026-12-05'))->toBe([['10:00-11:00', 'Visite de groupe', 1, ['Byron' => null]]])
        // No year: the last such day on or before the tour.
        ->and(Booking::whereRelation('shift.signUps', 'member_id', '>', 0)->sole()->order_date->toDateString())->toBe('2026-03-01')
        ->and(ImportedSchedules::problems('warning', 'bookings'))->toBe([
            "1 gdrgroupTours row has an order date that is not a date (ID {$two}): imported with none.",
        ]);
});

it('gives daily Sign-ups their Tour, and maps each tour slot to its Tours', function () {
    $ada = tourGiver('docent', 10, 'Byron');
    $guide = tourGiver('gdr', 11, 'Hopper');
    DocentsTables::seedSignupTours();
    GdrTables::seedSignupTours();
    $dinosaurs = BookingsTables::tour('docent', 'Dinosaurs');
    $highlights = BookingsTables::tour('docent', 'Museum Highlights');
    $canada = BookingsTables::tour('gdr', 'Le Canada au musée');
    BookingsTables::slotTour('docent', 1, $dinosaurs);
    BookingsTables::slotTour('docent', 2, $highlights);
    BookingsTables::slotTour('gdr', 1, $canada);
    // A slot that maps to a Tour Legacy deleted.
    BookingsTables::slotTour('gdr', 1, 99);

    DocentsTables::schedule('202612');
    DocentsTables::tour('2026-12-10', '13:30:00', ['DocentID' => $ada, 'SignupTourID' => 1, 'TourID' => $dinosaurs]);
    GdrTables::schedule('202612');
    GdrTables::seat('2026-12-10', '14:00:00', ['GDRID' => $guide, 'SignupTourID' => 1, 'TourID' => $canada]);

    $this->artisan('legacy:import')->assertSuccessful();

    $mapped = DB::table('shift_kind_tour')
        ->join('shift_kinds', 'shift_kinds.id', '=', 'shift_kind_tour.shift_kind_id')
        ->join('tours', 'tours.id', '=', 'shift_kind_tour.tour_id')
        ->orderBy('tours.name')
        ->get(['shift_kinds.name as kind', 'tours.name as tour'])->pluck('kind', 'tour')
        ->all();

    expect(SignUp::whereRelation('member', 'last_name', 'Byron')->sole()->tour->name)->toBe('Dinosaurs')
        ->and(SignUp::whereRelation('member', 'last_name', 'Hopper')->sole()->tour->name)->toBe('Le Canada au musée')
        ->and($mapped)->toBe([
            'Dinosaurs' => 'Gallery/Theme >',
            'Le Canada au musée' => 'Le choix du guide',
            'Museum Highlights' => 'Museum Highlights',
        ]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::run()->counts['shift_kind_tour'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3]);
});

it('reads an end before the start on a 12-hour clock, and reports what it cannot import', function () {
    $ada = tourGiver('docent', 10, 'Byron');
    $grace = tourGiver('docent', 11, 'Hopper');
    $dinosaurs = BookingsTables::tour('docent', 'Dinosaurs');
    BookingsTables::seedTypes('docent');
    DocentsTables::schedule('202612', ['status' => 'group']);

    // Legacy shows "9:30-10:30": an evening tour.
    $evening = BookingsTables::booking('docent', '2026-12-10', $dinosaurs, ['Start_Time' => '21:30:00', 'End_Time' => '10:30:00']);
    // More docents on it than it asked for, one of them a roster row that is gone.
    BookingsTables::give('docent', $evening, $ada);
    BookingsTables::give('docent', $evening, $grace);
    BookingsTables::give('docent', $evening, 77);
    // A Tour Legacy deleted.
    $lost = BookingsTables::booking('docent', '2026-12-11', 91);
    // A month with no group-tour row.
    $orphan = BookingsTables::booking('docent', '2027-01-08', $dinosaurs);
    BookingsTables::give('docent', $orphan, $ada);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(2), '2026-12-10'))->toBe([
        ['21:30-22:30', 'Group Tour', 3, ['Byron' => null, 'Hopper' => null]],
    ])->and(Booking::count())->toBe(1)
        ->and(ImportedSchedules::problems('warning', 'sign_ups'))->toBe([
            '1 docentgroupToDocent row is held by someone Legacy no longer has (DocentID 77): imported as free seats.',
        ])
        ->and(ImportedSchedules::problems('warning', 'bookings'))->toBe([
            "1 docentgroupTours row names a Tour Legacy no longer has (ID {$lost}): not imported.",
            "1 docentgroupTours row is in a month with no group-tour row in docentSchedules (ID {$orphan}): not imported.",
        ]);
});

it('takes over the group-tour Schedule and shift kind a Booker made in v2', function () {
    $dinosaurs = BookingsTables::tour('docent', 'Dinosaurs');
    BookingsTables::seedTypes('docent');

    $this->artisan('legacy:import')->assertSuccessful();

    $docents = ImportedSchedules::group(2);
    $kind = ShiftKind::create(['group_id' => $docents->id, 'name' => 'Visites', 'active' => true, 'sort_order' => 9]);
    $docents->forceFill(['group_tour_shift_kind_id' => $kind->id])->save();
    $made = GroupTourSchedule::for($docents, CarbonImmutable::parse('2027-01-15 12:00', config('app.org_timezone')));

    DocentsTables::schedule('202701', ['status' => 'group']);
    BookingsTables::booking('docent', '2027-01-08', $dinosaurs);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Schedule::sole()->id)->toBe($made->id)
        ->and(ShiftKind::sole()->id)->toBe($kind->id)
        ->and(Booking::sole()->shift->shift_kind_id)->toBe($kind->id);
});
