<?php

use App\Enums\GroupLogo;
use App\Enums\Kind;
use App\Enums\LegacyImportStatus;
use App\Enums\LifecycleState;
use App\Legacy\Maps\GroupMap;
use App\Models\Applicant;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\LegacyImportRun;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\LegacyFixture;

/*
 * The nightly Legacy import (spec #1114, ADR-0035 §4), tested at one seam: the `legacy:import`
 * command. Each test seeds the fixture Legacy schema ({@see LegacyFixture}, in-memory SQLite on
 * the `legacy` connection), runs the command, and reads v2's models and the run report. Groups
 * are the first imported table (#1121).
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
});

/** The Group with that slug, or fail. */
function importedGroup(string $slug): Group
{
    return Group::where('slug', $slug)->firstOrFail();
}

it('imports each committee as a Group under the DMV root', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    $root = importedGroup(Group::ROOT_SLUG);
    expect($root->name)->toBe('DMV')
        ->and($root->parent_id)->toBeNull();

    $programs = importedGroup('programs');
    expect($programs->kind)->toBe(Kind::Container)
        ->and($programs->parent_id)->toBe($root->id);

    $docents = importedGroup('docents');
    expect($docents->name)->toBe('Docents')
        ->and($docents->parent_id)->toBe($programs->id)
        ->and($docents->kind)->toBe(Kind::Program)
        ->and($docents->lifecycle_state)->toBe(LifecycleState::Active);

    // The long name is the Group's name; a committee Legacy switched off is archived.
    $friends = importedGroup('friends');
    expect(importedGroup('bishop-white-fea')->name)->toBe('Bishop White Committee: Friends of East Asia')
        ->and(importedGroup('bishop-white-fea')->parent_id)->toBe($friends->id)
        ->and(importedGroup('friends-of-the-canadian-collections')->lifecycle_state)->toBe(LifecycleState::Archived)
        ->and(importedGroup('biodiversity')->lifecycle_state)->toBe(LifecycleState::Archived);

    // Special Projects sits under the root itself. `home` and `root` are not committees.
    expect(importedGroup('special-projects')->parent_id)->toBe($root->id)
        ->and(Group::whereIn('name', ['Home', ''])->exists())->toBeFalse();
});

it('imports each sub-committee as a Group under its committee', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    // The root's own sub-committees are the org's standing committees, under Governance.
    $executive = importedGroup(Group::EXECUTIVE_SLUG);
    expect($executive->name)->toBe('Executive')
        ->and($executive->parent_id)->toBe(importedGroup('governance-operations')->id)
        ->and($executive->kind)->toBe(Kind::StandingCommittee)
        ->and($executive->lifecycle_state)->toBe(LifecycleState::Active);

    // A dead namesake keeps its own Group, with its Legacy id in the slug.
    expect(importedGroup('executive-83')->lifecycle_state)->toBe(LifecycleState::Archived);

    // Elsewhere the committee's slug comes first, and the name loses its stray spaces.
    $education = importedGroup('romwalks-education');
    expect($education->name)->toBe('Education')
        ->and($education->parent_id)->toBe(importedGroup('romwalks')->id)
        ->and($education->kind)->toBe(Kind::WorkingGroup);

    expect(importedGroup('special-projects-palaeo-field-notes')->kind)->toBe(Kind::Project)
        ->and(importedGroup('dmv-hands-on-tours-training')->lifecycle_state)->toBe(LifecycleState::Archived)
        ->and(Group::count())->toBe(35);
});

