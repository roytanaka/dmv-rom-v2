<?php

use App\Enums\LegacyImportStatus;
use App\Enums\ScheduleState;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftKind;
use App\Models\SignUp;
use Tests\Fixtures\LegacyFixture;
use Tests\Fixtures\Scheduling\GalleryInterpretersTables;
use Tests\Fixtures\Scheduling\ImportedSchedules;

/*
 * Gallery Interpreters' scheduling in the nightly Legacy import (spec #1114, #1131), tested
 * through `legacy:import` on the fixture Legacy schema. A `gischeduledTours` row is a Shift and
 * a Sign-up in one (ADR-0026 §1, §10): the GI chose the station (a `gitour` row, the shift
 * kind), the start, a number of 45-minute units and the Objects. The empty rows are Legacy's
 * template of start times, which v2 does not keep.
 */

/** Gallery Interpreters' `Committee.ID` in the fixture org, as in Legacy. */
const GALLERY_INTERPRETERS_COMMITTEE = 3;

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
});

/** Seed a Legacy Member on the Gallery Interpreters roster, and return what a row names them by. */
function galleryInterpreter(int $memberId, string $lastName): array
{
    LegacyFixture::member(['MemberID' => $memberId, 'First_Name' => 'Test', 'Last_Name' => $lastName]);
    LegacyFixture::roster('gi', ['MemberID' => $memberId]);

    return ['MemberID' => $memberId];
}

it('imports a day of Gallery Interpreters\' Shifts as Legacy shows it, one Shift per row', function () {
    $ada = galleryInterpreter(10, 'Byron');
    $grace = galleryInterpreter(11, 'Hopper');

    GalleryInterpretersTables::tour(1, 'Currelly Gallery - GI # 1', ['CategoryID' => 1]);
    GalleryInterpretersTables::tour(27, 'Egypt - GI # 1', ['CategoryID' => 3]);
    GalleryInterpretersTables::schedule('202612');

    // Wednesday 16 December: the template's empty rows, and three GIs who signed up on them.
    GalleryInterpretersTables::seat('2026-12-16', '11:00:00');
    GalleryInterpretersTables::seat('2026-12-16', '13:00:00');
    GalleryInterpretersTables::seat('2026-12-16', '11:00:00', $ada + ['TourID' => 27, 'Count' => 2, 'Visitors' => 40, 'Confirmed' => 1]);
    // Two GIs at one cart at the same time: two Shifts, each its GI's own.
    GalleryInterpretersTables::seat('2026-12-16', '13:00:00', $ada + ['TourID' => 1]);
    GalleryInterpretersTables::seat('2026-12-16', '13:00:00', $grace + ['TourID' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    $galleryInterpreters = ImportedSchedules::group(GALLERY_INTERPRETERS_COMMITTEE);

    // A unit is 45 minutes.
    expect(ImportedSchedules::day($galleryInterpreters, '2026-12-16'))->toBe([
        ['11:00-12:30', 'Egypt - GI # 1', 1, ['Byron' => 40]],
        ['13:00-13:45', 'Currelly Gallery - GI # 1', 1, ['Byron' => null]],
        ['13:00-13:45', 'Currelly Gallery - GI # 1', 1, ['Hopper' => null]],
    ])->and(Shift::count())->toBe(3)
        ->and(ImportedSchedules::run()->status)->toBe(LegacyImportStatus::Clean);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::counts())->toBe([
        'shift_kinds' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2],
        'schedules' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1],
        'shifts' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3],
        'sign_ups' => ['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3],
    ]);
});

