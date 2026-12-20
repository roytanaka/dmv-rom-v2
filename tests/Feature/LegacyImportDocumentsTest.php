<?php

use App\Enums\DocumentKind;
use App\Enums\DocumentVisibility;
use App\Enums\LegacyImportStatus;
use App\Enums\MeetingFileKind;
use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\DocumentFolder;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\LegacyImportRun;
use App\Models\Meeting;
use App\Models\MeetingFile;
use App\Models\Member;
use App\Support\Flags\Rollout;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Laravel\Pennant\Feature;
use Tests\Fixtures\LegacyFixture;

/*
 * The Legacy import of the document libraries and their files (#1127, spec #1114, ADR-0030,
 * ADR-0035 §5), tested through the `legacy:import` command. The Legacy upload tree is a scratch
 * directory (`legacy.files_path`); v2's private disk is faked.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();

    Storage::fake('local');
    $this->legacyFiles = sys_get_temp_dir().'/legacy-files-'.uniqid();
    config(['legacy.files_path' => $this->legacyFiles]);
});

afterEach(function () {
    File::deleteDirectory($this->legacyFiles);
});

/** The Group with that slug, or fail. */
function libraryOf(string $slug): Group
{
    return Group::where('slug', $slug)->firstOrFail();
}

/** The one Folder of a Group with that name, or fail. */
function folderNamed(string $slug, string $name): DocumentFolder
{
    return DocumentFolder::where('group_id', libraryOf($slug)->id)->where('name', $name)->sole();
}

/** The one Document with that title, or fail. */
function documentTitled(string $title): Document
{
    return Document::where('title', $title)->sole();
}

/**
 * A Topic with one Sub-topic and a few Documents in the Visitor Guides' library, plus a Topic
 * Legacy hides.
 */
function seedVisitorGuidesLibrary(): void
{
    $topic = LegacyFixture::insert('InfoCategory', ['committee' => 'vg', 'Name' => 'Training ', 'isPrivate' => 0]);
    $private = LegacyFixture::insert('InfoCategory', ['committee' => 'vg', 'Name' => 'Committee only', 'isPrivate' => 1]);
    $hidden = LegacyFixture::insert('InfoCategory', ['committee' => 'vg', 'Name' => 'Old stuff', 'Active' => 0]);
    $subTopic = LegacyFixture::insert('InfoSubject', ['committee' => 'vg', 'Name' => 'Gallery notes', 'CategoryID' => $topic]);
    LegacyFixture::insert('InfoSubject', ['committee' => 'vg', 'Name' => 'Retired notes', 'CategoryID' => $topic, 'Active' => 0]);

    LegacyFixture::insert('InfoSheet', [
        'committee' => 'vg', 'Name' => 'Visitor Guide Handbook', 'Filename' => 'res/vg/docs/Handbook 2024.pdf',
        'CategoryID' => $topic, 'SubjectID' => 0, 'Comment' => 'Read this first ', 'Update' => '2024-03-05 14:30:00',
    ]);
    LegacyFixture::insert('InfoSheet', [
        'committee' => 'vg', 'Name' => 'Gallery 1 notes', 'Filename' => '/res/vg/docs/Gallery 1.docx',
        'CategoryID' => $topic, 'SubjectID' => $subTopic,
    ]);
    LegacyFixture::insert('InfoSheet', [
        'committee' => 'vg', 'Name' => 'ROM website', 'Filename' => ' https://www.rom.on.ca/ ', 'isURL' => 1,
        'CategoryID' => $private, 'SubjectID' => 0,
    ]);
    LegacyFixture::insert('InfoSheet', [
        'committee' => 'vg', 'Name' => 'Deleted sheet', 'Filename' => 'res/vg/docs/gone.pdf',
        'CategoryID' => $topic, 'SubjectID' => 0, 'Active' => 0,
    ]);
    LegacyFixture::insert('InfoSheet', [
        'committee' => 'vg', 'Name' => 'In a hidden Topic', 'Filename' => 'res/vg/docs/hidden.pdf',
        'CategoryID' => $hidden, 'SubjectID' => 0,
    ]);

    LegacyFixture::file('res/vg/docs/Handbook 2024.pdf', '%PDF-1.4 handbook');
    LegacyFixture::file('res/vg/docs/Gallery 1.docx', 'gallery one notes');
}

