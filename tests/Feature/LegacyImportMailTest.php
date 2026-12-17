<?php

use App\Mail\LegacyImportReport;
use App\Models\LegacyImportRun;
use App\Models\Member;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Tests\Fixtures\LegacyFixture;

/*
 * The Legacy import's mail (spec #1114, #1121): the Support-operator hears about a run only when
 * it failed or has errors. A clean night, or one with warnings only, is silent.
 */

beforeEach(function () {
    Mail::fake();
    LegacyFixture::createGroupTables();
    LegacyFixture::seedOrg();

    $this->operator = Member::factory()->operator()->create(['email' => 'operator@dmv.test']);
    Member::factory()->superTier()->create(['email' => 'president@dmv.test']);
});

it('sends nothing after a clean run', function () {
    $this->artisan('legacy:import')->assertSuccessful();

    Mail::assertNothingSent();
});

it('sends nothing after a run with warnings only', function () {
    LegacyFixture::committee(['ID' => 40, 'symbol' => 'newbie', 'Name' => 'New Committee']);

    $this->artisan('legacy:import')->assertSuccessful();

    Mail::assertNothingSent();
});

it('mails the Support-operator, and nobody else, when a run fails', function () {
    Schema::connection('legacy')->drop('subCommittee');

    $this->artisan('legacy:import')->assertFailed();

    Mail::assertSentCount(1);
    Mail::assertSent(LegacyImportReport::class, fn (LegacyImportReport $mail) => $mail->hasTo('operator@dmv.test')
        && $mail->run->is(LegacyImportRun::sole()));
});

it('mails the Support-operator when a run commits with errors', function () {
    LegacyFixture::subCommittee(['ID' => 200, 'committee' => 'nosuch', 'Name' => 'Orphans']);

    $this->artisan('legacy:import')->assertFailed();

    Mail::assertSent(LegacyImportReport::class, fn (LegacyImportReport $mail) => $mail->hasTo('operator@dmv.test'));
});

it('mails a warning that --final made an error', function () {
    LegacyFixture::committee(['ID' => 40, 'symbol' => 'newbie', 'Name' => 'New Committee']);

    $this->artisan('legacy:import', ['--final' => true])->assertFailed();

    Mail::assertSent(LegacyImportReport::class, 1);
});

it('says how the run ended, what changed and each problem', function () {
    LegacyFixture::subCommittee(['ID' => 200, 'committee' => 'nosuch', 'Name' => 'Orphans *bold*']);
    $this->artisan('legacy:import')->assertFailed();

    $run = LegacyImportRun::sole();
    $mail = new LegacyImportReport($run);

    $mail->assertHasSubject("Legacy import: run {$run->id} has errors");
    $mail->assertSeeInOrderInHtml(['finished with errors', 'groups', '36', 'Sub-committee', 'Orphans *bold*', 'nosuch']);
});

it('says that a failed run rolled back', function () {
    Schema::connection('legacy')->drop('subCommittee');
    $this->artisan('legacy:import')->assertFailed();

    $run = LegacyImportRun::sole();
    $mail = new LegacyImportReport($run);

    $mail->assertHasSubject("Legacy import: run {$run->id} failed");
    $mail->assertSeeInHtml('rolled back');
    $mail->assertSeeInHtml('The run threw and rolled back.');
});

it('writes to a French-speaking Support-operator in French', function () {
    Schema::connection('legacy')->drop('subCommittee');
    $this->artisan('legacy:import')->assertFailed();

    $run = LegacyImportRun::sole();
    $mail = (new LegacyImportReport($run))->locale('fr');

    $mail->assertHasSubject("Importation de l’ancien site : l’exécution {$run->id} a échoué");
});
