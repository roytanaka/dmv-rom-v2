<?php

use App\Enums\LegacyImportStatus;
use App\Enums\ObjectStatus;
use App\Models\DocumentFolder;
use App\Models\Favourite;
use App\Models\Group;
use App\Models\HandlingObject;
use App\Models\LegacyImportRun;
use App\Models\Member;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\LegacyFixture;

/*
 * GI's Objects and Favourites in the nightly Legacy import (spec #1114, #1063, ADR-0039
 * "Interaction with the import"), tested through `legacy:import` on the fixture Legacy schema
 * ({@see LegacyFixture}). `giArtefact` rows with an object become Objects of Gallery
 * Interpreters; `giFavourite` and `giFavouriteLikes` become Favourites and their likes.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
});

/** The Gallery Interpreters Group the import made from Legacy committee 3 (`gi`). */
function legacyObjectsGroup(): Group
{
    $id = DB::table('legacy_keys')->where('model_type', (new Group)->getMorphClass())
        ->where('source', 'Committee')->where('source_key', '3')->value('model_id');

    return Group::findOrFail($id);
}

/** The latest run's report. */
function objectsRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

/**
 * The messages of the latest run's problems at that level, for one area.
 *
 * @return list<string>
 */
function objectsProblems(string $level, string $area): array
{
    return array_values(array_column(
        array_filter(objectsRun()->problemsOf($level), fn (array $problem) => $problem['area'] === $area),
        'message',
    ));
}

/** A Legacy Member with a `gi` roster row; returns the roster row's ID, which Favourites name. */
function giMember(int $memberId, string $lastName): int
{
    LegacyFixture::member(['MemberID' => $memberId, 'First_Name' => 'A', 'Last_Name' => $lastName]);

    return LegacyFixture::roster('gi', ['MemberID' => $memberId]);
}

/** @return list<string> the last names of a Favourite's likers, sorted */
function likerNames(Favourite $favourite): array
{
    return $favourite->likers()->pluck('last_name')->sort()->values()->all();
}

