<?php

use App\Enums\LegacyImportStatus;
use App\Enums\ScheduleState;
use App\Models\Group;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\SignUp;
use Tests\Fixtures\LegacyFixture;
use Tests\Fixtures\Scheduling\ImportedSchedules;
use Tests\Fixtures\Scheduling\VisitorGuidesTables;
use Tests\Fixtures\Scheduling\WayfindersTables;

/*
 * Visitor Wayfinders' scheduling in the nightly Legacy import (spec #1114, #1133), tested
 * through `legacy:import` on the fixture Legacy schema. A Wayfinders event (`specialEvents`) is a
 * Schedule, its activities (`specialActivities`) the shift kinds, and the `specialSchedule` seat
 * rows fold into Shifts, one per role and time, offered to whom the role's `Eligible` says.
 */

/** Visitor Wayfinders' `Committee.ID` in the fixture org, as in Legacy. */
const WAYFINDERS_COMMITTEE = 8;

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
    WayfindersTables::seedActivities();
});

/** Seed a Legacy Member on the Wayfinders roster and return their MemberID. */
function wayfinder(int $memberId, string $lastName): int
{
    LegacyFixture::member(['MemberID' => $memberId, 'First_Name' => 'Test', 'Last_Name' => $lastName]);
    LegacyFixture::roster('special', ['MemberID' => $memberId]);

    return $memberId;
}

/**
 * The audience of each Shift that day, in the order {@see ImportedSchedules::day()} lists them,
 * with the Legacy symbols of the chosen Groups.
 *
 * @return list<array{string, list<string>}>
 */
function wayfindersAudiences(string $date): array
{
    $zone = config('app.org_timezone');

    return Shift::query()->with(['kind', 'audienceGroups'])->get()
        ->filter(fn (Shift $shift) => $shift->starts_at->setTimezone($zone)->toDateString() === $date)
        ->sortBy(fn (Shift $shift) => [$shift->starts_at->toDateTimeString(), $shift->kind?->name, $shift->ends_at->toDateTimeString()])
        ->map(fn (Shift $shift) => [$shift->audience->value, $shift->audienceGroups->pluck('slug')->sort()->values()->all()])
        ->values()
        ->all();
}

it('imports a day of an event, one Shift per role and time, and a run straight after changes nothing', function () {
    $ada = wayfinder(10, 'Byron');
    $grace = wayfinder(11, 'Hopper');

    $event = WayfindersTables::event('Wayfinding - December 2026', '2026-12-01', '2026-12-25', ['comments' => 'Wear your lanyard.']);
    $desk = WayfindersTables::role($event, 114);
    $levelOne = WayfindersTables::role($event, 58, ['Eligible' => WAYFINDERS_COMMITTEE]);

    WayfindersTables::seat($desk, '2026-12-10', '10:00:00', '11:00:00', ['MemberID' => $ada, 'Visitors' => 25]);
    WayfindersTables::seat($desk, '2026-12-10', '10:00:00', '11:00:00');
    WayfindersTables::seat($levelOne, '2026-12-10', '10:00:00', '11:00:00', ['MemberID' => $grace]);
    WayfindersTables::seat($levelOne, '2026-12-10', '10:00:00', '11:00:00', ['MemberID' => $ada]);
    WayfindersTables::seat($desk, '2026-12-10', '11:00:00', '12:30:00', ['MemberID' => $grace]);
    WayfindersTables::seat($desk, '2026-12-11', '10:00:00', '11:00:00');

    $this->artisan('legacy:import')->assertSuccessful();

    $wayfinders = ImportedSchedules::group(WAYFINDERS_COMMITTEE);

    // No visitors written is nothing recorded: Legacy's column cannot hold "none".
    expect(ImportedSchedules::day($wayfinders, '2026-12-10'))->toBe([
        ['10:00-11:00', 'LEVEL 1 WAYFINDING', 2, ['Byron' => null, 'Hopper' => null]],
        ['10:00-11:00', 'MAIN INFO DESK', 2, ['Byron' => 25]],
        ['11:00-12:30', 'MAIN INFO DESK', 1, ['Hopper' => null]],
    ])->and(wayfindersAudiences('2026-12-10'))->toBe([
        ['group', []],
        ['open', []],
        ['open', []],
    ]);

    $schedule = Schedule::sole();
    expect($schedule->group_id)->toBe($wayfinders->id)
        ->and($schedule->name)->toBe('Wayfinding - December 2026')
        ->and($schedule->starts_on->toDateString())->toBe('2026-12-01')
        ->and($schedule->ends_on->toDateString())->toBe('2026-12-25')
        ->and($schedule->state)->toBe(ScheduleState::Published)
        ->and($schedule->description)->toBe('Wear your lanyard.')
        ->and($wayfinders->shiftKinds()->orderBy('sort_order')->pluck('active', 'name')->all())->toBe([
            'Digital WAYFINDING' => false, 'LEVEL 1 WAYFINDING' => true, 'LEVEL 2 WAYFINDING' => true, 'MAIN INFO DESK' => true,
        ])
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean)
        ->and(ImportedSchedules::counts())->toBe([
            'shift_kinds' => ['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'schedules' => ['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'shifts' => ['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
            'sign_ups' => ['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0],
        ]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::counts())->toBe([
        'shift_kinds' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4],
        'schedules' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1],
        'shifts' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4],
        'sign_ups' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4],
    ]);
});

