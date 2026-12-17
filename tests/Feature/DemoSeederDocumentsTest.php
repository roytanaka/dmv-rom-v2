<?php

use App\Enums\DocumentKind;
use App\Models\Document;
use App\Support\DocumentStorage;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/*
 * Demo Document library files (#718, spec #290): seeded files go through the storage
 * service onto the private disk, a UUID name under documents/ with the original filename
 * kept on the row, like a real upload. One demo seed takes seconds, so one test seeds
 * twice and checks all that those seeds can show.
 */

beforeEach(function () {
    Storage::fake('local');
    Http::fake();
});

it('stores every seeded file privately under a UUID name, deletes left-behind files, and adds no copies on a reseed', function () {
    // A file from before `migrate:fresh`: on the disk, with no Document row pointing at it.
    Storage::disk('local')->put(DocumentStorage::DIRECTORY.'/left-behind', 'old bytes');
    // A sibling folder on the same disk is not the seeder's to clean.
    Storage::disk('local')->put('feedback-screenshots/keep-me', 'screenshot');

    $this->seed(DemoSeeder::class);

    $files = Document::where('kind', DocumentKind::File)->get();

    expect($files)->not->toBeEmpty();

    $files->each(function (Document $document) {
        expect($document->storage_path)->toMatch('#^'.DocumentStorage::DIRECTORY.'/[0-9a-f-]{36}$#')
            ->and(Storage::disk('local')->exists($document->storage_path))->toBeTrue()
            ->and(Storage::disk('local')->size($document->storage_path))->toBe($document->size_bytes)
            ->and($document->original_filename)->toMatch('/\.(pdf|txt|csv)$/')
            ->and($document->mime_type)->not->toBeEmpty();
    });

    // The left-behind file is gone; every file a Document points at stays.
    Storage::disk('local')->assertMissing(DocumentStorage::DIRECTORY.'/left-behind');
    Storage::disk('local')->assertExists('feedback-screenshots/keep-me');

    $referenced = Document::whereNotNull('storage_path')->pluck('storage_path')->sort()->values()->all();
    $onDisk = fn () => collect(Storage::disk('local')->allFiles(DocumentStorage::DIRECTORY))->sort()->values()->all();

    expect($onDisk())->toBe($referenced);

    $this->seed(DemoSeeder::class);

    expect($onDisk())->toHaveCount(count($referenced));
});