it('leaves out Legacy\'s Invitations committee, its roster, library and placements', function () {
    // Legacy's `invitation` committee only carried the e-Vite menus; v2 has Invitations of its own.
    LegacyFixture::member(['MemberID' => 10, 'First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::roster('invitation', ['MemberID' => 10, 'Chair' => 1]);
    $topic = LegacyFixture::insert('InfoCategory', ['committee' => 'invitation', 'Name' => 'e-Vite']);
    LegacyFixture::insert('InfoSheet', [
        'committee' => 'invitation', 'Name' => 'How to respond to an Invitation', 'Filename' => 'res/invitation/docs/RSVP menu.pdf',
        'CategoryID' => $topic, 'SubjectID' => 0,
    ]);
    LegacyFixture::applicant(['ID' => 3, 'Status' => 'New', 'First_Name' => 'Ann', 'Last_Name' => 'Applicant', 'Placement' => 'invitation']);

    $this->artisan('legacy:import')->assertSuccessful();

    $run = LegacyImportRun::sole();
    expect(Group::where('slug', 'like', 'invitations%')->exists())->toBeFalse()
        ->and(Group::where('name', 'Invitations')->exists())->toBeFalse()
        ->and(GroupMember::count())->toBe(0)
        ->and(DocumentFolder::count())->toBe(0)
        ->and(Document::count())->toBe(0)
        ->and(Applicant::sole()->placement_group_id)->toBeNull()
        ->and($run->problemsOf('warning'))->toBe([])
        ->and($run->status)->toBe(LegacyImportStatus::Clean);
});

it('reports a sub-committee whose committee is gone as a warning and skips it', function () {
    LegacyFixture::subCommittee(['ID' => 200, 'committee' => 'nosuch', 'Name' => 'Orphans']);

    $this->artisan('legacy:import')->assertSuccessful();

    $run = LegacyImportRun::sole();
    expect(Group::where('name', 'Orphans')->exists())->toBeFalse()
        ->and(Group::count())->toBe(35)
        ->and($run->status)->toBe(LegacyImportStatus::Warnings)
        ->and($run->problemsOf('warning'))->toHaveCount(1)
        ->and($run->problemsOf('warning')[0]['message'])->toContain('Orphans', 'nosuch');
});

it('counts what each run did, and a second run changes nothing', function () {
    $this->artisan('legacy:import')->assertSuccessful();
    $this->artisan('legacy:import')->assertSuccessful();

    [$first, $second] = LegacyImportRun::orderBy('id')->get()->all();

    expect($first->status)->toBe(LegacyImportStatus::Clean)
        ->and($first->counts['groups'])->toBe(['inserted' => 35, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0])
        ->and($first->problems)->toBe([])
        ->and($first->finished_at)->not->toBeNull()
        ->and($second->status)->toBe(LegacyImportStatus::Clean)
        ->and($second->counts['groups'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 35]);
});

it('finds a Group again by its Legacy key and rewrites only what Legacy owns', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    // v2 changes its own columns, and one of Legacy's.
    $docents = importedGroup('docents');
    $docents->update([
        'slug' => 'the-docents',
        'kind' => Kind::WorkingGroup,
        'description' => 'Written in v2.',
        'has_scheduling' => false,
        'display_order' => 77,
        'name' => 'Renamed in v2',
        'parent_id' => importedGroup('friends')->id,
    ]);

    // Legacy renames the committee, switches it off, and moves a sub-committee.
    LegacyFixture::table('Committee')->where('symbol', 'docent')->update(['LongName' => 'ROM Docents', 'Active' => 0]);
    LegacyFixture::table('subCommittee')->where('ID', 81)->update(['committee' => 'docent']);

    $this->artisan('legacy:import')->assertSuccessful();

    $docents->refresh();
    expect($docents->name)->toBe('ROM Docents')
        ->and($docents->parent_id)->toBe(importedGroup('programs')->id)
        ->and($docents->lifecycle_state)->toBe(LifecycleState::Archived)
        ->and($docents->slug)->toBe('the-docents')
        ->and($docents->kind)->toBe(Kind::WorkingGroup)
        ->and($docents->description)->toBe('Written in v2.')
        ->and($docents->has_scheduling)->toBeFalse()
        ->and($docents->display_order)->toBe(77)
        ->and(importedGroup('gallery-interpreters-events')->parent_id)->toBe($docents->id)
        ->and(LegacyImportRun::latest('id')->first()->counts['groups'])
        ->toBe(['inserted' => 0, 'updated' => 2, 'deleted' => 0, 'unchanged' => 33]);
});

it('gives a new Group its v2 settings from Legacy once', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    $reception = importedGroup('reception');
    expect($reception->description)->toBe('Purpose: to support the users of the DMV Centre.')
        ->and($reception->has_scheduling)->toBeTrue()
        ->and($reception->has_meetings)->toBeTrue()
        ->and($reception->display_order)->toBe(32)
        ->and(importedGroup('romtravel')->has_scheduling)->toBeFalse()
        ->and(importedGroup('special-projects')->display_order)->toBe(2);

    // A later change to that Legacy text is not Legacy's to push: the About text is v2's.
    LegacyFixture::table('Committee')->where('symbol', 'reception')->update(['aboutUs' => 'Changed in Legacy.', 'HasSchedule' => 0]);
    $this->artisan('legacy:import')->assertSuccessful();

    expect($reception->refresh()->description)->toBe('Purpose: to support the users of the DMV Centre.')
        ->and($reception->has_scheduling)->toBeTrue();
});