it('imports a seat Legacy staples to a Visitor Guides seat once, as the Visitor Guides seat', function () {
    $ada = wayfinder(10, 'Byron');
    $grace = wayfinder(11, 'Hopper');
    LegacyFixture::roster('vg', ['MemberID' => $ada]);

    VisitorGuidesTables::seedShiftTypes();
    VisitorGuidesTables::schedule('202612');
    $event = WayfindersTables::event('Wayfinding - December 2026', '2026-12-01', '2026-12-25');
    $desk = WayfindersTables::role($event, 114);

    // Ada took the stapled seat through Visitor Guides: Legacy wrote her on its half only.
    $vgSeat = VisitorGuidesTables::seat('2026-12-10', '10:00:00', ['MemberID' => $ada]);
    $stapled = WayfindersTables::seat($desk, '2026-12-10', '10:00:00', '11:00:00', ['VGScheduleID' => $vgSeat]);
    LegacyFixture::table('vgscheduledTours')->where('ID', $vgSeat)->update(['SPScheduleID' => $stapled]);
    WayfindersTables::seat($desk, '2026-12-10', '10:00:00', '11:00:00', ['MemberID' => $grace]);
    // Visitor Guides deleted its half of this one: the seat is Wayfinders' alone.
    WayfindersTables::seat($desk, '2026-12-10', '12:00:00', '13:00:00', ['MemberID' => $grace, 'VGScheduleID' => 999]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(WAYFINDERS_COMMITTEE), '2026-12-10'))->toBe([
        ['10:00-11:00', 'MAIN INFO DESK', 1, ['Hopper' => null]],
        ['12:00-13:00', 'MAIN INFO DESK', 1, ['Hopper' => null]],
    ])->and(ImportedSchedules::day(ImportedSchedules::group(6), '2026-12-10'))->toBe([
        ['10:00-11:00', 'Desk', 1, ['Byron' => null]],
    ])->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
        '1 specialSchedule row is a Visitor Guides seat too (VGScheduleID): imported once, as the Visitor Guides Shift.',
    ]);
});

