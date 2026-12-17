<?php

use App\Enums\InvitationState;
use App\Enums\LegacyImportStatus;
use App\Enums\Reply;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\LegacyImportRun;
use App\Models\Member;
use App\Models\Option;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Fixtures\LegacyFixture;

/*
 * Invitations in the nightly Legacy import (spec #1114, #1128), tested through `legacy:import`
 * on the fixture Legacy schema ({@see LegacyFixture}). Only Invitations whose event is today or
 * later import, with their Options and their guest list and replies.
 */

beforeEach(function () {
    LegacyFixture::createTables();
    LegacyFixture::seedOrg();

    // 10 March 2027, mid-morning at the museum.
    $this->travelTo(Carbon::parse('2027-03-10 10:00', config('app.org_timezone')));
});

/** The latest run's report. */
function invitationImportRun(): LegacyImportRun
{
    return LegacyImportRun::latest('id')->firstOrFail();
}

/**
 * The messages of the latest run's problems at that level, for one area.
 *
 * @return list<string>
 */
function invitationImportProblems(string $level, string $area): array
{
    return array_values(array_column(
        array_filter(invitationImportRun()->problemsOf($level), fn (array $problem) => $problem['area'] === $area),
        'message',
    ));
}

function invitationGuest(Invitation $invitation, string $lastName): ?Guest
{
    return $invitation->guests()->where('member_id', Member::where('last_name', $lastName)->sole()->id)->first();
}

/** @return list<string> the names of the Options a Guest chose */
function chosenOptions(Guest $guest): array
{
    return $guest->options()->orderBy('name')->pluck('name')->all();
}