it('marks the seven Friends Groups as taking donors (#1206)', function () {
    $friends = [
        'bishop-white-fea', 'friends-of-the-canadian-collections', 'friends-of-earth-space-fes', 'friends-of-palaeontology-fop',
        'friends-of-global-south-asia-fsa', 'friends-of-textiles-costume', 'les-amis-francophiles',
    ];

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Group::where('takes_donors', true)->orderBy('slug')->pluck('slug')->all())->toBe(collect($friends)->sort()->values()->all());
});

it('leaves Takes donors to v2 once the Group exists (#1206)', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    // A v2 choice on an imported Friends Group, and on another Group.
    importedGroup('bishop-white-fea')->update(['takes_donors' => false]);
    importedGroup('docents')->update(['takes_donors' => true]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedGroup('bishop-white-fea')->takes_donors)->toBeFalse()
        ->and(importedGroup('docents')->takes_donors)->toBeTrue()
        ->and(Group::where('takes_donors', true)->count())->toBe(7);
});

it('does not turn Takes donors on for a Friends Group v2 already has (#1206)', function () {
    $seeded = Group::factory()->program()->create(['slug' => 'bishop-white-fea', 'name' => 'Seeded BW', 'takes_donors' => false]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedGroup('bishop-white-fea')->id)->toBe($seeded->id)
        ->and($seeded->refresh()->takes_donors)->toBeFalse();
});

it('gives a new Group its logo, and none to a Group with no artwork (#1243)', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedGroup('docents')->logo_key)->toBe(GroupLogo::Docents)
        ->and(importedGroup('visitor-wayfinders')->logo_key)->toBe(GroupLogo::VisitorWayfinders)
        ->and(importedGroup('friends-of-earth-space-fes')->logo_key)->toBe(GroupLogo::FriendsOfEarthSpaceFes)
        ->and(importedGroup('romforyou')->logo_key)->toBeNull()
        ->and(importedGroup('special-projects')->logo_key)->toBeNull()
        ->and(importedGroup('programs')->logo_key)->toBeNull()
        ->and(importedGroup('gallery-interpreters-events')->logo_key)->toBeNull();
});

it('uses every Group logo on exactly one committee (#1243)', function () {
    $logos = collect(GroupMap::COMMITTEES)->pluck('logo')->filter();

    expect($logos)->toHaveCount(16)
        ->and($logos->map->value->sort()->values()->all())->toBe(collect(GroupLogo::cases())->map->value->sort()->values()->all());
});

it('leaves the logo to v2 once the Group exists (#1243)', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    importedGroup('docents')->update(['logo_key' => GroupLogo::Romwalks]);
    importedGroup('reception')->update(['logo_key' => null]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedGroup('docents')->logo_key)->toBe(GroupLogo::Romwalks)
        ->and(importedGroup('reception')->logo_key)->toBeNull();
});

