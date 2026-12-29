<?php

use App\Enums\LegacyImportStatus;
use App\Enums\PostAudience;
use App\Models\FlashMessage;
use App\Models\LegacyImportRun;
use App\Models\Member;
use Illuminate\Support\Facades\Date;
use Tests\Fixtures\LegacyFixture;

/*
 * Flash Messages in the nightly Legacy import (spec #1114, #1136, ADR-0043 §6), tested through
 * `legacy:import` on the fixture Legacy schema ({@see LegacyFixture}).
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();
    // 21:00 in Toronto on 18 December 2026: already the 19th in UTC.
    Date::setTestNow('2026-12-19 02:00:00');
});

/** The latest run's report. */
function flashImportRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

/**
 * The messages of the latest run's warnings for one area.
 *
 * @return list<string>
 */
function flashImportWarnings(string $area = 'flash_messages'): array
{
    return array_values(array_column(
        array_filter(flashImportRun()->problemsOf('warning'), fn (array $problem) => $problem['area'] === $area),
        'message',
    ));
}

/** The last names of the Members who have a message hidden, sorted. */
function flashHiddenBy(FlashMessage $message): array
{
    return $message->hiddenBy()->orderBy('last_name')->pluck('last_name')->all();
}

it('imports the Flash Messages that are still showing', function () {
    LegacyFixture::member(['First_Name' => 'Libby', 'Last_Name' => 'Masters']);
    LegacyFixture::flashMessage([
        'Message' => "Shifts are posted.\nPlease sign up & come.\r\n\r\nThank you",
        'Expiry_Date' => '2026-12-18',
        'createdat' => '2026-12-10 15:30:00',
        'createdby' => 'Libby Masters',
    ]);
    LegacyFixture::flashMessage(['committee' => 'docent', 'Message' => 'Docents only', 'Expiry_Date' => '2026-12-31', 'createdby' => 'Libby Masters']);
    LegacyFixture::flashMessage(['Message' => 'Expired', 'Expiry_Date' => '2026-12-17']);
    LegacyFixture::flashMessage(['Message' => 'Deleted', 'Active' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(FlashMessage::count())->toBe(2);

    $all = FlashMessage::where('audience', PostAudience::AllMembers)->sole();
    expect($all->group_id)->toBeNull()
        ->and($all->author->last_name)->toBe('Masters')
        ->and($all->body)->toBe('<p>Shifts are posted.<br>Please sign up &amp; come.</p><p>Thank you</p>')
        ->and($all->ends_on->toDateString())->toBe('2026-12-18')
        ->and($all->ended_at)->toBeNull()
        ->and($all->created_at->toDateTimeString())->toBe('2026-12-10 15:30:00');

    $docents = FlashMessage::where('audience', PostAudience::Group)->sole();
    expect($docents->group->slug)->toBe('docents')
        ->and($docents->body)->toBe('<p>Docents only</p>')
        ->and(flashImportRun()->status)->toBe(LegacyImportStatus::Clean);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(flashImportRun()->counts['flash_messages'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2]);
});

it('hides a message from the Members who pressed OK as often as it asks', function () {
    foreach (['Atonce' => 1, 'Belowit' => 2, 'Reached' => 3, 'Wellover' => 9] as $name => $readings) {
        $ids[$name] = LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => $name]);
    }
    LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Neverread']);

    $thrice = LegacyFixture::flashMessage(['Message' => 'Asks for three', 'OKsRequired' => 3]);
    $once = LegacyFixture::flashMessage(['Message' => 'Asks for one', 'OKsRequired' => 1]);
    $expired = LegacyFixture::flashMessage(['Message' => 'Expired', 'Expiry_Date' => '2026-12-01']);
    LegacyFixture::flashReadings($thrice, $ids['Atonce'], 1);
    LegacyFixture::flashReadings($thrice, $ids['Belowit'], 2);
    LegacyFixture::flashReadings($thrice, $ids['Reached'], 3);
    LegacyFixture::flashReadings($thrice, $ids['Wellover'], 9);
    LegacyFixture::flashReadings($once, $ids['Atonce'], 1);
    LegacyFixture::flashReadings($expired, $ids['Atonce'], 1);
    // A Member Legacy has since deleted.
    LegacyFixture::flashReadings($once, 999, 1);

    $this->artisan('legacy:import')->assertSuccessful();

    $asksThree = FlashMessage::where('body', '<p>Asks for three</p>')->sole();
    $asksOne = FlashMessage::where('body', '<p>Asks for one</p>')->sole();
    expect(flashHiddenBy($asksThree))->toBe(['Reached', 'Wellover'])
        ->and(flashHiddenBy($asksOne))->toBe(['Atonce'])
        ->and(flashImportRun()->counts['flash_message_hidden'])->toBe(['inserted' => 3, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0])
        ->and(flashImportWarnings('flash_message_hidden'))->toBe(['1 MembersAlertToMember row points at Members Legacy does not have (MemberIDs 999): not imported.']);

    // Legacy is the record: a third OK hides it, and a hide or an Undo made in v2 is put back.
    LegacyFixture::table('MembersAlertToMember')->where('MemberID', $ids['Belowit'])->update(['Readings' => 3]);
    $asksOne->hiddenBy()->attach(Member::where('last_name', 'Neverread')->sole());
    $asksThree->hiddenBy()->detach(Member::where('last_name', 'Reached')->sole());

    $this->artisan('legacy:import')->assertSuccessful();

    expect(flashHiddenBy($asksThree))->toBe(['Belowit', 'Reached', 'Wellover'])
        ->and(flashHiddenBy($asksOne))->toBe(['Atonce'])
        ->and(flashImportRun()->counts['flash_message_hidden'])->toBe(['inserted' => 2, 'updated' => 0, 'deleted' => 1, 'unchanged' => 2]);
});

