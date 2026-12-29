<?php

use App\Enums\LegacyImportStatus;
use App\Models\LegacyImportRun;
use App\Models\Member;
use App\Support\ProfilePhotoStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\Fixtures\LegacyFixture;

/*
 * The Legacy import of Member photos (#1146, spec #1114, ADR-0003 amendment), tested through the
 * `legacy:import` command. The Legacy upload tree is a scratch directory (`legacy.files_path`);
 * v2's public disk, where profile photos live, is faked.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();

    Storage::fake('public');
    $this->legacyFiles = sys_get_temp_dir().'/legacy-files-'.uniqid();
    config(['legacy.files_path' => $this->legacyFiles]);
});

afterEach(function () {
    File::deleteDirectory($this->legacyFiles);
});

/** The bytes of a JPEG of that size. */
function jpeg(int $width = 800, int $height = 600): string
{
    // Held in a variable: the fake's temporary file goes with it.
    $image = UploadedFile::fake()->image('photo.jpg', $width, $height);

    return $image->getContent();
}

/** A Legacy Member called Ada whose row names that photo; returns the MemberID. */
function memberWithPhoto(string $filename = 'res/Members/photos/member7_Ada Lovelace.jpg'): int
{
    return LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Lovelace', 'PhotoFilename' => $filename]);
}

function ada(): Member
{
    return Member::where('first_name', 'Ada')->where('last_name', 'Lovelace')->sole();
}

/** @return list<string> every stored profile photo */
function storedPhotos(): array
{
    return Storage::disk('public')->files(ProfilePhotoStorage::DIRECTORY);
}

/** @return list<string> the last run's messages about photos */
function photoProblems(): array
{
    return collect(LegacyImportRun::latest('id')->first()->problems)
        ->where('area', 'member_photos')->pluck('message')->values()->all();
}

it('shows the Legacy photo of a Member with none in v2', function () {
    memberWithPhoto();
    LegacyFixture::file('res/Members/photos/member7_Ada Lovelace.jpg', jpeg());

    $this->artisan('legacy:import')->assertSuccessful();

    $path = ada()->photo_path;

    // The same stored form as an uploaded photo: a square WebP whose name says nothing.
    expect($path)->toMatch('#^profile-photos/[0-9a-f-]{36}\.webp$#')
        ->and(storedPhotos())->toBe([$path])
        ->and(ada()->photo_url)->toContain($path)
        ->and(photoProblems())->toBe([]);

    $size = getimagesizefromstring(Storage::disk('public')->get($path));
    expect([$size[0], $size[1], $size['mime']])->toBe([512, 512, 'image/webp']);
});

it('copies nothing and changes nothing in a second run', function () {
    memberWithPhoto();
    LegacyFixture::file('res/Members/photos/member7_Ada Lovelace.jpg', jpeg());

    $this->artisan('legacy:import')->assertSuccessful();
    $before = ada()->getAttributes();
    $stored = storedPhotos();

    $this->travel(1)->days();
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ada()->getAttributes())->toBe($before)
        ->and(storedPhotos())->toBe($stored)
        ->and(LegacyImportRun::latest('id')->first()->counts['member_photos'])
        ->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1]);
});

it('keeps the photo a Member uploaded in v2', function () {
    memberWithPhoto();
    LegacyFixture::file('res/Members/photos/member7_Ada Lovelace.jpg', jpeg());
    $this->artisan('legacy:import')->assertSuccessful();

    $this->actingAs(ada())->post(route('settings.profile.update'), [
        '_method' => 'PATCH', 'first_name' => 'Ada', 'last_name' => 'Lovelace', 'email' => 'ada@example.com',
        'photo' => UploadedFile::fake()->image('mine.jpg', 600, 600),
    ])->assertSessionHasNoErrors();

    $uploaded = ada()->photo_path;
    expect(storedPhotos())->toBe([$uploaded]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ada()->photo_path)->toBe($uploaded)
        ->and(storedPhotos())->toBe([$uploaded]);
});