it('imports a Group\'s library as Folders and Documents', function () {
    seedVisitorGuidesLibrary();

    $this->artisan('legacy:import')->assertSuccessful();

    $guides = libraryOf('visitor-guides');
    $training = folderNamed('visitor-guides', 'Training');
    $notes = folderNamed('visitor-guides', 'Gallery notes');

    // A Topic is a top-level Folder: shared with every Member unless Legacy made it private.
    expect($training->parent_id)->toBeNull()
        ->and($training->visibility())->toBe(DocumentVisibility::Members)
        ->and(folderNamed('visitor-guides', 'Committee only')->visibility())->toBe(DocumentVisibility::Group)
        ->and($notes->parent_id)->toBe($training->id)
        ->and(DocumentFolder::where('group_id', $guides->id)->count())->toBe(3);

    $handbook = documentTitled('Visitor Guide Handbook');
    expect($handbook->group_id)->toBe($guides->id)
        ->and($handbook->folder_id)->toBe($training->id)
        ->and($handbook->kind)->toBe(DocumentKind::File)
        ->and($handbook->description)->toBe('Read this first')
        ->and($handbook->original_filename)->toBe('Handbook 2024.pdf')
        ->and($handbook->storage_path)->toMatch('#^documents/[0-9a-f-]{36}$#')
        ->and($handbook->uploaded_at->toIso8601String())->toBe('2024-03-05T14:30:00+00:00')
        ->and(documentTitled('Gallery 1 notes')->folder_id)->toBe($notes->id);

    $link = documentTitled('ROM website');
    expect($link->kind)->toBe(DocumentKind::Link)
        ->and($link->url)->toBe('https://www.rom.on.ca/')
        ->and($link->storage_path)->toBeNull();

    // What Legacy no longer shows does not import.
    expect(Document::where('group_id', $guides->id)->count())->toBe(3)
        ->and(LegacyImportRun::sole()->status)->toBe(LegacyImportStatus::Clean);
});

it('imports a sub-committee\'s library into its sub-group, shared with the sub-group only', function () {
    $topic = LegacyFixture::insert('InfoCategory', ['committee' => 'Members', 'subCommitteeID' => 63, 'Name' => 'Minutes', 'isPrivate' => 0]);
    LegacyFixture::insert('InfoSheet', [
        'committee' => 'Members', 'subCommitteeID' => 63, 'Name' => 'March minutes', 'Filename' => 'res/Members/docs/march.pdf',
        'CategoryID' => $topic, 'SubjectID' => 0,
    ]);
    LegacyFixture::file('res/Members/docs/march.pdf', '%PDF-1.4 minutes');

    $this->artisan('legacy:import')->assertSuccessful();

    $minutes = folderNamed(Group::EXECUTIVE_SLUG, 'Minutes');
    expect($minutes->visibility())->toBe(DocumentVisibility::Group)
        ->and(documentTitled('March minutes')->group_id)->toBe(libraryOf(Group::EXECUTIVE_SLUG)->id);
});

it('imports the DMV and Home libraries into the root Group', function () {
    LegacyFixture::insert('InfoCategory', ['committee' => 'Members', 'Name' => 'Newsletters']);
    LegacyFixture::insert('InfoCategory', ['committee' => 'home', 'Name' => 'How To']);
    LegacyFixture::insert('InfoCategory', ['committee' => 'home', 'Name' => 'Newsletters']);

    $this->artisan('legacy:import')->assertSuccessful();

    // Two Topics with one name in one library: the second gets its Legacy ID.
    $root = libraryOf(Group::ROOT_SLUG);
    expect(DocumentFolder::where('group_id', $root->id)->orderBy('name')->pluck('name')->all())
        ->toBe(['How To', 'Newsletters', 'Newsletters (3)']);
});