it('fills the logo of the Groups imported before logos, once, on deploy (#1243)', function () {
    $docents = Group::factory()->program()->create(['slug' => 'docents', 'logo_key' => null]);
    $wayfinders = Group::factory()->program()->create(['slug' => 'visitor-wayfinders', 'logo_key' => null]);
    $reception = Group::factory()->program()->create(['slug' => 'reception', 'logo_key' => GroupLogo::Romwalks]);
    $romForYou = Group::factory()->program()->create(['slug' => 'romforyou', 'logo_key' => null]);

    (require database_path('migrations/2026_12_23_000100_fill_logo_of_imported_groups.php'))->up();

    expect($docents->refresh()->logo_key)->toBe(GroupLogo::Docents)
        ->and($wayfinders->refresh()->logo_key)->toBe(GroupLogo::VisitorWayfinders)
        ->and($reception->refresh()->logo_key)->toBe(GroupLogo::Romwalks)
        ->and($romForYou->refresh()->logo_key)->toBeNull();
});

it('takes over a Group v2 already has under the committee\'s slug', function () {
    $seeded = Group::factory()->program()->create(['slug' => 'docents', 'name' => 'Seeded Docents', 'logo_key' => 'docents']);
    $records = Group::factory()->standingCommittee()->create(['slug' => 'records', 'name' => 'Seeded Records']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect($seeded->refresh()->name)->toBe('Docents')
        ->and($seeded->parent_id)->toBe(importedGroup('programs')->id)
        ->and($seeded->logo_key)->not->toBeNull()
        ->and($records->refresh()->name)->toBe('Records')
        ->and(Group::count())->toBe(35);
});

it('deletes a Group that Legacy deleted', function () {
    $this->artisan('legacy:import')->assertSuccessful();
    $vetting = importedGroup('dmv-hands-on-tours-vetting');

    LegacyFixture::table('subCommittee')->where('ID', 102)->delete();
    $this->artisan('legacy:import')->assertSuccessful();

    expect(Group::find($vetting->id))->toBeNull()
        ->and(Group::count())->toBe(34)
        ->and(LegacyImportRun::latest('id')->first()->counts['groups'])
        ->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 1, 'unchanged' => 34]);

    // The row is forgotten: a third run has nothing left to delete.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(LegacyImportRun::latest('id')->first()->counts['groups']['deleted'])->toBe(0);
});

it('deletes a Group that was made in v2', function () {
    $this->artisan('legacy:import')->assertSuccessful();
    $born = Group::factory()->create(['parent_id' => importedGroup('docents')->id]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Group::find($born->id))->toBeNull()
        ->and(Group::count())->toBe(35);
});

it('deletes a committee together with its sub-committees', function () {
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    LegacyFixture::table('Committee')->where('symbol', 'walker')->delete();
    LegacyFixture::table('subCommittee')->where('committee', 'walker')->delete();
    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(Group::where('slug', 'like', 'romwalks%')->exists())->toBeFalse()
        ->and(Group::count())->toBe(32);
});

it('rolls back a run that would delete more than 5% of a table', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    // Two of 35 Groups is 5.7%. The same run also carries a rename, which must not land.
    LegacyFixture::table('subCommittee')->whereIn('ID', [102, 103])->delete();
    LegacyFixture::table('Committee')->where('symbol', 'docent')->update(['LongName' => 'ROM Docents']);

    $this->artisan('legacy:import')->assertFailed();

    $run = LegacyImportRun::latest('id')->first();
    expect(Group::count())->toBe(35)
        ->and(importedGroup('docents')->name)->toBe('Docents')
        ->and($run->status)->toBe(LegacyImportStatus::Failed)
        ->and($run->counts)->toBe([])
        ->and($run->problemsOf('error'))->toHaveCount(1)
        ->and($run->problemsOf('error')[0]['message'])->toContain('2 of 35 rows in groups', '--allow-mass-delete');
});