it('puts the Objects a GI chose on their Sign-up, and leaves out catalogue rows that are not Objects', function () {
    $ada = galleryInterpreter(10, 'Byron');
    $grace = galleryInterpreter(11, 'Hopper');

    $cart = LegacyFixture::artefact(['Name' => '*Cart']);
    $copper = LegacyFixture::artefact(['Name' => 'Copper']);
    $scarabs = LegacyFixture::artefact(['Name' => 'Scarabs']);
    // A retired object: in the catalogue, not an Object.
    $canoes = LegacyFixture::artefact(['Name' => 'Birchbark Canoes', 'hasObject' => 0]);

    GalleryInterpretersTables::tour(27, 'Egypt - GI # 1');
    GalleryInterpretersTables::schedule('202612');

    // Legacy writes the list with commas around it, and sometimes without.
    $adas = GalleryInterpretersTables::seat('2026-12-16', '11:00:00', $ada + ['TourID' => 27, 'ObjectID' => ",{$cart},{$copper},{$canoes},"]);
    $graces = GalleryInterpretersTables::seat('2026-12-16', '13:00:00', $grace + ['TourID' => 27, 'ObjectID' => "{$cart},{$scarabs},{$cart},999"]);
    // No Objects at all.
    GalleryInterpretersTables::seat('2026-12-17', '13:00:00', $grace + ['TourID' => 27, 'ObjectID' => '0']);
    GalleryInterpretersTables::seat('2026-12-18', '13:00:00', $grace + ['TourID' => 27, 'ObjectID' => '']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(objectsOn('Byron', '2026-12-16'))->toBe(['*Cart', 'Copper'])
        ->and(objectsOn('Hopper', '2026-12-16'))->toBe(['*Cart', 'Scarabs'])
        ->and(objectsOn('Hopper', '2026-12-17'))->toBe([])
        ->and(ImportedSchedules::run()->counts['object_sign_up'])->toBe(['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0])
        ->and(ImportedSchedules::problems('warning', 'object_sign_up'))->toBe([
            "2 gischeduledTours rows name catalogue rows that are not Objects (ID {$adas}, {$graces}; giArtefact ID {$canoes}, 999): imported without them.",
        ]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::run()->counts['object_sign_up'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4]);

    // Overnight Ada swaps the copper for the scarabs.
    LegacyFixture::table('gischeduledTours')->where('ID', $adas)->update(['ObjectID' => ",{$cart},{$scarabs},"]);

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(objectsOn('Byron', '2026-12-16'))->toBe(['*Cart', 'Scarabs'])
        ->and(ImportedSchedules::run()->counts['object_sign_up'])->toBe(['inserted' => 1, 'updated' => 0, 'deleted' => 1, 'unchanged' => 3]);
});

it('leaves out the last Object of a list Legacy cut at its column\'s 100 characters', function () {
    $ada = galleryInterpreter(10, 'Byron');
    $ids = array_map(fn (int $n) => LegacyFixture::artefact(['ID' => $n, 'Name' => "Object {$n}"]), range(100, 123));
    LegacyFixture::artefact(['ID' => 125, 'Name' => 'Object 125']);

    GalleryInterpretersTables::tour(27, 'Egypt - GI # 1');
    GalleryInterpretersTables::schedule('202612');
    // 24 ids, and the first three digits of a 25th (1250, say): 100 characters.
    $cut = GalleryInterpretersTables::seat('2026-12-16', '11:00:00', $ada + ['TourID' => 27, 'ObjectID' => ','.implode(',', $ids).',125']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(objectsOn('Byron', '2026-12-16'))->toHaveCount(24)->not->toContain('Object 125')
        ->and(ImportedSchedules::problems('warning', 'object_sign_up'))->toBe([
            "1 gischeduledTours row has an Object list Legacy cut at 100 characters (ID {$cut}): imported without the last, cut-off Object.",
        ]);
});

it('takes the stations from gitour, in the order of Legacy\'s picker, with the event stations off site', function () {
    GalleryInterpretersTables::tour(27, 'Egypt - GI # 1', ['CategoryID' => 3]);
    GalleryInterpretersTables::tour(1, 'Currelly Gallery - GI # 1', ['CategoryID' => 1]);
    GalleryInterpretersTables::tour(37, 'Off site', ['CategoryID' => 1]);
    GalleryInterpretersTables::tour(99, 'CNE', ['CategoryID' => 5]);
    GalleryInterpretersTables::tour(6, 'Canada: First Peoples - station 1', ['CategoryID' => 3, 'Active' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    $kinds = ImportedSchedules::group(GALLERY_INTERPRETERS_COMMITTEE)->shiftKinds()->orderBy('sort_order')->get();

    expect($kinds->map(fn (ShiftKind $kind) => [$kind->name, $kind->active, $kind->off_site])->all())->toBe([
        ['Currelly Gallery - GI # 1', true, false],
        ['Off site', true, true],
        ['Canada: First Peoples - station 1', false, false],
        ['Egypt - GI # 1', true, false],
        ['CNE', true, true],
    ]);

    // Off site is v2's from then on.
    ShiftKind::where('name', 'CNE')->update(['off_site' => false]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ShiftKind::where('name', 'CNE')->sole()->off_site)->toBeFalse()
        ->and(ImportedSchedules::counts()['shift_kinds'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 5]);
});

it('imports a row on a station Legacy deleted with no kind, a free event Shift as a free Shift, and leaves out a row at no real time', function () {
    $ada = galleryInterpreter(10, 'Byron');

    GalleryInterpretersTables::tour(99, 'CNE', ['CategoryID' => 5]);
    GalleryInterpretersTables::schedule('202608');

    // The Scheduler's event Shift nobody has taken yet.
    GalleryInterpretersTables::seat('2026-08-20', '10:00:00', ['TourID' => 99, 'EventID' => 4, 'Count' => 8]);
    // Station 117 is gone from gitour.
    GalleryInterpretersTables::seat('2026-08-20', '11:00:00', $ada + ['TourID' => 117, 'Count' => 2]);
    GalleryInterpretersTables::seat('2026-08-21', '11:00:00', $ada + ['TourID' => 117]);
    // Legacy's TIME column holds hours past 23.
    $thirty = GalleryInterpretersTables::seat('2026-08-22', '30:00:00', $ada + ['TourID' => 99]);

    $this->artisan('legacy:import')->assertSuccessful();

    $galleryInterpreters = ImportedSchedules::group(GALLERY_INTERPRETERS_COMMITTEE);

    expect(ImportedSchedules::day($galleryInterpreters, '2026-08-20'))->toBe([
        ['10:00-16:00', 'CNE', 1, []],
        ['11:00-12:30', null, 1, ['Byron' => null]],
    ])->and(ImportedSchedules::day($galleryInterpreters, '2026-08-23'))->toBe([])
        ->and(Shift::count())->toBe(3)
        ->and(ImportedSchedules::problems('warning', 'shifts'))->toBe([
            "1 gischeduledTours row has no day or no time (ID {$thirty}): not imported.",
            '2 gischeduledTours rows have the shift kind "ID 117", which Legacy\'s list of kinds does not have: imported with no kind.',
        ]);
});

it('imports a month the Scheduler is still building as a draft', function () {
    GalleryInterpretersTables::schedule('202703', ['status' => 'edit']);
    GalleryInterpretersTables::schedule('202702', ['status' => 'signup']);
    GalleryInterpretersTables::schedule('202611', ['status' => 'confirm']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Schedule::orderBy('starts_on')->pluck('state', 'name')->all())->toBe([
        'November, 2026' => ScheduleState::Published,
        'February, 2027' => ScheduleState::Published,
        'March, 2027' => ScheduleState::Draft,
    ]);
});

it('makes a new Gallery Interpreters Group self-serve, with 45-minute units credited as hours', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    $galleryInterpreters = ImportedSchedules::group(GALLERY_INTERPRETERS_COMMITTEE);

    // ADR-0026 §1, §2, §7, as v2's seed has it.
    expect($galleryInterpreters->self_serve_shifts)->toBeTrue()
        ->and($galleryInterpreters->self_serve_unit_minutes)->toBe(45)
        ->and($galleryInterpreters->hours_multiplier)->toBe('1.333')
        ->and(ImportedSchedules::group(6)->self_serve_shifts)->toBeFalse(); // Visitor Guides
});

it('imports a negative visitor count as no count, and says so', function () {
    $ada = galleryInterpreter(10, 'Byron');

    GalleryInterpretersTables::tour(27, 'Egypt - GI # 1');
    GalleryInterpretersTables::schedule('202407');
    $negative = GalleryInterpretersTables::seat('2024-07-31', '11:00:00', $ada + ['TourID' => 27, 'Visitors' => -5]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ImportedSchedules::day(ImportedSchedules::group(GALLERY_INTERPRETERS_COMMITTEE), '2024-07-31'))->toBe([
        ['11:00-11:45', 'Egypt - GI # 1', 1, ['Byron' => null]],
    ])->and(ImportedSchedules::problems('warning', 'sign_ups'))->toBe([
        "1 gischeduledTours row has a negative visitor count (ID {$negative}): imported with none.",
    ]);
});

/**
 * The names of the Objects on a GI's Sign-up on that day, in order.
 *
 * @return list<string>
 */
function objectsOn(string $lastName, string $date): array
{
    $signUp = SignUp::whereRelation('member', 'last_name', $lastName)->with('shift', 'objects')->get()
        ->first(fn (SignUp $signUp) => $signUp->shift->starts_at->setTimezone(config('app.org_timezone'))->toDateString() === $date);

    return $signUp->objects->pluck('name')->sort()->values()->all();
}