it('imports Docents\' Data Sheets beside their Publications', function () {
    LegacyFixture::insert('InfoCategory', ['committee' => 'docent', 'Name' => 'Training']);
    $worldCulture = LegacyFixture::insert('docentCategory', ['TourCategory' => 'World Culture']);
    LegacyFixture::insert('docentCategory', ['TourCategory' => 'Spot']);
    $aaap = LegacyFixture::insert('docentsection', ['SectionName' => 'AAAP', 'CategoryID' => $worldCulture]);
    $closed = LegacyFixture::insert('docentsection', ['SectionName' => 'Closed galleries', 'CategoryID' => $worldCulture, 'Active' => 0]);
    $totems = LegacyFixture::insert('docenttour', ['Name' => 'Totem Poles', 'SectionID' => $aaap]);
    $gone = LegacyFixture::insert('docenttour', ['Name' => 'Old Tour', 'SectionID' => $closed]);
    LegacyFixture::insert('docentFactsheet', ['Name' => 'Narwhal tusk', 'Filename' => 'res/docent/docs/THE NARWHAL TUSK.pdf', 'TourID' => $totems, 'IsScript' => 1]);
    LegacyFixture::insert('docentFactsheet', ['Name' => 'Old sheet', 'Filename' => 'res/docent/docs/old.pdf', 'TourID' => $gone]);
    LegacyFixture::file('res/docent/docs/THE NARWHAL TUSK.pdf', '%PDF-1.4 narwhal');

    $this->artisan('legacy:import')->assertSuccessful();

    $docents = libraryOf('docents');
    $rootCategories = DocumentCategory::where('group_id', $docents->id)->whereNull('folder_id')->pluck('id', 'name');
    $world = folderNamed('docents', 'World Culture');
    $tour = folderNamed('docents', 'Totem Poles');
    $section = DocumentCategory::where('folder_id', $world->id)->sole();

    // The root groups the Data Sheets' tour categories apart from the Publications' Topics.
    expect($rootCategories->keys()->sort()->values()->all())->toBe(['Data Sheets', 'Publications'])
        ->and($world->category_id)->toBe($rootCategories['Data Sheets'])
        ->and($world->visibility())->toBe(DocumentVisibility::Group)
        ->and(folderNamed('docents', 'Spot')->parent_id)->toBeNull()
        ->and(folderNamed('docents', 'Training')->category_id)->toBe($rootCategories['Publications']);

    // A section is a Document category of its tour category; a tour is a Folder under it.
    expect($section->name)->toBe('AAAP')
        ->and($tour->parent_id)->toBe($world->id)
        ->and($tour->category_id)->toBe($section->id)
        ->and(documentTitled('Narwhal tusk')->folder_id)->toBe($tour->id)
        ->and(DocumentFolder::where('name', 'Old Tour')->exists())->toBeFalse()
        ->and(Document::where('title', 'Old sheet')->exists())->toBeFalse();
});

it('imports ROMWalks\' walk Data Sheets', function () {
    $walk = LegacyFixture::insert('walkerWalk', ['Name' => 'Jarvis Street', 'CategoryID' => 1]);
    $retired = LegacyFixture::insert('walkerWalk', ['Name' => 'Retired walk', 'CategoryID' => 2, 'Active' => 0]);
    LegacyFixture::insert('walkerWalk', ['Name' => 'Walk with no sheets', 'CategoryID' => 1]);
    LegacyFixture::insert('walkerFactsheet', ['Name' => 'Jarvis map', 'Filename' => 'res/walker/docs/JarvisStreet.jpg', 'WalkID' => $walk]);
    LegacyFixture::insert('walkerFactsheet', ['Name' => 'Retired map', 'Filename' => 'res/walker/docs/retired.jpg', 'WalkID' => $retired]);
    LegacyFixture::file('res/walker/docs/JarvisStreet.jpg', 'jpeg bytes');

    $this->artisan('legacy:import')->assertSuccessful();

    $walks = folderNamed('romwalks', 'Walks');
    $jarvis = folderNamed('romwalks', 'Jarvis Street');
    expect($walks->parent_id)->toBeNull()
        ->and($walks->visibility())->toBe(DocumentVisibility::Group)
        ->and($jarvis->parent_id)->toBe($walks->id)
        ->and(documentTitled('Jarvis map')->folder_id)->toBe($jarvis->id)
        ->and(DocumentFolder::whereIn('name', ['Retired walk', 'Walk with no sheets'])->exists())->toBeFalse()
        ->and(Document::where('title', 'Retired map')->exists())->toBeFalse();
});