it('lets a mass deletion through with --allow-mass-delete', function () {
    $this->artisan('legacy:import')->assertSuccessful();
    LegacyFixture::table('subCommittee')->whereIn('ID', [102, 103])->delete();

    $this->artisan('legacy:import', ['--allow-mass-delete' => true])->assertSuccessful();

    expect(Group::count())->toBe(33)
        ->and(LegacyImportRun::latest('id')->first()->counts['groups']['deleted'])->toBe(2);
});

it('rolls back a run that throws and keeps the previous data', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    // The committees import, then the sub-committee read throws.
    LegacyFixture::table('Committee')->where('symbol', 'docent')->update(['LongName' => 'ROM Docents']);
    Schema::connection('legacy')->drop('subCommittee');

    $this->artisan('legacy:import')->assertFailed();

    $run = LegacyImportRun::latest('id')->first();
    expect(importedGroup('docents')->name)->toBe('Docents')
        ->and(Group::count())->toBe(35)
        ->and($run->status)->toBe(LegacyImportStatus::Failed)
        ->and($run->finished_at)->not->toBeNull()
        ->and($run->problemsOf('error')[0]['message'])->toContain('subCommittee');
});

it('prints the run report: the counts per table and the problems', function () {
    LegacyFixture::committee(['ID' => 40, 'symbol' => 'newbie', 'Name' => 'New Committee']);

    $exit = Artisan::call('legacy:import');
    $output = Artisan::output();

    expect($exit)->toBe(0)
        ->and($output)->toContain('Legacy import: warnings')
        ->and($output)->toMatch('/\| Table +\| Inserted +\| Updated +\| Deleted +\| Unchanged +\|/')
        ->and($output)->toMatch('/\| groups +\| 36 +\| 0 +\| 0 +\| 0 +\|/')
        ->and($output)->toContain('Warning [groups] Committee "newbie" (ID 40) is not in the Group map');

    // A committee the map does not know still imports, under the root.
    $run = LegacyImportRun::sole();
    expect($run->status)->toBe(LegacyImportStatus::Warnings)
        ->and($run->problemsOf('warning'))->toHaveCount(1)
        ->and(importedGroup('new-committee')->parent_id)->toBe(importedGroup(Group::ROOT_SLUG)->id);
});

it('says that a failed run changed nothing', function () {
    Schema::connection('legacy')->drop('subCommittee');

    $this->artisan('legacy:import')
        ->expectsOutputToContain('Legacy import: failed')
        ->expectsOutputToContain('Rolled back: nothing changed.')
        ->expectsOutputToContain('Error [run] The run threw and rolled back.')
        ->assertFailed();

    expect(Group::count())->toBe(0);
});

it('turns every warning into an error with --final', function () {
    LegacyFixture::committee(['ID' => 40, 'symbol' => 'newbie', 'Name' => 'New Committee']);

    $this->artisan('legacy:import', ['--final' => true])
        ->expectsOutputToContain('Error [groups] Committee "newbie" (ID 40) is not in the Group map')
        ->assertFailed();

    $run = LegacyImportRun::sole();
    expect($run->status)->toBe(LegacyImportStatus::Errors)
        ->and($run->final)->toBeTrue()
        ->and($run->problemsOf('warning'))->toBe([])
        ->and($run->problemsOf('error'))->toHaveCount(1);
});

it('imports a Group again when v2 deleted its row', function () {
    $this->artisan('legacy:import')->assertSuccessful();
    importedGroup('dmv-hands-on-tours-vetting')->delete();

    $this->artisan('legacy:import')->assertSuccessful();

    expect(importedGroup('dmv-hands-on-tours-vetting')->name)->toBe('Vetting')
        ->and(LegacyImportRun::latest('id')->first()->counts['groups'])
        ->toBe(['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 34]);
});