it('offers a stapled Visitor Guides seat to whom its Wayfinders role says, so a Wayfinder can take it', function () {
    $this->travelTo('2026-12-16 09:00:00');

    // Ada is a Wayfinder only, Grace a Visitor Guide only.
    $ada = wayfinder(10, 'Byron');
    LegacyFixture::member(['MemberID' => 11, 'First_Name' => 'Test', 'Last_Name' => 'Hopper']);
    LegacyFixture::roster('vg', ['MemberID' => 11]);

    VisitorGuidesTables::seedShiftTypes();
    VisitorGuidesTables::schedule('202701');
    $event = WayfindersTables::event('PLAN YOUR VISIT DESK - January 2027', '2027-01-01', '2027-01-31');
    $roles = [
        '10:00:00' => WayfindersTables::role($event, 114),
        '11:00:00' => WayfindersTables::role($event, 114, ['Eligible' => WAYFINDERS_COMMITTEE]),
        '12:00:00' => WayfindersTables::role($event, 114, ['Eligible' => 99]),
        // A committee v2 does not have.
        '13:00:00' => WayfindersTables::role($event, 114, ['Eligible' => 555]),
    ];

    // A plain Visitor Guides desk seat Grace holds, beside the stapled seat for Everyone.
    VisitorGuidesTables::seat('2027-01-05', '10:00:00', ['MemberID' => 11]);

    foreach ($roles as $time => $role) {
        $vgSeat = VisitorGuidesTables::seat('2027-01-05', $time);
        $twin = WayfindersTables::seat($role, '2027-01-05', $time, substr($time, 0, 2) + 1 .':00:00', ['VGScheduleID' => $vgSeat]);
        LegacyFixture::table('vgscheduledTours')->where('ID', $vgSeat)->update(['SPScheduleID' => $twin]);
    }

    $this->artisan('legacy:import')->assertSuccessful();

    $visitorGuides = ImportedSchedules::group(6);

    // Still Visitor Guides seats; the stapled one at 10:00 is a Shift of its own, as it is
    // offered to more people than the seat beside it.
    expect(ImportedSchedules::day($visitorGuides, '2027-01-05'))->toBe([
        ['10:00-11:00', 'Desk', 1, ['Hopper' => null]],
        ['10:00-11:00', 'Desk', 1, []],
        ['11:00-12:00', 'Desk', 1, []],
        ['12:00-13:00', 'Desk', 1, []],
        ['13:00-14:00', 'Desk', 1, []],
    ])->and(wayfindersAudiences('2027-01-05'))->toBe([
        ['group', []],
        ['open', []],
        // Wayfinders only, in Legacy: and Visitor Guides, whose seat it is.
        ['chosen', ['visitor-guides', 'visitor-wayfinders']],
        ['chosen', ['docents', 'gallery-interpreters', 'guides-du-rom', 'romforyou', 'visitor-guides', 'visitor-wayfinders']],
        ['group', []],
    ])->and($visitorGuides->chosen_audiences)->toBeTrue()
        ->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
            '1 vgscheduledTours row is a Wayfinders seat too, offered to a committee or sub-committee v2 does not have (Eligible 555): offered to Visitor Guides only.',
            '4 specialSchedule rows are Visitor Guides seats too (VGScheduleID): imported once, as the Visitor Guides Shift.',
        ]);

    // One at a time, as the Sign-up button asks.
    $shifts = Shift::whereDoesntHave('signUps')->orderBy('starts_at')->pluck('id')->map(fn (int $id) => Shift::find($id));
    $wayfinderAda = Member::where('last_name', 'Byron')->sole();
    $guideGrace = Member::where('last_name', 'Hopper')->sole();

    expect($shifts->map(fn (Shift $shift) => $wayfinderAda->can('create', [SignUp::class, $shift]))->all())->toBe([true, true, true, false])
        ->and($shifts->map(fn (Shift $shift) => $guideGrace->can('create', [SignUp::class, $shift]))->all())->toBe([true, true, true, true])
        ->and($wayfinderAda->can('create', [SignUp::class, Shift::whereHas('signUps')->sole()]))->toBeFalse();

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::counts()['shifts'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 5])
        ->and(ImportedSchedules::run()->counts['group_shift'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 8]);
});