it('imports an Invitation from today on with its Options, guest list and replies', function () {
    $host = LegacyFixture::member(['First_Name' => 'Hana', 'Last_Name' => 'Host']);
    $ada = LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    $bea = LegacyFixture::member(['First_Name' => 'Bea', 'Last_Name' => 'Curie']);
    $cy = LegacyFixture::member(['First_Name' => 'Cy', 'Last_Name' => 'Darwin']);
    $dee = LegacyFixture::member(['First_Name' => 'Dee', 'Last_Name' => 'Euler']);

    $event = LegacyFixture::invitation([
        'Name' => ' Holiday lunch ', 'startdate' => '2027-03-20', 'starttime' => '12:30:00', 'endtime' => '14:00:00',
        'comments' => "Join us.\nBring a friend.", 'visible' => 1, 'MaxInvitees' => 30,
        'event1' => 'Gallery tour', 'event2' => 'Dinner', 'CreatorID' => $host,
    ]);
    LegacyFixture::invite($event, $ada);
    LegacyFixture::invite($event, $bea);
    LegacyFixture::invite($event, $cy);
    LegacyFixture::reply($event, $ada, ['eventok' => 1, 'event2ok' => 1]);
    LegacyFixture::reply($event, $bea, ['eventok' => 0]);
    // A Guest the Host added without inviting: Legacy writes only the reply.
    LegacyFixture::reply($event, $dee, ['eventok' => 1, 'event1ok' => 1, 'event2ok' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    $invitation = Invitation::sole();
    expect($invitation->name)->toBe('Holiday lunch')
        ->and($invitation->host->last_name)->toBe('Host')
        ->and($invitation->date->toDateString())->toBe('2027-03-20')
        ->and($invitation->start_time)->toBe('12:30')
        ->and($invitation->end_time)->toBe('14:00')
        ->and($invitation->description)->toBe("Join us.\nBring a friend.")
        ->and($invitation->guest_limit)->toBe(30)
        ->and($invitation->state)->toBe(InvitationState::Open)
        ->and($invitation->options()->orderBy('id')->pluck('name')->all())->toBe(['Gallery tour', 'Dinner'])
        ->and($invitation->guests()->count())->toBe(4)
        ->and(invitationGuest($invitation, 'Byron')->reply)->toBe(Reply::Accepted)
        ->and(chosenOptions(invitationGuest($invitation, 'Byron')))->toBe(['Dinner'])
        ->and(invitationGuest($invitation, 'Curie')->reply)->toBe(Reply::Declined)
        ->and(invitationGuest($invitation, 'Darwin')->reply)->toBe(Reply::NoReply)
        ->and(chosenOptions(invitationGuest($invitation, 'Euler')))->toBe(['Dinner', 'Gallery tour'])
        ->and(invitationImportRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(invitationImportRun()->counts['invitations'])->toBe(['inserted' => 1, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0])
        ->and(invitationImportRun()->counts['options'])->toBe(['inserted' => 2, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0])
        ->and(invitationImportRun()->counts['guests'])->toBe(['inserted' => 4, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0])
        ->and(invitationImportRun()->counts['guest_option'])->toBe(['inserted' => 3, 'updated' => 0, 'deleted' => 0, 'unchanged' => 0]);

    // A run straight after changes nothing.
    $this->artisan('legacy:import')->assertSuccessful();
    expect(invitationImportRun()->counts['invitations'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 1])
        ->and(invitationImportRun()->counts['options'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 2])
        ->and(invitationImportRun()->counts['guests'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 4])
        ->and(invitationImportRun()->counts['guest_option'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 0, 'unchanged' => 3]);
});

it('imports only Invitations whose event is today or later, and not one Legacy deleted', function () {
    $host = LegacyFixture::member(['First_Name' => 'Hana', 'Last_Name' => 'Host']);
    LegacyFixture::invitation(['Name' => 'Yesterday', 'startdate' => '2027-03-09', 'CreatorID' => $host]);
    LegacyFixture::invitation(['Name' => 'Today', 'startdate' => '2027-03-10', 'CreatorID' => $host]);
    LegacyFixture::invitation(['Name' => 'Next week', 'startdate' => '2027-03-17', 'CreatorID' => $host]);
    LegacyFixture::invitation(['Name' => 'Deleted', 'startdate' => '2027-03-17', 'CreatorID' => $host, 'Active' => 0]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Invitation::orderBy('date')->pluck('name')->all())->toBe(['Today', 'Next week'])
        ->and(Invitation::where('name', 'Today')->sole()->state)->toBe(InvitationState::Draft)
        ->and(Invitation::where('name', 'Today')->sole()->guest_limit)->toBeNull()
        ->and(Option::count())->toBe(0);
});

it('removes an Invitation that passes its date, or that Legacy deletes, on a later run', function () {
    $host = LegacyFixture::member(['First_Name' => 'Hana', 'Last_Name' => 'Host']);
    $ada = LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    $today = LegacyFixture::invitation(['Name' => 'Today', 'startdate' => '2027-03-10', 'event1' => 'Tea', 'CreatorID' => $host]);
    $cancelled = LegacyFixture::invitation(['Name' => 'Cancelled', 'startdate' => '2027-04-01', 'CreatorID' => $host]);
    LegacyFixture::invitation(['Name' => 'Later', 'startdate' => '2027-04-01', 'CreatorID' => $host]);
    LegacyFixture::invite($today, $ada);
    LegacyFixture::reply($today, $ada, ['eventok' => 1, 'event1ok' => 1]);
    LegacyFixture::invite($cancelled, $ada);
    $this->artisan('legacy:import')->assertSuccessful();
    expect(Invitation::count())->toBe(3);

    // Legacy's delete switches the row off. The next day, "Today" has passed.
    LegacyFixture::table('invitationEvents')->where('ID', $cancelled)->update(['Active' => 0]);
    $this->travel(1)->day();

    // No --allow-mass-delete: two of three Invitations going is expected, not a broken read.
    $this->artisan('legacy:import')->assertSuccessful();

    expect(Invitation::withTrashed()->pluck('name')->all())->toBe(['Later'])
        ->and(Guest::count())->toBe(0)
        ->and(Option::count())->toBe(0)
        ->and(DB::table('guest_option')->count())->toBe(0)
        ->and(invitationImportRun()->status)->toBe(LegacyImportStatus::Clean)
        ->and(invitationImportRun()->counts['invitations'])->toBe(['inserted' => 0, 'updated' => 0, 'deleted' => 2, 'unchanged' => 1])
        ->and(invitationImportRun()->counts['guests']['deleted'])->toBe(2)
        ->and(invitationImportRun()->counts['options']['deleted'])->toBe(1)
        ->and(invitationImportRun()->counts['guest_option']['deleted'])->toBe(1);
});

it('stops at the deletion brake when most chosen Options would go', function () {
    $host = LegacyFixture::member(['First_Name' => 'Hana', 'Last_Name' => 'Host']);
    $event = LegacyFixture::invitation(['Name' => 'Lunch', 'startdate' => '2027-03-20', 'event1' => 'Tea', 'CreatorID' => $host]);

    foreach (['Byron', 'Curie'] as $lastName) {
        $guest = LegacyFixture::member(['First_Name' => 'Guest', 'Last_Name' => $lastName]);
        LegacyFixture::invite($event, $guest);
        LegacyFixture::reply($event, $guest, ['eventok' => 1, 'event1ok' => 1]);
    }

    $this->artisan('legacy:import')->assertSuccessful();
    expect(DB::table('guest_option')->count())->toBe(2);

    LegacyFixture::table('invitationSchedule')->update(['event1ok' => 0]);

    $this->artisan('legacy:import')->assertFailed();

    expect(DB::table('guest_option')->count())->toBe(2)
        ->and(invitationImportRun()->status)->toBe(LegacyImportStatus::Failed)
        ->and(invitationImportProblems('error', 'run')[0])->toStartWith('The run would delete 2 of 2 rows in guest_option');

    $this->artisan('legacy:import --allow-mass-delete')->assertSuccessful();

    expect(DB::table('guest_option')->count())->toBe(0)
        ->and(invitationImportRun()->counts['guest_option']['deleted'])->toBe(2);
});

it('puts back a v2 change to an imported Invitation and drops what v2 added to it', function () {
    $host = LegacyFixture::member(['First_Name' => 'Hana', 'Last_Name' => 'Host']);
    $ada = LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::member(['First_Name' => 'Bea', 'Last_Name' => 'Curie']);
    $event = LegacyFixture::invitation(['Name' => 'Lunch', 'startdate' => '2027-03-20', 'event1' => 'Tour', 'visible' => 1, 'CreatorID' => $host]);
    // Enough Guests and choices that one going is not a mass delete.
    foreach (range(1, 25) as $i) {
        $guest = LegacyFixture::member(['First_Name' => "Guest{$i}", 'Last_Name' => "Guest{$i}"]);
        LegacyFixture::invite($event, $guest);
        LegacyFixture::reply($event, $guest, ['eventok' => 1, 'event1ok' => 1]);
    }
    LegacyFixture::invite($event, $ada);
    $this->artisan('legacy:import')->assertSuccessful();

    $invitation = Invitation::sole();
    $invitation->update(['name' => 'Renamed in v2']);
    $invitation->moveToDraft();
    $invitation->setReplyFor(Member::where('last_name', 'Byron')->sole(), Reply::Accepted, [Option::sole()->id]);
    $invitation->addGuests(Member::where('last_name', 'Curie')->get());
    $invitation->delete();

    $this->artisan('legacy:import')->assertSuccessful();

    $invitation = Invitation::sole();
    expect($invitation->name)->toBe('Lunch')
        ->and($invitation->state)->toBe(InvitationState::Open)
        ->and($invitation->trashed())->toBeFalse()
        ->and(invitationGuest($invitation, 'Byron')->reply)->toBe(Reply::NoReply)
        ->and(chosenOptions(invitationGuest($invitation, 'Byron')))->toBe([])
        ->and(invitationGuest($invitation, 'Curie'))->toBeNull()
        ->and(invitationImportRun()->counts['guests']['deleted'])->toBe(1)
        ->and(invitationImportRun()->counts['guest_option']['deleted'])->toBe(1);
});

it('reports an Invitation whose Host, or a Guest whose Member, Legacy does not have', function () {
    $host = LegacyFixture::member(['First_Name' => 'Hana', 'Last_Name' => 'Host']);
    $ada = LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    LegacyFixture::invitation(['Name' => 'Orphan', 'startdate' => '2027-03-20', 'CreatorID' => 999]);
    $event = LegacyFixture::invitation(['Name' => 'Lunch', 'startdate' => '2027-03-20', 'CreatorID' => $host]);
    LegacyFixture::invite($event, $ada);
    LegacyFixture::invite($event, 998);
    LegacyFixture::reply($event, 997, ['eventok' => 1]);

    $this->artisan('legacy:import')->assertSuccessful();

    expect(Invitation::pluck('name')->all())->toBe(['Lunch'])
        ->and(Guest::count())->toBe(1)
        ->and(invitationImportRun()->status)->toBe(LegacyImportStatus::Warnings)
        ->and(invitationImportProblems('warning', 'invitations'))->toBe(['1 invitationEvents row points at Members Legacy does not have (MemberIDs 999): not imported.'])
        ->and(invitationImportProblems('warning', 'guests'))->toBe(['2 invitationGuestList and invitationSchedule rows point at Members Legacy does not have (MemberIDs 997, 998): not imported.']);
});

it('deletes a Member who hosts an Invitation made in v2', function () {
    $host = LegacyFixture::member(['First_Name' => 'Hana', 'Last_Name' => 'Host']);
    LegacyFixture::member(['First_Name' => 'Ada', 'Last_Name' => 'Byron']);
    $this->artisan('legacy:import')->assertSuccessful();

    Invitation::factory()->for(Member::where('last_name', 'Host')->sole(), 'host')->create(['date' => '2027-03-20']);
    LegacyFixture::table('Members')->where('MemberID', $host)->delete();

    $this->artisan('legacy:import --allow-mass-delete')->assertSuccessful();

    expect(Member::pluck('last_name')->all())->toBe(['Byron'])
        ->and(Invitation::withTrashed()->count())->toBe(0);
});