it('removes a message once it expires, ends in Legacy, or was written in v2, without the deletion brake', function () {
    $reader = LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    $expires = LegacyFixture::flashMessage(['Message' => 'Expires', 'Expiry_Date' => '2026-12-18']);
    $ended = LegacyFixture::flashMessage(['Message' => 'Ended']);
    LegacyFixture::flashMessage(['Message' => 'Kept']);
    LegacyFixture::flashReadings($expires, $reader, 1);
    LegacyFixture::flashReadings($ended, $reader, 1);
    $this->artisan('legacy:import')->assertSuccessful();
    expect(FlashMessage::count())->toBe(3);

    // The next night: one is past its date, Legacy's Delete switched one off, a tester wrote one.
    $this->travel(1)->day();
    LegacyFixture::table('MembersAlert')->where('ID', $ended)->update(['Active' => 0]);
    FlashMessage::factory()->create(['author_id' => Member::sole()->id, 'body' => '<p>Written in v2</p>']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(FlashMessage::pluck('body')->all())->toBe(['<p>Kept</p>'])
        ->and(flashImportRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(flashImportRun()->counts['flash_messages'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 3, 'unchanged' => 1])
        ->and(flashImportRun()->counts['flash_message_hidden']['deleted'])->toBe(2);

    // A date moved forward in Legacy brings the message back.
    LegacyFixture::table('MembersAlert')->where('ID', $expires)->update(['Expiry_Date' => '2026-12-31']);
    $this->artisan('legacy:import')->assertSuccessful();
    expect(FlashMessage::pluck('body')->sort()->values()->all())->toBe(['<p>Expires</p>', '<p>Kept</p>']);
});

it('stops at the deletion brake when Legacy loses its messages', function () {
    LegacyFixture::flashMessage(['Message' => 'Still showing']);
    $this->artisan('legacy:import')->assertSuccessful();

    LegacyFixture::table('MembersAlert')->delete();

    $this->artisan('legacy:import')->assertFailed();

    expect(FlashMessage::count())->toBe(1)
        ->and(flashImportRun()->status)->toBe(LegacyImportStatus::Failed);
});

it('leaves out a message with no text or an unknown committee, with a warning', function () {
    $edited = LegacyFixture::flashMessage(['Message' => 'Edited to a picture']);
    LegacyFixture::flashMessage(['committee' => 'nosuch', 'Message' => 'To nobody']);
    LegacyFixture::flashMessage(['Message' => 'Kept']);
    $this->artisan('legacy:import')->assertSuccessful();

    expect(FlashMessage::count())->toBe(2)
        ->and(flashImportWarnings())->toBe(['1 MembersAlert row sent to a committee v2 has no Group for (IDs 2 "nosuch"): not imported.']);

    // One already imported goes too, and does not trip the deletion brake.
    LegacyFixture::table('MembersAlert')->where('ID', $edited)->update(['Message' => '<img src="poster.png">']);
    $this->artisan('legacy:import')->assertSuccessful();

    expect(FlashMessage::pluck('body')->all())->toBe(['<p>Kept</p>'])
        ->and(flashImportWarnings())->toContain('1 MembersAlert row with no text (IDs 1): not imported.');
});

it('gives a message no author when no one Member has the name it is signed with', function () {
    LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::flashMessage(['createdby' => 'Ada Byron']);
    LegacyFixture::flashMessage(['createdby' => 'Nobody Known']);
    LegacyFixture::flashMessage(['createdby' => '']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(FlashMessage::pluck('author_id')->all())->toBe([null, null, null])
        ->and(flashImportWarnings())->toBe(['2 MembersAlert rows signed with a name no one Member has (IDs 1, 2): signed as the DMV.']);
});

it('sanitises HTML typed into a message', function () {
    LegacyFixture::flashMessage(['Message' => '<b onclick="x()">Volunteer Week</b><br><img src="a.png"><script>alert(1)</script>']);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(FlashMessage::sole()->body)->toBe('<p><b>Volunteer Week</b><br></p>');
});