it('offers each Shift to whom the role\'s Eligible says, and turns on the Group\'s chosen audiences', function () {
    LegacyFixture::subCommittee(['ID' => 82, 'committee' => 'special', 'Name' => 'OSIRIS REX VOLUNTEERS', 'Active' => 1]);

    $event = WayfindersTables::event('ROM After Dark', '2026-12-04', '2026-12-04');

    $times = ['10:00:00', '11:00:00', '12:00:00', '13:00:00', '14:00:00', '15:00:00'];
    $eligible = [0, 1, 99, 19, 182, 555];

    foreach (array_combine($times, $eligible) as $time => $who) {
        WayfindersTables::seat(WayfindersTables::role($event, 114, ['Eligible' => $who]), '2026-12-04', $time, substr($time, 0, 2) + 1 .':00:00');
    }

    $this->artisan('legacy:import')->assertSuccessful();

    expect(wayfindersAudiences('2026-12-04'))->toBe([
        // "No one": Legacy offers it to nobody and the Scheduler places people.
        ['group', []],
        ['open', []],
        ['chosen', ['docents', 'gallery-interpreters', 'guides-du-rom', 'romforyou', 'visitor-guides', 'visitor-wayfinders']],
        ['chosen', ['friends-of-palaeontology-fop']],
        ['chosen', ['visitor-wayfinders-osiris-rex-volunteers']],
        ['group', []],
    ])->and(ImportedSchedules::group(WAYFINDERS_COMMITTEE)->chosen_audiences)->toBeTrue()
        ->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
            '1 specialSchedule row is offered to a committee or sub-committee v2 does not have (Eligible 555): offered to the Group\'s own Members.',
        ]);

    // A run straight after changes nothing; a changed Eligible changes the Groups.
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::run()->counts['group_shift'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 8]);

    LegacyFixture::table('specialRoles')->where('Eligible', 99)->update(['Eligible' => 26]);
    LegacyFixture::table('specialRoles')->where('Eligible', 19)->update(['Eligible' => 1]);

    // Seven of the eight rows going trips the deletion brake, as on any imported table.
    $this->artisan('legacy:import')->assertFailed();

    expect(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Failed)
        ->and(ImportedSchedules::problems('error', 'run')[0])->toStartWith('The run would delete 7 of 8 rows in group_shift');

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(array_slice(wayfindersAudiences('2026-12-04'), 2, 2))->toBe([
        ['chosen', ['friends-of-earth-space-fes']],
        ['open', []],
    ])->and(ImportedSchedules::run()->counts['group_shift'])->toBe(['inserted' => 1, 'updated' => 0, 'deleted' => 7, 'unchanged' => 1]);
});

it('keeps two roles of one activity at one time apart, and a role with no activity has no kind', function () {
    $ada = wayfinder(10, 'Byron');

    $event = WayfindersTables::event('Doors Open', '2026-12-04', '2026-12-04');
    $forEveryone = WayfindersTables::role($event, 114);
    $forUs = WayfindersTables::role($event, 114, ['Eligible' => WAYFINDERS_COMMITTEE]);
    // The oldest events name their roles only.
    $greeter = WayfindersTables::role($event, 0, ['Name' => 'GREETER']);
    $clicker = WayfindersTables::role($event, 0, ['Name' => 'CLICKER']);

    WayfindersTables::seat($forEveryone, '2026-12-04', '10:00:00', '11:00:00');
    WayfindersTables::seat($forUs, '2026-12-04', '10:00:00', '11:00:00', ['MemberID' => $ada]);
    WayfindersTables::seat($greeter, '2026-12-04', '12:00:00', '13:00:00');
    WayfindersTables::seat($clicker, '2026-12-04', '12:00:00', '13:00:00');

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(WAYFINDERS_COMMITTEE), '2026-12-04'))->toEqualCanonicalizing([
        ['10:00-11:00', 'MAIN INFO DESK', 1, []],
        ['10:00-11:00', 'MAIN INFO DESK', 1, ['Byron' => null]],
        ['12:00-13:00', null, 1, []],
        ['12:00-13:00', null, 1, []],
    ])->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean);
});