it('reports a missing photo file as one warning and commits the run', function () {
    memberWithPhoto();
    LegacyFixture::member(['First_Name' => 'Grace', 'Last_Name' => 'Hopper', 'PhotoFilename' => 'res/Members/photos/grace.jpg']);
    LegacyFixture::file('res/Members/photos/grace.jpg', jpeg());

    $this->artisan('legacy:import')->assertSuccessful();

    expect(LegacyImportRun::sole()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(photoProblems())->toHaveCount(1)
        ->and(photoProblems()[0])->toContain('is not in the Legacy upload tree')
        ->and(ada()->photo_path)->toBeNull()
        ->and(Member::where('first_name', 'Grace')->sole()->photo_path)->not->toBeNull();
});

it('reports a photo that is not a readable image and leaves the Member without one', function (string $contents) {
    memberWithPhoto();
    LegacyFixture::file('res/Members/photos/member7_Ada Lovelace.jpg', $contents);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(LegacyImportRun::sole()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(photoProblems())->toHaveCount(1)
        ->and(ada()->photo_path)->toBeNull()
        ->and(storedPhotos())->toBe([]);
})->with([
    'a PDF' => ['%PDF-1.4 a scanned form'],
    'a cut-short JPEG' => [fn () => substr(jpeg(), 0, 30)],
]);

it('reports a photo it could not store and leaves the Member without one', function () {
    memberWithPhoto();
    LegacyFixture::file('res/Members/photos/member7_Ada Lovelace.jpg', jpeg());
    // A full disk: Laravel's disk answers false and does not throw (`throw` is off in its config).
    $disk = Mockery::mock(Storage::disk('public'))->makePartial();
    $disk->shouldReceive('put')->andReturn(false);
    Storage::set('public', $disk);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(ada()->photo_path)->toBeNull()
        ->and(photoProblems())->toHaveCount(1)
        ->and(photoProblems()[0])->toContain('could not be copied');
});

it('refuses a photo path that leaves the Legacy upload tree', function () {
    memberWithPhoto('res/../../outside.jpg');
    File::ensureDirectoryExists($this->legacyFiles.'/res');
    $outside = dirname($this->legacyFiles).'/outside.jpg';
    file_put_contents($outside, jpeg());

    $this->artisan('legacy:import')->assertSuccessful();
    File::delete($outside);

    expect(ada()->photo_path)->toBeNull()
        ->and(photoProblems())->toHaveCount(1);
});

it('copies no photo when the run rolls back', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    // The photo arrives in the same run as a deletion the brake stops.
    memberWithPhoto();
    LegacyFixture::file('res/Members/photos/member7_Ada Lovelace.jpg', jpeg());
    LegacyFixture::table('subCommittee')->whereIn('ID', [102, 103])->delete();
    $this->artisan('legacy:import')->assertFailed();

    expect(storedPhotos())->toBe([]);
});

it('reports once that no Legacy upload tree is set', function () {
    config(['legacy.files_path' => null]);
    memberWithPhoto();
    LegacyFixture::member(['First_Name' => 'Grace', 'Last_Name' => 'Hopper', 'PhotoFilename' => 'res/Members/photos/grace.jpg']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(photoProblems())->toBe(['LEGACY_FILES_PATH is not set: 2 Member photos were not copied.']);
});

it('follows a photo Legacy replaced, and leaves no old file behind', function (string $newFilename) {
    $memberId = memberWithPhoto();
    LegacyFixture::file('res/Members/photos/member7_Ada Lovelace.jpg', jpeg());
    $this->artisan('legacy:import')->assertSuccessful();
    $first = ada()->photo_path;

    LegacyFixture::file($newFilename, jpeg(1200, 900));
    LegacyFixture::table('Members')->where('MemberID', $memberId)->update(['PhotoFilename' => $newFilename]);
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ada()->photo_path)->not->toBe($first)
        ->and(storedPhotos())->toBe([ada()->photo_path]);
})->with([
    'under a new name' => ['res/Members/photos/member7_new.jpg'],
    'under the same name' => ['res/Members/photos/member7_Ada Lovelace.jpg'],
]);

it('removes an imported photo that Legacy removed', function () {
    $memberId = memberWithPhoto();
    LegacyFixture::file('res/Members/photos/member7_Ada Lovelace.jpg', jpeg());
    $this->artisan('legacy:import')->assertSuccessful();

    // Legacy's own removal of a Member's personal data empties the column.
    LegacyFixture::table('Members')->where('MemberID', $memberId)->update(['PhotoFilename' => '']);
    $this->artisan('legacy:import')->assertSuccessful();

    expect(ada()->photo_path)->toBeNull()
        ->and(storedPhotos())->toBe([]);
});

it('removes the imported photo file of a Member Legacy deleted', function () {
    $memberId = memberWithPhoto();
    LegacyFixture::file('res/Members/photos/member7_Ada Lovelace.jpg', jpeg());
    $this->artisan('legacy:import')->assertSuccessful();

    LegacyFixture::table('Members')->where('MemberID', $memberId)->delete();
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(storedPhotos())->toBe([]);
});