it('puts Legacy\'s original files in an Originals Folder shared with the Group only', function () {
    $topic = LegacyFixture::insert('InfoCategory', ['committee' => 'vg', 'Name' => 'Job descriptions']);
    LegacyFixture::insert('InfoSheet', ['committee' => 'vg', 'Name' => 'Chair', 'Filename' => 'res/vg/docs/chair.pdf', 'CategoryID' => $topic, 'SubjectID' => 0]);
    LegacyFixture::insert('InfoSheet', ['committee' => 'vg', 'Name' => 'Chair source', 'Filename' => 'res/vg/originals/chair.docx', 'CategoryID' => $topic, 'SubjectID' => 0, 'Original' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    $originals = DocumentFolder::where('group_id', libraryOf('visitor-guides')->id)->where('name', 'Originals')->sole();
    $mirror = DocumentFolder::where('parent_id', $originals->id)->sole();

    expect($originals->parent_id)->toBeNull()
        ->and($originals->visibility())->toBe(DocumentVisibility::Group)
        ->and($mirror->name)->toBe('Job descriptions')
        ->and(documentTitled('Chair source')->folder_id)->toBe($mirror->id)
        ->and(documentTitled('Chair')->folder_id)->toBe(DocumentFolder::where('name', 'Job descriptions')->whereNull('parent_id')->value('id'));
});

it('copies each file a document names after the run commits', function () {
    seedVisitorGuidesLibrary();

    $this->artisan('legacy:import')->assertSuccessful();

    $handbook = documentTitled('Visitor Guide Handbook');
    Storage::disk('local')->assertExists($handbook->storage_path);
    expect(Storage::disk('local')->get($handbook->storage_path))->toBe('%PDF-1.4 handbook')
        ->and($handbook->mime_type)->toBe('application/pdf')
        ->and($handbook->size_bytes)->toBe(17)
        ->and(LegacyImportRun::sole()->counts['document_files'])
        ->toBe(['inserted' => 2, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);
});

it('copies no file twice, and copies a file again when Legacy replaced it', function () {
    seedVisitorGuidesLibrary();

    $this->artisan('legacy:import')->assertSuccessful();
    $this->artisan('legacy:import')->assertSuccessful();

    $second = LegacyImportRun::latest('id')->first();
    expect($second->counts['document_files'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2])
        ->and($second->counts['documents'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3])
        ->and($second->counts['document_folders']['unchanged'])->toBe(3);

    // A Chair uploads a new version under the same name in Legacy.
    LegacyFixture::file('res/vg/docs/Handbook 2024.pdf', '%PDF-1.4 handbook, second edition');
    $this->artisan('legacy:import')->assertSuccessful();

    $handbook = documentTitled('Visitor Guide Handbook');
    expect(Storage::disk('local')->get($handbook->storage_path))->toBe('%PDF-1.4 handbook, second edition')
        ->and($handbook->size_bytes)->toBe(33)
        ->and(LegacyImportRun::latest('id')->first()->counts['document_files'])
        ->toBe(['inserted' => 0, 'updated' => 1, 'deleted' => 0, 'unchanged' => 1]);
});

it('reports a missing file as a warning and commits the run', function () {
    seedVisitorGuidesLibrary();
    File::delete($this->legacyFiles.'/res/vg/docs/Gallery 1.docx');

    $this->artisan('legacy:import')->assertSuccessful();

    $run = LegacyImportRun::sole();
    $notes = documentTitled('Gallery 1 notes');
    expect($run->status)->toBe(LegacyImportStatus::Warnings)
        ->and($run->problemsOf('warning'))->toHaveCount(1)
        ->and($run->problemsOf('warning')[0]['message'])->toContain('/res/vg/docs/Gallery 1.docx', 'Gallery 1 notes')
        ->and($notes->mime_type)->toBeNull()
        ->and(Storage::disk('local')->exists($notes->storage_path))->toBeFalse()
        ->and(Storage::disk('local')->exists(documentTitled('Visitor Guide Handbook')->storage_path))->toBeTrue();
});

it('copies no file when the run rolls back', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    // The library arrives in the same run as a deletion the brake stops, after every importer.
    seedVisitorGuidesLibrary();
    LegacyFixture::table('subCommittee')->whereIn('ID', [102, 103])->delete();

    $this->artisan('legacy:import')->assertFailed();

    expect(Document::count())->toBe(0)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('refuses a file path that leaves the Legacy upload tree', function () {
    $topic = LegacyFixture::insert('InfoCategory', ['committee' => 'vg', 'Name' => 'Training']);
    LegacyFixture::insert('InfoSheet', ['committee' => 'vg', 'Name' => 'Sneaky', 'Filename' => 'res/vg/docs/../../../../etc/passwd', 'CategoryID' => $topic, 'SubjectID' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(LegacyImportRun::sole()->problemsOf('warning')[0]['message'])->toContain('Sneaky')
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('reports a library whose committee v2 does not have as a warning', function () {
    $topic = LegacyFixture::insert('InfoCategory', ['committee' => 'owls', 'Name' => 'Birds']);
    LegacyFixture::insert('InfoSheet', ['committee' => 'owls', 'Name' => 'Owl facts', 'Filename' => 'res/owls/docs/owls.pdf', 'CategoryID' => $topic, 'SubjectID' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    $run = LegacyImportRun::sole();
    expect($run->status)->toBe(LegacyImportStatus::Warnings)
        ->and($run->problemsOf('warning'))->toHaveCount(1)
        ->and($run->problemsOf('warning')[0]['message'])->toContain('Birds', 'owls')
        ->and(Document::count())->toBe(0);
});

it('makes a link from a web address Legacy stored without its scheme, and warns about one that is no address', function () {
    $topic = LegacyFixture::insert('InfoCategory', ['committee' => 'fop', 'Name' => 'News']);
    LegacyFixture::insert('InfoSheet', ['committee' => 'fop', 'Name' => 'Toronto Today', 'Filename' => 'torontotoday.ca/local/arts', 'isURL' => 1, 'CategoryID' => $topic, 'SubjectID' => 0]);
    LegacyFixture::insert('InfoSheet', ['committee' => 'fop', 'Name' => 'NYT', 'Filename' => 'How Did Life Arise? https://www.nytimes.com/2026/10/19/science', 'isURL' => 1, 'CategoryID' => $topic, 'SubjectID' => 0]);
    LegacyFixture::insert('InfoSheet', ['committee' => 'fop', 'Name' => 'AGM', 'Filename' => 'Notice of AGM', 'isURL' => 1, 'CategoryID' => $topic, 'SubjectID' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(documentTitled('Toronto Today')->url)->toBe('https://torontotoday.ca/local/arts')
        ->and(documentTitled('NYT')->url)->toBe('https://www.nytimes.com/2026/10/19/science')
        ->and(Document::where('title', 'AGM')->exists())->toBeFalse()
        ->and(LegacyImportRun::sole()->problemsOf('warning')[0]['message'])->toContain('AGM', 'Notice of AGM');
});

it('rewrites what Legacy changed and deletes what Legacy deleted', function () {
    seedVisitorGuidesLibrary();
    $this->artisan('legacy:import')->assertSuccessful();
    $handbook = documentTitled('Visitor Guide Handbook');

    LegacyFixture::table('InfoSheet')->where('Name', 'Visitor Guide Handbook')->update(['Name' => 'Handbook', 'Comment' => '']);
    LegacyFixture::table('InfoSheet')->where('Name', 'Gallery 1 notes')->update(['Active' => 0]);
    LegacyFixture::table('InfoSubject')->where('Name', 'Gallery notes')->update(['Active' => 0]);

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect($handbook->refresh()->title)->toBe('Handbook')
        ->and($handbook->description)->toBeNull()
        ->and(Document::where('title', 'Gallery 1 notes')->exists())->toBeFalse()
        ->and(DocumentFolder::where('name', 'Gallery notes')->exists())->toBeFalse();
});

it('imports a Sub-topic Legacy made again under an old one\'s name', function () {
    seedVisitorGuidesLibrary();
    $this->artisan('legacy:import')->assertSuccessful();

    $training = LegacyFixture::table('InfoCategory')->where('Name', 'Training ')->value('ID');
    LegacyFixture::table('InfoSubject')->where('Name', 'Gallery notes')->update(['Active' => 0]);
    $again = LegacyFixture::insert('InfoSubject', ['committee' => 'vg', 'Name' => 'Gallery notes', 'CategoryID' => $training]);

    // The old Folder still holds the name while the run writes the new one.
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();
    expect(DocumentFolder::where('name', 'like', 'Gallery notes%')->pluck('name')->all())->toBe(["Gallery notes ({$again})"]);

    $this->artisan('legacy:import')->assertSuccessful();
    expect(DocumentFolder::where('name', 'like', 'Gallery notes%')->pluck('name')->all())->toBe(['Gallery notes']);
});

it('deletes Folders and Documents made in v2, even under a Group Legacy deleted', function () {
    seedVisitorGuidesLibrary();
    $this->artisan('legacy:import')->assertSuccessful();

    // A whole library made in v2, under a sub-group Legacy then deletes.
    $vetting = libraryOf('dmv-hands-on-tours-vetting');
    $top = DocumentFolder::factory()->create(['group_id' => $vetting->id, 'name' => 'Top']);
    $sub = DocumentFolder::factory()->create(['group_id' => $vetting->id, 'parent_id' => $top->id, 'name' => 'Sub']);
    $category = DocumentCategory::factory()->create(['group_id' => $vetting->id, 'folder_id' => $top->id, 'name' => 'Heading']);
    $sub->update(['category_id' => $category->id]);
    Document::factory()->create(['group_id' => $vetting->id, 'folder_id' => $sub->id]);
    Document::factory()->create(['group_id' => libraryOf('visitor-guides')->id, 'folder_id' => folderNamed('visitor-guides', 'Training')->id]);
    LegacyFixture::table('subCommittee')->where('ID', 102)->delete();

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(Group::where('slug', 'dmv-hands-on-tours-vetting')->exists())->toBeFalse()
        ->and(DocumentFolder::whereIn('name', ['Top', 'Sub'])->exists())->toBeFalse()
        ->and(DocumentCategory::where('name', 'Heading')->exists())->toBeFalse()
        ->and(Document::count())->toBe(3);
});

it('serves an imported file through the policy-checked download', function () {
    seedVisitorGuidesLibrary();
    $this->artisan('legacy:import')->assertSuccessful();

    $handbook = documentTitled('Visitor Guide Handbook');
    $private = Document::factory()->create([
        'group_id' => $handbook->group_id,
        'folder_id' => folderNamed('visitor-guides', 'Committee only')->id,
    ]);

    $member = Member::factory()->create();
    $response = $this->actingAs($member)->get(route('documents.download', $handbook))->assertOk();

    expect($response->streamedContent())->toBe('%PDF-1.4 handbook');
    $this->actingAs($member)->get(route('documents.download', $private))->assertForbidden();
});

it('names the Member who uploaded a Document', function () {
    LegacyFixture::member(['MemberID' => 77, 'First_Name' => 'Una', 'Last_Name' => 'Uploader']);
    $topic = LegacyFixture::insert('InfoCategory', ['committee' => 'vg', 'Name' => 'Training']);
    $sheet = ['committee' => 'vg', 'CategoryID' => $topic, 'SubjectID' => 0, 'isURL' => 1, 'Filename' => 'https://www.rom.on.ca/'];
    LegacyFixture::insert('InfoSheet', ['Name' => 'By Una', 'MemberID' => 77] + $sheet);
    LegacyFixture::insert('InfoSheet', ['Name' => 'By nobody', 'MemberID' => 0] + $sheet);
    // The uploader's Member row is gone from Legacy: the Document stays, with no uploader.
    LegacyFixture::insert('InfoSheet', ['Name' => 'By a deleted Member', 'MemberID' => 999] + $sheet);

    $this->artisan('legacy:import')->assertSuccessful();

    $una = Member::where('last_name', 'Uploader')->sole();
    expect(documentTitled('By Una')->uploaded_by_id)->toBe($una->id)
        ->and(documentTitled('By nobody')->uploaded_by_id)->toBeNull()
        ->and(documentTitled('By a deleted Member')->uploaded_by_id)->toBeNull()
        ->and(LegacyImportRun::sole()->status)->toBe(LegacyImportStatus::Clean);
});

/** The files of the one imported meeting with that title, agenda and minutes first, then reports by Legacy column. */
function importMeetingFilesOf(string $title): Collection
{
    return Meeting::where('title', $title)->sole()->files()->orderBy('id')->get();
}

/** A shown Visitor Guides meeting whose agenda is a file, and a report Legacy stored as a web address. */
function importMeetingFilesSeedMonthly(): int
{
    LegacyFixture::file('res/vg/docs/meeting-1-Agenda.pdf', '%PDF-1.4 agenda');

    return LegacyFixture::meeting([
        'committee' => 'vg', 'Description' => 'Monthly Meeting', '_When' => '2025-05-06 10:00:00',
        'AgendaURL' => 'res/vg/docs/meeting-1-Agenda.pdf', 'Reports2URL' => 'https://example.org/slides',
    ]);
}

it('attaches a meeting\'s agenda, minutes and reports to the imported meeting', function () {
    LegacyFixture::meeting([
        'committee' => 'vg', 'Description' => ' Monthly Meeting ', '_When' => '2025-05-06 10:00:00',
        'AgendaURL' => 'res/vg/docs/meeting-1-Agenda.pdf', 'MinutesURL' => '/res/vg/docs/meeting-1-Minutes.docx',
        'Reports1URL' => 'res/vg/docs/meeting-1-Reports1.pdf', 'Reports1Name' => 'Board Report ',
        'Reports2URL' => 'https://example.org/slides', 'Reports3URL' => '',
    ]);
    LegacyFixture::meeting(['committee' => 'vg', 'Description' => 'AGM', '_When' => '2024-11-20 13:00:00', 'MinutesURL' => 'res/vg/docs/meeting-2-Minutes.pdf']);
    // Executive meetings' files import too: the meeting's Participants decide who opens them.
    LegacyFixture::meeting(['committee' => 'vg', 'SectionID' => -2, 'Description' => 'Executive Meeting', '_When' => '2025-01-08 10:00:00', 'AgendaURL' => 'res/vg/docs/meeting-3-Agenda.pdf']);
    LegacyFixture::meeting(['committee' => 'Members', 'SectionID' => 63, 'Description' => 'Board', '_When' => '2025-02-03 10:00:00', 'AgendaURL' => 'res/Members/docs/meeting-4-Agenda.pdf']);
    // So do a hidden meeting's: it imports as a draft, which only its Group's managers see.
    LegacyFixture::meeting(['committee' => 'vg', 'Description' => 'Deleted', 'ShowHide' => 0, 'AgendaURL' => 'res/vg/docs/meeting-5-Agenda.pdf']);

    foreach (['vg/docs/meeting-1-Agenda.pdf', 'vg/docs/meeting-1-Minutes.docx', 'vg/docs/meeting-1-Reports1.pdf', 'vg/docs/meeting-2-Minutes.pdf', 'vg/docs/meeting-3-Agenda.pdf', 'Members/docs/meeting-4-Agenda.pdf', 'vg/docs/meeting-5-Agenda.pdf'] as $path) {
        LegacyFixture::file("res/{$path}", "file {$path}");
    }

    $this->artisan('legacy:import')->assertSuccessful();

    $monthly = importMeetingFilesOf('Monthly Meeting');
    expect($monthly->map(fn (MeetingFile $file) => [$file->kind, $file->name, $file->original_filename, $file->url])->all())->toBe([
        [MeetingFileKind::Agenda, null, 'meeting-1-Agenda.pdf', null],
        [MeetingFileKind::Minutes, null, 'meeting-1-Minutes.docx', null],
        [MeetingFileKind::Report, 'Board Report', 'meeting-1-Reports1.pdf', null],
        // Legacy let a report be a web address: a link file, with no file columns.
        [MeetingFileKind::Report, 'Report 2', null, 'https://example.org/slides'],
    ]);

    $agenda = $monthly[0];
    expect(Storage::disk('local')->get($agenda->storage_path))->toBe('file vg/docs/meeting-1-Agenda.pdf')
        ->and($agenda->storage_path)->toStartWith('documents/')
        ->and($agenda->mime_type)->not->toBeNull()
        ->and($agenda->size_bytes)->toBe(strlen('file vg/docs/meeting-1-Agenda.pdf'))
        ->and($monthly[3]->storage_path)->toBeNull()
        ->and(importMeetingFilesOf('AGM')->pluck('kind')->all())->toBe([MeetingFileKind::Minutes])
        ->and(importMeetingFilesOf('Executive Meeting')->pluck('original_filename')->all())->toBe(['meeting-3-Agenda.pdf'])
        ->and(Meeting::where('title', 'Board')->sole()->group_id)->toBe(libraryOf(Group::EXECUTIVE_SLUG)->id)
        ->and(importMeetingFilesOf('Board')->pluck('original_filename')->all())->toBe(['meeting-4-Agenda.pdf'])
        ->and(importMeetingFilesOf('Deleted')->pluck('original_filename')->all())->toBe(['meeting-5-Agenda.pdf'])
        // Nothing goes in a Group's library any more.
        ->and(Document::count())->toBe(0)
        ->and(DocumentFolder::count())->toBe(0);

    $run = LegacyImportRun::sole();
    $rows = MeetingFile::orderBy('id')->get(['id', 'meeting_id', 'kind', 'storage_path', 'url'])->toArray();
    expect($run->status)->toBe(LegacyImportStatus::Clean)
        ->and($run->counts['meeting_files']['inserted'])->toBe(8)
        ->and($run->counts['document_files']['inserted'])->toBe(7);

    $this->artisan('legacy:import')->assertSuccessful();

    $second = LegacyImportRun::latest('id')->first();
    expect($second->counts['meeting_files'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 8])
        ->and($second->counts['document_files'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 7])
        // A re-run keeps every row as it was: same ids, meetings, kinds and stored files.
        ->and(MeetingFile::orderBy('id')->get(['id', 'meeting_id', 'kind', 'storage_path', 'url'])->toArray())->toBe($rows);
});

it('opens an imported link report only after the Participant check', function () {
    importMeetingFilesSeedMonthly();
    $this->artisan('legacy:import')->assertSuccessful();
    Feature::for(Rollout::SCOPE)->activate('meetings', ['everyone' => true]);

    $guides = libraryOf('visitor-guides');
    $meeting = Meeting::where('title', 'Monthly Meeting')->sole();
    // The import gives a General meeting the whole Group (#1199).
    expect($meeting->participants()->sole()->group_id)->toBe($guides->id);
    $slides = importMeetingFilesOf('Monthly Meeting')->firstWhere('url', 'https://example.org/slides');

    $participant = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $guides->id, 'member_id' => $participant->id]);

    $this->actingAs(Member::factory()->create())->get(route('meeting-files.download', $slides))->assertForbidden();
    $this->actingAs($participant)->get(route('meeting-files.download', $slides))->assertRedirect('https://example.org/slides');
});

it('reports a meeting file missing from the Legacy upload tree once, and commits the run', function () {
    importMeetingFilesSeedMonthly();
    File::delete($this->legacyFiles.'/res/vg/docs/meeting-1-Agenda.pdf');

    $this->artisan('legacy:import')->assertSuccessful();

    $run = LegacyImportRun::sole();
    $agenda = importMeetingFilesOf('Monthly Meeting')->firstWhere('kind', MeetingFileKind::Agenda);
    expect($run->status)->toBe(LegacyImportStatus::Warnings)
        ->and($run->problemsOf('warning'))->toHaveCount(1)
        ->and($run->problemsOf('warning')[0]['message'])->toContain('Monthly Meeting', 'res/vg/docs/meeting-1-Agenda.pdf')
        ->and($agenda->mime_type)->toBeNull()
        ->and(Storage::disk('local')->exists($agenda->storage_path))->toBeFalse();
});