it('reads an end before the start as Legacy prints it, on a twelve-hour clock, and warns about a seat with no end', function () {
    $event = WayfindersTables::event('ROM After Dark', '2026-03-05', '2026-03-05');
    $desk = WayfindersTables::role($event, 114);

    WayfindersTables::seat($desk, '2026-03-05', '21:30:00', '10:30:00');
    WayfindersTables::seat($desk, '2026-03-05', '23:00:00', '13:00:00');
    $noEnd = WayfindersTables::seat($desk, '2026-03-05', '19:00:00', null);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(WAYFINDERS_COMMITTEE), '2026-03-05'))->toBe([
        ['19:00-19:00', 'MAIN INFO DESK', 1, []],
        ['21:30-22:30', 'MAIN INFO DESK', 1, []],
        ['23:00-01:00', 'MAIN INFO DESK', 1, []],
    ])->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
        "1 specialSchedule row has no length (ID {$noEnd}): imported with the end at the start.",
    ]);
});

it('publishes an event Legacy posted or closed, and keeps every other as a draft', function () {
    WayfindersTables::event('Posted', '2026-12-01', '2026-12-02');
    WayfindersTables::event('Closed', '2026-11-01', '2026-11-02', ['visible' => 0, 'Confirmed' => 1]);
    WayfindersTables::event('Being built', '2027-01-01', '2027-01-02', ['visible' => 0]);
    WayfindersTables::event('Switched off', '2020-08-01', '2020-08-02', ['Active' => 0, 'Confirmed' => 1]);
    $noDates = WayfindersTables::event('No dates', '0000-00-00', '0000-00-00');
    $backwards = WayfindersTables::event('Backwards', '2023-12-19', '2013-12-19');

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Schedule::orderBy('starts_on')->pluck('state', 'name')->all())->toBe([
        'Switched off' => ScheduleState::Draft,
        'Closed' => ScheduleState::Published,
        'Posted' => ScheduleState::Published,
        'Being built' => ScheduleState::Draft,
    ])->and(ImportedSchedules::problems('warning', 'schedules'))->toBe([
        "2 specialEvents rows have no start or no end, or end before they start (ID {$noDates}, {$backwards}): not imported.",
    ]);
});

it('gives a Friends committee\'s event to that committee, with the activities it uses', function () {
    $ada = wayfinder(10, 'Byron');

    $event = WayfindersTables::event('Friends of Earth & Space lecture', '2019-11-21', '2019-11-21', ['committee' => 'fes']);
    WayfindersTables::seat(WayfindersTables::role($event, 58, ['Eligible' => 26]), '2019-11-21', '18:00:00', '20:00:00', ['MemberID' => $ada]);

    $this->artisan('legacy:import')->assertSuccessful();

    $friends = Group::where('slug', 'friends-of-earth-space-fes')->sole();

    expect(Schedule::sole()->group_id)->toBe($friends->id)
        ->and($friends->shiftKinds()->pluck('name')->all())->toBe(['LEVEL 1 WAYFINDING'])
        ->and(ImportedSchedules::day($friends, '2019-11-21'))->toBe([['18:00-20:00', 'LEVEL 1 WAYFINDING', 1, ['Byron' => null]]])
        ->and(wayfindersAudiences('2019-11-21'))->toBe([['group', []]])
        ->and(ImportedSchedules::group(WAYFINDERS_COMMITTEE)->shiftKinds()->count())->toBe(4);
});

it('leaves out the seats of an event Legacy deleted, and says so for a seat someone holds', function () {
    $ada = wayfinder(10, 'Byron');

    $event = WayfindersTables::event('Gone', '2013-01-05', '2013-01-05');
    $desk = WayfindersTables::role($event, 114);
    WayfindersTables::seat($desk, '2013-01-05', '10:00:00', '12:00:00');
    $held = WayfindersTables::seat($desk, '2013-01-05', '10:00:00', '12:00:00', ['MemberID' => $ada]);
    LegacyFixture::table('specialEvents')->where('ID', $event)->delete();

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Shift::count())->toBe(0)
        ->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
            "1 specialSchedule row that someone holds is on no Schedule (ID {$held}): not imported.",
        ]);
});