it('imports each catalogue row with an object as an Available Object of GI, with its comment', function () {
    LegacyFixture::artefact(['Name' => 'Blue Jay ', 'Comment' => ' Fragile ']);
    LegacyFixture::artefact(['Name' => 'Pig', 'Comment' => '']);
    LegacyFixture::artefact(['Name' => 'Gallery map', 'hasObject' => 0]);
    LegacyFixture::artefact(['Name' => 'Original scan', 'Original' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    $objects = HandlingObject::orderBy('name')->get();
    expect($objects->pluck('name')->all())->toBe(['Blue Jay', 'Pig'])
        ->and($objects->pluck('group_id')->unique()->all())->toBe([legacyObjectsGroup()->id])
        ->and($objects->pluck('status')->unique()->all())->toBe([ObjectStatus::Available])
        ->and($objects[0]->comment)->toBe('Fragile')
        ->and($objects[1]->comment)->toBeNull()
        ->and(legacyObjectsGroup()->has_objects)->toBeTrue()
        ->and(objectsRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(objectsRun()->counts['objects'])->toBe(['inserted' => 2, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(objectsRun()->counts['objects'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2]);
});

it('rewrites the status, name and comment each night and keeps the Folder link', function () {
    $id = LegacyFixture::artefact(['Name' => 'Pig', 'Comment' => 'Fragile']);
    LegacyFixture::insert('InfoCategory', ['committee' => 'gi', 'Name' => 'Information packages']);
    $this->artisan('legacy:import')->assertSuccessful();

    $folder = DocumentFolder::where('name', 'Information packages')->sole();
    HandlingObject::sole()->update(['status' => ObjectStatus::Unavailable, 'comment' => 'At conservation', 'folder_id' => $folder->id]);
    LegacyFixture::table('giArtefact')->where('ID', $id)->update(['Name' => 'Han Pig']);

    $this->artisan('legacy:import')->assertSuccessful();

    $object = HandlingObject::sole();
    expect($object->name)->toBe('Han Pig')
        ->and($object->status)->toBe(ObjectStatus::Available)
        ->and($object->comment)->toBe('Fragile')
        ->and($object->folder_id)->toBe($folder->id)
        ->and(objectsRun()->counts['objects'])->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 0, 'unchanged' => 0]);
});

it('deletes an Object whose row Legacy deleted or switched off, and Objects made in v2', function () {
    LegacyFixture::artefact(['Name' => 'Pig']);
    $deleted = LegacyFixture::artefact(['Name' => 'Cardinal']);
    $switchedOff = LegacyFixture::artefact(['Name' => 'Loon Skull']);
    $this->artisan('legacy:import')->assertSuccessful();

    HandlingObject::factory()->create(['group_id' => legacyObjectsGroup()->id, 'name' => 'Made in Beta']);
    LegacyFixture::table('giArtefact')->where('ID', $deleted)->delete();
    LegacyFixture::table('giArtefact')->where('ID', $switchedOff)->update(['hasObject' => 0]);

    // Three of four Objects: the brake stops it first.
    $this->artisan('legacy:import')->assertFailed();
    expect(HandlingObject::count())->toBe(4);

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();
    expect(HandlingObject::pluck('name')->all())->toBe(['Pig'])
        ->and(objectsRun()->counts['objects'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 3, 'unchanged' => 1]);
});

it('takes over a GI Object made in v2 with the same name instead of doubling it', function () {
    $this->artisan('legacy:import')->assertSuccessful();
    $made = HandlingObject::factory()->create(['group_id' => legacyObjectsGroup()->id, 'name' => 'pig', 'comment' => null]);

    LegacyFixture::artefact(['Name' => 'Pig', 'Comment' => 'Fragile']);
    $this->artisan('legacy:import')->assertSuccessful();

    $object = HandlingObject::sole();
    expect($object->id)->toBe($made->id)
        ->and($object->name)->toBe('Pig')
        ->and($object->comment)->toBe('Fragile');
});

it('lets two Objects swap names in one night', function () {
    $a = LegacyFixture::artefact(['Name' => 'Pig']);
    $b = LegacyFixture::artefact(['Name' => 'Camel']);
    $this->artisan('legacy:import')->assertSuccessful();
    $pigId = HandlingObject::where('name', 'Pig')->value('id');

    LegacyFixture::table('giArtefact')->where('ID', $a)->update(['Name' => 'Camel']);
    LegacyFixture::table('giArtefact')->where('ID', $b)->update(['Name' => 'Pig']);
    $this->artisan('legacy:import')->assertSuccessful();

    expect(HandlingObject::find($pigId)->name)->toBe('Camel')
        ->and(HandlingObject::orderBy('name')->pluck('name')->all())->toBe(['Camel', 'Pig'])
        ->and(objectsRun()->counts['objects'])->toBe(['inserted' => 0, 'updated' => 2, 'deleted' => 0, 'unchanged' => 0]);
});

it('gives a repeated Object name its Legacy ID, with a warning', function () {
    LegacyFixture::artefact(['Name' => 'Pig']);
    $second = LegacyFixture::artefact(['Name' => 'PIG ']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(HandlingObject::orderBy('id')->pluck('name')->all())->toBe(['Pig', "PIG ({$second})"])
        ->and(objectsProblems('warning', 'objects'))->toBe([
            "giArtefact {$second}: the name \"PIG\" is already an Object's: imported as \"PIG ({$second})\".",
        ]);
});

it('imports Favourites with the gallery at the front of the note and the poster\'s own like', function () {
    $ada = giMember(10, 'Byron');
    $grace = giMember(11, 'Hopper');
    $alan = giMember(12, 'Turing');
    $pig = LegacyFixture::artefact(['Name' => 'Pig']);
    $china = LegacyFixture::insert('giGalleryTheme', ['Name' => 'China ']);

    $favourite = LegacyFixture::favourite(['GIID' => $ada, 'GalleryID' => $china, 'ObjectID' => $pig, 'WhyLike' => ' My talisman ', 'Likes' => 4]);
    LegacyFixture::favouriteLike($ada, $favourite);     // the poster's own like, added on post
    LegacyFixture::favouriteLike($grace, $favourite);
    LegacyFixture::favouriteLike($grace, $favourite);   // Legacy holds the same like twice
    LegacyFixture::favouriteLike($alan, $favourite);

    $this->artisan('legacy:import')->assertSuccessful();

    $imported = Favourite::sole();
    expect($imported->member->last_name)->toBe('Byron')
        ->and($imported->object->name)->toBe('Pig')
        ->and($imported->why)->toBe('China: My talisman')
        ->and(likerNames($imported))->toBe(['Byron', 'Hopper', 'Turing'])
        ->and(objectsRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(objectsRun()->counts['favourites'])->toBe(['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0])
        ->and(objectsRun()->counts['favourite_likes'])->toBe(['inserted' => 3, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(objectsRun()->counts['favourites'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1])
        ->and(objectsRun()->counts['favourite_likes'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3]);
});

it('gives the poster their own like even where Legacy has none', function () {
    $ada = giMember(10, 'Byron');
    LegacyFixture::favourite(['GIID' => $ada, 'ObjectID' => LegacyFixture::artefact(['Name' => 'Pig']), 'WhyLike' => 'Old']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Favourite::sole()->why)->toBe('Old')
        ->and(likerNames(Favourite::sole()))->toBe(['Byron']);
});

it('keeps the earliest of a Member\'s Favourites on one Object and appends the other notes', function () {
    $ada = giMember(10, 'Byron');
    $grace = giMember(11, 'Hopper');
    $alan = giMember(12, 'Turing');
    $pig = LegacyFixture::artefact(['Name' => 'Pig']);
    $china = LegacyFixture::insert('giGalleryTheme', ['Name' => 'China']);
    $currelly = LegacyFixture::insert('giGalleryTheme', ['Name' => 'Currelly Gallery']);

    $first = LegacyFixture::favourite(['GIID' => $ada, 'GalleryID' => $china, 'ObjectID' => $pig, 'WhyLike' => 'Talisman']);
    $second = LegacyFixture::favourite(['GIID' => $ada, 'GalleryID' => $currelly, 'ObjectID' => $pig, 'WhyLike' => 'Kids love it']);
    LegacyFixture::favouriteLike($grace, $first);
    LegacyFixture::favouriteLike($grace, $second);
    LegacyFixture::favouriteLike($alan, $second);
    LegacyFixture::favouriteLike($ada, $second);

    $this->artisan('legacy:import')->assertSuccessful();

    $imported = Favourite::sole();
    expect($imported->why)->toBe('China: Talisman / Currelly Gallery: Kids love it')
        ->and(likerNames($imported))->toBe(['Byron', 'Hopper', 'Turing']);
});

it('cuts a note longer than v2 holds, with a warning', function () {
    $ada = giMember(10, 'Byron');
    $gallery = LegacyFixture::insert('giGalleryTheme', ['Name' => 'Earth Sciences']);
    $id = LegacyFixture::favourite(['GIID' => $ada, 'GalleryID' => $gallery, 'ObjectID' => LegacyFixture::artefact(['Name' => 'Pig']), 'WhyLike' => str_repeat('a', 250)]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(mb_strlen(Favourite::sole()->why))->toBe(255)
        ->and(objectsProblems('warning', 'favourites'))->toBe([
            "giFavourite {$id}: the note with its gallery is 266 characters, and v2 holds 255: cut.",
        ]);
});

it('imports a retired catalogue row a Favourite names as an Archived Object, which Members do not see listed', function () {
    $ada = giMember(10, 'Byron');
    $grace = giMember(11, 'Hopper');
    LegacyFixture::artefact(['Name' => 'Pig']);
    // Retired in Legacy (hasObject No), and still on Ada's Favourite.
    $adze = LegacyFixture::artefact(['Name' => 'Adze', 'Comment' => 'Sharp edge', 'hasObject' => 0]);
    // Retired and on nobody's Favourite: a document, not an Object.
    LegacyFixture::artefact(['Name' => 'Gallery map', 'hasObject' => 0]);
    $favourite = LegacyFixture::favourite(['GIID' => $ada, 'ObjectID' => $adze, 'WhyLike' => 'Sharp']);
    LegacyFixture::favouriteLike($grace, $favourite);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(HandlingObject::orderBy('name')->pluck('status', 'name')->all())->toBe([
        'Adze' => ObjectStatus::Archived,
        'Pig' => ObjectStatus::Available,
    ])->and(HandlingObject::where('name', 'Adze')->sole()->comment)->toBe('Sharp edge')
        ->and(HandlingObject::listed()->pluck('name')->all())->toBe(['Pig'])
        ->and(HandlingObject::pickable()->pluck('name')->all())->toBe(['Pig'])
        ->and(Favourite::sole()->object->name)->toBe('Adze')
        ->and(likerNames(Favourite::sole()))->toBe(['Byron', 'Hopper'])
        ->and(objectsRun()->status)->toBe(LegacyImportStatus::Clean);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(objectsRun()->counts['objects'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2]);

    // Legacy brings the adze back: Available again, the same Object.
    $adzeObject = HandlingObject::where('name', 'Adze')->value('id');
    LegacyFixture::table('giArtefact')->where('ID', $adze)->update(['hasObject' => 1]);
    $this->artisan('legacy:import')->assertSuccessful();

    expect(HandlingObject::find($adzeObject)->status)->toBe(ObjectStatus::Available);

    // Retired again, and the Favourite gone: nothing names it, so the Object goes.
    LegacyFixture::table('giArtefact')->where('ID', $adze)->update(['hasObject' => 0]);
    LegacyFixture::table('giFavourite')->where('ID', $favourite)->delete();
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(HandlingObject::pluck('name')->all())->toBe(['Pig']);
});

it('names Objects live ones first: a retired row with a name already taken gets its Legacy ID, quietly', function () {
    $ada = giMember(10, 'Byron');
    // Legacy's catalogue holds retired copies of live Objects (rows 100 and 77 on the dump).
    $old = LegacyFixture::artefact(['Name' => 'Meteorite (Henbury)', 'hasObject' => 0]);
    $live = LegacyFixture::artefact(['Name' => 'Meteorite (Henbury)']);
    $older = LegacyFixture::artefact(['Name' => 'Hematite', 'hasObject' => 0]);
    $newer = LegacyFixture::artefact(['Name' => 'hematite ', 'hasObject' => 0]);

    foreach ([$old, $live, $older, $newer] as $artefact) {
        LegacyFixture::favourite(['GIID' => $ada, 'ObjectID' => $artefact, 'WhyLike' => "Row {$artefact}"]);
    }

    $this->artisan('legacy:import')->assertSuccessful();

    // The live row keeps the name; among retired rows the lowest ID does.
    expect(HandlingObject::orderBy('id')->get()->map(fn (HandlingObject $object) => [$object->name, $object->status])->all())->toBe([
        ['Meteorite (Henbury)', ObjectStatus::Available],
        ["Meteorite (Henbury) ({$old})", ObjectStatus::Archived],
        ['Hematite', ObjectStatus::Archived],
        ["hematite ({$newer})", ObjectStatus::Archived],
    ])->and(Favourite::with('object')->get()->pluck('object.name', 'why')->all())->toBe([
        "Row {$old}" => "Meteorite (Henbury) ({$old})",
        "Row {$live}" => 'Meteorite (Henbury)',
        "Row {$older}" => 'Hematite',
        "Row {$newer}" => "hematite ({$newer})",
    ])->and(objectsRun()->status)->toBe(LegacyImportStatus::Clean);

    $this->artisan('legacy:import')->assertSuccessful();
    expect(objectsRun()->counts['objects'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4]);
});

it('skips a Favourite on a catalogue row Legacy deleted, with a warning', function () {
    $ada = giMember(10, 'Byron');
    $gone = LegacyFixture::favourite(['GIID' => $ada, 'ObjectID' => 999, 'WhyLike' => 'Gone']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Favourite::count())->toBe(0)
        ->and(objectsRun()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(objectsProblems('warning', 'favourites'))->toBe([
            "1 giFavourite row is on a catalogue row Legacy deleted (giFavourite IDs {$gone}): not imported.",
        ]);
});

it('reports Favourites and likes whose Member Legacy does not have', function () {
    $ada = giMember(10, 'Byron');
    $pig = LegacyFixture::artefact(['Name' => 'Pig']);
    LegacyFixture::favourite(['GIID' => 500, 'ObjectID' => $pig, 'WhyLike' => 'Who?']);
    $gone = LegacyFixture::roster('gi', ['MemberID' => 77]);
    $favourite = LegacyFixture::favourite(['GIID' => $ada, 'ObjectID' => $pig, 'WhyLike' => 'Mine']);
    LegacyFixture::favouriteLike($gone, $favourite);
    LegacyFixture::favouriteLike(600, $favourite);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Favourite::sole()->why)->toBe('Mine')
        ->and(likerNames(Favourite::sole()))->toBe(['Byron'])
        ->and(objectsProblems('warning', 'favourites'))->toBe([
            '1 giFavourite row points at a poster Legacy does not have (gi roster IDs 500): not imported.',
        ])
        ->and(objectsProblems('warning', 'favourite_likes'))->toBe([
            "2 giFavouriteLikes rows point at a Member Legacy does not have (gi roster IDs {$gone}, 600): not imported.",
        ]);
});

it('deletes Favourites and likes Legacy no longer has, and those made in v2', function () {
    $ada = giMember(10, 'Byron');
    $grace = giMember(11, 'Hopper');
    $pig = LegacyFixture::artefact(['Name' => 'Pig']);
    $camel = LegacyFixture::artefact(['Name' => 'Camel']);
    $kept = LegacyFixture::favourite(['GIID' => $ada, 'ObjectID' => $pig, 'WhyLike' => 'Kept']);
    $gone = LegacyFixture::favourite(['GIID' => $ada, 'ObjectID' => $camel, 'WhyLike' => 'Gone']);
    LegacyFixture::favouriteLike($grace, $kept);
    $this->artisan('legacy:import')->assertSuccessful();

    // Made in Beta: Grace's own Favourite, with her like.
    $beta = Favourite::create(['object_id' => HandlingObject::where('name', 'Camel')->value('id'), 'member_id' => Member::where('last_name', 'Hopper')->value('id'), 'why' => 'Beta']);
    $beta->likers()->attach($beta->member_id);
    LegacyFixture::table('giFavourite')->where('ID', $gone)->delete();
    LegacyFixture::table('giFavouriteLikes')->where('GIID', $grace)->delete();

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(Favourite::pluck('why')->all())->toBe(['Kept'])
        ->and(likerNames(Favourite::sole()))->toBe(['Byron'])
        ->and(objectsRun()->counts['favourites'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 2, 'unchanged' => 1])
        ->and(objectsRun()->counts['favourite_likes'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 3, 'unchanged' => 1]);
});

it('takes over a Favourite made in v2 on the same Member and Object', function () {
    $ada = giMember(10, 'Byron');
    $pig = LegacyFixture::artefact(['Name' => 'Pig']);
    $this->artisan('legacy:import')->assertSuccessful();

    $made = Favourite::create(['object_id' => HandlingObject::sole()->id, 'member_id' => Member::where('last_name', 'Byron')->value('id'), 'why' => 'Beta']);
    $made->likers()->attach($made->member_id);
    LegacyFixture::favourite(['GIID' => $ada, 'ObjectID' => $pig, 'WhyLike' => 'Legacy']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Favourite::sole()->id)->toBe($made->id)
        ->and(Favourite::sole()->why)->toBe('Legacy')
        ->and(likerNames(Favourite::sole()))->toBe(['Byron']);
});

it('reports Objects with no GI committee to hang them on, and is silent with none', function () {
    LegacyFixture::table('Committee')->where('ID', 3)->delete();
    LegacyFixture::table('subCommittee')->where('committee', 'gi')->delete();
    LegacyFixture::artefact(['Name' => 'Pig', 'hasObject' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();
    expect(objectsProblems('warning', 'objects'))->toBe([]);

    LegacyFixture::artefact(['Name' => 'Camel']);
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(HandlingObject::count())->toBe(0)
        ->and(objectsProblems('warning', 'objects'))->toBe(['Legacy has no committee "gi": no Objects or Favourites imported.']);
});
