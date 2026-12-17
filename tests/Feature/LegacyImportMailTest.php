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
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();

    // The Support-operator and the President are Legacy Members: a run deletes a Member made in
    // v2. The markers are v2's, granted after the first import, and each later run keeps them.
    LegacyFixture::member(['MemberID' => 1, 'First_Name' => 'Olive', 'Last_Name' => 'Operator', 'EMail' => 'operator@dmv.test']);
    LegacyFixture::member(['MemberID' => 2, 'First_Name' => 'Pru', 'Last_Name' => 'President', 'EMail' => 'president@dmv.test']);
    $this->artisan('legacy:import')->assertSuccessful();

    Member::where('email', 'operator@dmv.test')->sole()->forceFill(['support_operator' => true])->save();
    Member::where('email', 'president@dmv.test')->sole()->forceFill(['super_tier' => true])->save();

    Mail::fake();
});

/** The run under test: the one after the first import. */
function reportedRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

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
        && $mail->run->is(reportedRun()));
});

/** Two people's sign-in rows that share an email: an error, and the run still commits. */
function shareAnEmail(string $email): void
{
    LegacyFixture::member(['MemberID' => 3, 'First_Name' => 'Lee', 'Last_Name' => 'One', 'EMail' => $email]);
    LegacyFixture::member(['MemberID' => 4, 'First_Name' => 'Kim', 'Last_Name' => 'Two', 'EMail' => $email]);
}

it('mails the Support-operator when a run commits with errors', function () {
    shareAnEmail('lees@example.com');

    $this->artisan('legacy:import')->assertFailed();

    Mail::assertSent(LegacyImportReport::class, fn (LegacyImportReport $mail) => $mail->hasTo('operator@dmv.test'));
});

it('mails a warning that --final made an error', function () {
    LegacyFixture::committee(['ID' => 40, 'symbol' => 'newbie', 'Name' => 'New Committee']);

    $this->artisan('legacy:import', ['--final' => true])->assertFailed();

    Mail::assertSent(LegacyImportReport::class, 1);
});

it('says how the run ended, what changed and each problem', function () {
    shareAnEmail('lee*bold*@example.com');
    $this->artisan('legacy:import')->assertFailed();

    $run = reportedRun();
    $mail = new LegacyImportReport($run);

    $mail->assertHasSubject("Legacy import: run {$run->id} has errors");
    $mail->assertSeeInOrderInHtml(['finished with errors', 'groups', '36', 'members', 'lee*bold*@example.com', 'MemberIDs 3, 4']);
});

it('says that a failed run rolled back', function () {
    Schema::connection('legacy')->drop('subCommittee');
    $this->artisan('legacy:import')->assertFailed();

    $run = reportedRun();
    $mail = new LegacyImportReport($run);

    $mail->assertHasSubject("Legacy import: run {$run->id} failed");
    $mail->assertSeeInHtml('rolled back');
    $mail->assertSeeInHtml('The run threw and rolled back.');
});

it('writes to a French-speaking Support-operator in French', function () {
    Schema::connection('legacy')->drop('subCommittee');
    $this->artisan('legacy:import')->assertFailed();

    $run = reportedRun();
    $mail = (new LegacyImportReport($run))->locale('fr');

    $mail->assertHasSubject("Importation de l’ancien site : l’exécution {$run->id} a échoué");
});
