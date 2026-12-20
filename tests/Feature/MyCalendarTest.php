<?php

use App\Enums\InvitationState;
use App\Enums\LifecycleState;
use App\Enums\MembershipStatus;
use App\Enums\ParticipantType;
use App\Enums\Reply;
use App\Enums\Role;
use App\Enums\ShiftAudience;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Guest;
use App\Models\Invitation;
use App\Models\Meeting;
use App\Models\MeetingParticipant;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftKind;
use App\Models\SignUp;
use App\Models\Tour;
use App\Support\Flags\Rollout;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * My Calendar (spec #898, ticket #1044): one Member's Sign-ups across every Group, a month at a
 * time, as an Agenda. Times are stored UTC and the org clock is America/Toronto, so a fixed clock
 * set in UTC reads four hours earlier at the museum in the autumn.
 */
function myCalendarNow(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-09-10 16:00');
}

/** A scheduling Group with the given name and slug, listed org-wide. */
function myCalendarGroup(string $name, string $slug, array $attributes = []): Group
{
    return Group::factory()->program()->publicListing()->create(['name' => $name, 'slug' => $slug, ...$attributes]);
}

/** Make the Member a Full member of the Group. */
function myCalendarJoin(Member $member, Group $group): void
{
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id, 'status' => MembershipStatus::Full]);
}

/** The Group's published Schedule covering August to October 2026, made once. */
function myCalendarSchedule(Group $group): Schedule
{
    return Schedule::query()->where('group_id', $group->id)->first()
        ?? Schedule::factory()->published()->create(['group_id' => $group->id, 'starts_on' => '2026-08-01', 'ends_on' => '2026-10-31']);
}

/**
 * Seat the Member on a three-hour Shift starting at the given UTC time.
 *
 * @param  array<string, mixed>  $shift  Shift attributes to override
 * @param  array<string, mixed>  $signUp  Sign-up attributes to override
 */
function myCalendarSignUp(Member $member, Group $group, string $startsAt, array $shift = [], array $signUp = []): Shift
{
    $starts = CarbonImmutable::parse($startsAt);
    $made = Shift::factory()->create([
        'schedule_id' => myCalendarSchedule($group)->id,
        'starts_at' => $starts,
        'ends_at' => $starts->addHours(3),
        ...$shift,
    ]);
    SignUp::factory()->create(['shift_id' => $made->id, 'member_id' => $member->id, ...$signUp]);

    return $made;
}

it('renders My Calendar for the org\'s current month', function () {
    $this->travelTo(myCalendarNow());

    $this->actingAs(Member::factory()->create())
        ->get('/calendar')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('MyCalendar')
            ->where('month', ['year' => 2026, 'month' => 9])
            ->where('today', '2026-09-10')
            ->where('opensOn', '2026-09-10')
            ->has('entries', 0));
});

it('lists the month\'s Sign-ups from two Groups by start, each with its Group, kind and Tour', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    $reception = myCalendarGroup('Reception', 'reception');
    myCalendarJoin($member, $docents);
    myCalendarJoin($member, $reception);
    $desk = ShiftKind::factory()->create(['group_id' => $reception->id, 'name' => 'Front desk']);
    $tour = Tour::factory()->create(['group_id' => $docents->id, 'name' => 'Dinosaurs']);

    myCalendarSignUp($member, $docents, '2026-09-20 14:00');
    $first = myCalendarSignUp($member, $reception, '2026-09-12 14:00', ['shift_kind_id' => $desk->id]);
    $second = myCalendarSignUp($member, $docents, '2026-09-15 14:00', signUp: ['tour_id' => $tour->id]);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 3)
            ->where('entries.0', [
                'kind' => 'sign_up',
                'id' => $first->signUps()->first()->id,
                'starts_at' => '2026-09-12T14:00:00+00:00',
                'ends_at' => '2026-09-12T17:00:00+00:00',
                'title' => 'Reception',
                'href' => '/groups/reception/scheduling/'.$first->schedule_id,
                'is_past' => false,
                'group' => 'Reception',
                'shift_kind' => 'Front desk',
                'tour' => null,
            ])
            ->where('entries.1.group', 'Docents')
            ->where('entries.1.href', '/groups/docents/scheduling/'.$second->schedule_id)
            ->where('entries.1.shift_kind', null)
            ->where('entries.1.tour', 'Dinosaurs')
            ->where('entries.2.starts_at', '2026-09-20T14:00:00+00:00'));
});

it('keeps to the org\'s month, read on the museum\'s clock', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    myCalendarJoin($member, $docents);
    // 23:00 on August 31 at the museum, already September in UTC.
    myCalendarSignUp($member, $docents, '2026-09-01 03:00');
    // 22:00 on September 30 at the museum, already October in UTC.
    myCalendarSignUp($member, $docents, '2026-10-01 02:00');
    // Midnight on September 1 at the museum.
    myCalendarSignUp($member, $docents, '2026-09-01 04:00');
    myCalendarSignUp($member, $docents, '2026-10-02 14:00');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 2)
            ->where('entries.0.starts_at', '2026-09-01T04:00:00+00:00')
            ->where('entries.1.starts_at', '2026-10-01T02:00:00+00:00'));
});

it('opens on the museum\'s month near a month boundary', function () {
    // 22:00 on September 30 at the museum, already October 1 in UTC.
    $this->travelTo(CarbonImmutable::parse('2026-10-01 02:00'));

    $this->actingAs(Member::factory()->create())
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', ['year' => 2026, 'month' => 9])
            ->where('today', '2026-09-30')
            ->where('opensOn', '2026-09-30'));
});

it('steps to a month far in the future, read on the museum\'s clock', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    myCalendarJoin($member, $docents);
    $later = Schedule::factory()->published()->create(['group_id' => $docents->id, 'starts_on' => '2031-03-01', 'ends_on' => '2031-04-30']);
    // 23:00 on March 31 at the museum, already April in UTC.
    myCalendarSignUp($member, $docents, '2031-04-01 03:00', ['schedule_id' => $later->id]);
    myCalendarSignUp($member, $docents, '2031-03-15 14:00', ['schedule_id' => $later->id]);
    myCalendarSignUp($member, $docents, '2031-04-02 14:00', ['schedule_id' => $later->id]);

    $this->actingAs($member)
        ->get('/calendar?month=203103')
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', ['year' => 2031, 'month' => 3])
            ->where('today', '2026-09-10')
            ->where('opensOn', '2031-03-01')
            ->has('entries', 2)
            ->where('entries.0.starts_at', '2031-03-15T14:00:00+00:00')
            ->where('entries.1.starts_at', '2031-04-01T03:00:00+00:00'));
});

it('steps back to a month years in the past and shows it in full', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    myCalendarJoin($member, $docents);
    $earlier = Schedule::factory()->published()->create(['group_id' => $docents->id, 'starts_on' => '2022-02-01', 'ends_on' => '2022-02-28']);
    myCalendarSignUp($member, $docents, '2022-02-03 15:00', ['schedule_id' => $earlier->id]);
    myCalendarSignUp($member, $docents, '2022-02-24 15:00', ['schedule_id' => $earlier->id]);

    $this->actingAs($member)
        ->get('/calendar?month=202202')
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', ['year' => 2022, 'month' => 2])
            // Opens on the month's first day: no "show earlier" split outside the current month.
            ->where('opensOn', '2022-02-01')
            ->has('entries', 2)
            ->where('entries.0.is_past', true)
            ->where('entries.1.starts_at', '2022-02-24T15:00:00+00:00'));
});

it('keeps the "show earlier" split when the current month is named', function () {
    $this->travelTo(myCalendarNow());

    $this->actingAs(Member::factory()->create())
        ->get('/calendar?month=202609')
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', ['year' => 2026, 'month' => 9])
            ->where('opensOn', '2026-09-10'));
});

it('falls back to the current month for a month value that is not a month', function (string $month) {
    // 22:00 on September 30 at the museum, already October 1 in UTC.
    $this->travelTo(CarbonImmutable::parse('2026-10-01 02:00'));

    $this->actingAs(Member::factory()->create())
        ->get('/calendar?month'.(str_starts_with($month, '[]') ? $month : '='.$month))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', ['year' => 2026, 'month' => 9])
            ->where('opensOn', '2026-09-30'));
})->with(['202613', '202600', '2026-09', '26009', 'soon', '', '[]=202603']);

it('marks a Shift past once it has ended', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    myCalendarJoin($member, $docents);
    myCalendarSignUp($member, $docents, '2026-09-03 14:00');
    // 09:00 to 12:00 at the museum, ended at noon, now.
    myCalendarSignUp($member, $docents, '2026-09-10 13:00');
    // In progress.
    myCalendarSignUp($member, $docents, '2026-09-10 14:00');
    myCalendarSignUp($member, $docents, '2026-09-12 14:00');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.is_past', true)
            ->where('entries.1.is_past', true)
            ->where('entries.2.is_past', false)
            ->where('entries.3.is_past', false));
});

it('leaves out a seat on a draft Schedule, or in a Group with scheduling off or not active', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    $library = myCalendarGroup('Library', 'library');
    $archive = myCalendarGroup('Archive', 'archive');
    foreach ([$docents, $library, $archive] as $group) {
        myCalendarJoin($member, $group);
    }
    myCalendarSignUp($member, $library, '2026-09-11 14:00');
    myCalendarSignUp($member, $archive, '2026-09-12 14:00');
    myCalendarSignUp($member, $docents, '2026-09-13 14:00');
    $draft = Schedule::factory()->draft()->create(['group_id' => $docents->id, 'starts_on' => '2026-09-01', 'ends_on' => '2026-09-30']);
    myCalendarSignUp($member, $docents, '2026-09-14 14:00', ['schedule_id' => $draft->id]);
    $library->update(['has_scheduling' => false]);
    $archive->update(['lifecycle_state' => LifecycleState::Archived]);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 1)
            ->where('entries.0.starts_at', '2026-09-13T14:00:00+00:00'));
});

it('shows a Sign-up on another Group\'s open Shift and a self-serve Shift', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $interpreters = myCalendarGroup('Gallery Interpreters', 'gallery-interpreters', ['self_serve_shifts' => true]);
    $guides = myCalendarGroup('Gallery Guides', 'gallery-guides');
    myCalendarJoin($member, $interpreters);
    myCalendarSignUp($member, $interpreters, '2026-09-11 14:00');
    // Guides' open Shift; the Member is not in Guides.
    myCalendarSignUp($member, $guides, '2026-09-12 14:00', ['audience' => ShiftAudience::Open]);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 2)
            ->where('entries.0.group', 'Gallery Interpreters')
            ->where('entries.1.group', 'Gallery Guides'));
});

it('shows no one else\'s Sign-ups', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $other = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    myCalendarJoin($member, $docents);
    myCalendarJoin($other, $docents);
    myCalendarSignUp($other, $docents, '2026-09-12 14:00');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->has('entries', 0));
});

it('links an empty month to the Member\'s own active scheduling Groups when nothing is ahead', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    myCalendarJoin($member, myCalendarGroup('Reception', 'reception'));
    myCalendarJoin($member, myCalendarGroup('Docents', 'docents'));
    myCalendarJoin($member, myCalendarGroup('Library', 'library', ['has_scheduling' => false]));
    myCalendarJoin($member, myCalendarGroup('Archive', 'archive', ['lifecycle_state' => LifecycleState::Archived]));
    // A scheduling Group the Member is not in.
    myCalendarGroup('Gallery Guides', 'gallery-guides');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 0)
            ->where('scheduleLinks', [
                ['name' => 'Docents', 'href' => '/groups/docents/scheduling'],
                ['name' => 'Reception', 'href' => '/groups/reception/scheduling'],
            ]));
});

it('gives no links when a Shift is ahead in a later month', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    myCalendarJoin($member, $docents);
    myCalendarSignUp($member, $docents, '2026-10-02 14:00');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 0)
            ->where('scheduleLinks', []));
});

it('gives no Schedule links when filtered to Invitations', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    myCalendarJoin($member, myCalendarGroup('Docents', 'docents'));

    $this->actingAs($member)
        ->get('/calendar?filter=invitations')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'invitations')
            ->has('entries', 0)
            ->where('scheduleLinks', []));
});

it('renders in French with French links', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    myCalendarJoin($member, $docents);
    $shift = myCalendarSignUp($member, $docents, '2026-09-12 14:00');
    $this->actingAs($member);

    $this->withLocaleRoutes('fr', function () use ($shift) {
        $this->get('/fr/calendrier')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('MyCalendar')
                ->where('locale', 'fr')
                ->where('entries.0.href', '/fr/groupes/docents/horaire/'.$shift->schedule_id));
    });
});

/*
 * Invitations (ticket #1046): an Open Invitation the Member accepted, on its wall-clock date and
 * times at the museum, beside their Sign-ups.
 */

/**
 * An Open Invitation on the given museum date, 10:00 to 12:00 unless overridden, with the Member
 * on its guest list giving the Reply.
 *
 * @param  array<string, mixed>  $attributes  Invitation attributes to override
 */
function myCalendarInvitation(Member $member, string $date, Reply $reply = Reply::Accepted, array $attributes = []): Invitation
{
    $invitation = Invitation::factory()->create(['date' => $date, 'state' => InvitationState::Open, ...$attributes]);
    Guest::factory()->create(['invitation_id' => $invitation->id, 'member_id' => $member->id, 'reply' => $reply]);

    return $invitation;
}

it('shows an accepted Invitation with its Host and the Options the Guest chose', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $host = Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Host']);
    $invitation = myCalendarInvitation($member, '2026-09-18', attributes: [
        'host_id' => $host->id,
        'name' => 'Curators\' lunch',
        'start_time' => '11:30',
        'end_time' => '13:00',
    ]);
    $lunch = $invitation->options()->create(['name' => 'Lunch']);
    $tour = $invitation->options()->create(['name' => 'Gallery tour']);
    $invitation->options()->create(['name' => 'Parking']);
    $invitation->guestFor($member)->options()->attach([$tour->id, $lunch->id]);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 1)
            ->where('entries.0', [
                'kind' => 'invitation',
                'id' => $invitation->id,
                // 11:30 and 13:00 at the museum, four hours behind UTC in September.
                'starts_at' => '2026-09-18T15:30:00+00:00',
                'ends_at' => '2026-09-18T17:00:00+00:00',
                'title' => 'Curators\' lunch',
                'href' => '/invitations/'.$invitation->id,
                'is_past' => false,
                'host' => 'Ada Host',
                'options' => ['Lunch', 'Gallery tour'],
            ]));
});

it('shows an Invitation only to a Guest who accepted it', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    myCalendarInvitation($member, '2026-09-14', Reply::NoReply);
    myCalendarInvitation($member, '2026-09-15', Reply::Declined);
    $accepted = myCalendarInvitation($member, '2026-09-16');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 1)
            ->where('entries.0.id', $accepted->id));
});

it('never shows a Draft Invitation, and keeps a Closed one as past', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    myCalendarInvitation($member, '2026-09-16', attributes: ['state' => InvitationState::Draft]);
    // Open with a date that has passed: Closed.
    $closed = myCalendarInvitation($member, '2026-09-03');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 1)
            ->where('entries.0.id', $closed->id)
            ->where('entries.0.is_past', true)
            ->where('entries.0.options', []));
});

it('sorts Sign-ups and Invitations on the same day by start', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    myCalendarJoin($member, $docents);
    // 09:00 and 14:00 at the museum.
    myCalendarSignUp($member, $docents, '2026-09-18 13:00');
    myCalendarSignUp($member, $docents, '2026-09-18 18:00');
    myCalendarInvitation($member, '2026-09-18', attributes: ['start_time' => '11:30', 'end_time' => '13:00']);
    // Midnight at the museum on the month's first day, 04:00 UTC.
    myCalendarInvitation($member, '2026-09-01', attributes: ['start_time' => '00:00', 'end_time' => '01:00']);
    // The month's last day at the museum, already October in UTC.
    myCalendarInvitation($member, '2026-09-30', attributes: ['start_time' => '22:00', 'end_time' => '23:00']);
    // Next month.
    myCalendarInvitation($member, '2026-10-01');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 5)
            ->where('entries.0.starts_at', '2026-09-01T04:00:00+00:00')
            ->where('entries.1.kind', 'sign_up')
            ->where('entries.2.kind', 'invitation')
            ->where('entries.2.starts_at', '2026-09-18T15:30:00+00:00')
            ->where('entries.3.kind', 'sign_up')
            ->where('entries.4.starts_at', '2026-10-01T02:00:00+00:00'));
});

it('puts Sign-ups before Invitations at the same start, then each kind by id', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    myCalendarJoin($member, $docents);
    // 10:00 at the museum, the Invitations' default start. Ids set so the Invitations' are lower.
    myCalendarSignUp($member, $docents, '2026-09-18 14:00', signUp: ['id' => 50]);
    myCalendarSignUp($member, $docents, '2026-09-18 14:00', signUp: ['id' => 40]);
    $second = myCalendarInvitation($member, '2026-09-18', attributes: ['id' => 9]);
    $first = myCalendarInvitation($member, '2026-09-18', attributes: ['id' => 8]);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 4)
            ->where('entries.0.kind', 'sign_up')
            ->where('entries.0.id', 40)
            ->where('entries.1.id', 50)
            ->where('entries.2.kind', 'invitation')
            ->where('entries.2.id', $first->id)
            ->where('entries.3.id', $second->id));
});

it('shows no one else\'s Invitations', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $other = Member::factory()->create();
    myCalendarInvitation($other, '2026-09-16');
    // The Member hosts it but is not a Guest.
    myCalendarInvitation($other, '2026-09-17', attributes: ['host_id' => $member->id]);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->has('entries', 0));
});

it('gives no Schedule links while an accepted Invitation is ahead', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    myCalendarJoin($member, myCalendarGroup('Docents', 'docents'));
    myCalendarInvitation($member, '2026-11-05');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->where('scheduleLinks', []));
});

it('still links the Schedules when the only accepted Invitation has started', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    myCalendarJoin($member, myCalendarGroup('Docents', 'docents'));
    // Today, 11:00 at the museum; now is noon.
    myCalendarInvitation($member, '2026-09-10', attributes: ['start_time' => '11:00', 'end_time' => '13:00']);
    myCalendarInvitation($member, '2026-11-05', Reply::Declined);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->where('entries.0.is_past', false)
            ->where('scheduleLinks', [['name' => 'Docents', 'href' => '/groups/docents/scheduling']]));
});

it('links an Invitation to its French page', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $invitation = myCalendarInvitation($member, '2026-09-16');
    $this->actingAs($member);

    $this->withLocaleRoutes('fr', function () use ($invitation) {
        $this->get('/fr/calendrier')
            ->assertInertia(fn (Assert $page) => $page
                ->where('entries.0.href', '/fr/invitations/'.$invitation->id));
    });
});

it('shows an accepted Invitation in a month far in the future', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $gala = myCalendarInvitation($member, '2031-03-20', attributes: ['name' => 'Spring gala']);
    myCalendarInvitation($member, '2031-04-01');

    $this->actingAs($member)
        ->get('/calendar?month=203103')
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', ['year' => 2031, 'month' => 3])
            ->has('entries', 1)
            ->where('entries.0.kind', 'invitation')
            ->where('entries.0.id', $gala->id)
            ->where('entries.0.title', 'Spring gala')
            // 10:00 at the museum, four hours behind UTC once daylight time starts in March.
            ->where('entries.0.starts_at', '2031-03-20T14:00:00+00:00')
            ->where('entries.0.is_past', false));
});

it('shows a Closed accepted Invitation in its past month', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    // Open with a date gone by: Closed.
    $closed = myCalendarInvitation($member, '2025-11-20', attributes: ['name' => 'Autumn reception']);
    myCalendarInvitation($member, '2025-11-21', Reply::Declined);

    $this->actingAs($member)
        ->get('/calendar?month=202511')
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', ['year' => 2025, 'month' => 11])
            ->where('opensOn', '2025-11-01')
            ->has('entries', 1)
            ->where('entries.0.kind', 'invitation')
            ->where('entries.0.id', $closed->id)
            ->where('entries.0.title', 'Autumn reception')
            ->where('entries.0.is_past', true));
});

/*
 * The Group filter (#1048): `?filter=` is "invitations" or a Group's slug; anything else is All.
 */
it('offers the Member\'s own scheduling Groups and the Groups of their Sign-ups as filters, by name', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    // Own active scheduling Groups, one with no Sign-up.
    $docents = myCalendarGroup('Docents', 'docents');
    myCalendarJoin($member, $docents);
    myCalendarJoin($member, myCalendarGroup('Reception', 'reception'));
    // Own, but not scheduling or not active.
    myCalendarJoin($member, myCalendarGroup('Library', 'library', ['has_scheduling' => false]));
    myCalendarJoin($member, myCalendarGroup('Archive', 'archive', ['lifecycle_state' => LifecycleState::Archived]));
    // Not the Member's: an open Shift they took, in a month not shown.
    myCalendarSignUp($member, myCalendarGroup('Gallery Guides', 'gallery-guides'), '2026-08-12 14:00', ['audience' => ShiftAudience::Open]);
    // Not the Member's, no Sign-up of theirs: someone else's.
    $other = Member::factory()->create();
    myCalendarSignUp($other, myCalendarGroup('Crafts', 'crafts'), '2026-09-12 14:00');
    myCalendarSignUp($member, $docents, '2026-09-13 14:00');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'all')
            ->where('filterGroups', [
                ['slug' => 'docents', 'name' => 'Docents'],
                ['slug' => 'gallery-guides', 'name' => 'Gallery Guides'],
                ['slug' => 'reception', 'name' => 'Reception'],
            ]));
});

it('leaves a Group out of the filters when its only Sign-up sits in a Group not running scheduling', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $library = myCalendarGroup('Library', 'library');
    myCalendarSignUp($member, $library, '2026-09-13 14:00', ['audience' => ShiftAudience::Open]);
    $library->update(['has_scheduling' => false]);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->where('filterGroups', []));
});

it('leaves a Group out of the filters when its only Sign-up sits on a draft Schedule the Member can\'t see', function () {
    $this->travelTo(myCalendarNow());

    $member = Member::factory()->create();
    $guides = myCalendarGroup('Gallery Guides', 'gallery-guides');
    $draft = Schedule::factory()->draft()->create(['group_id' => $guides->id, 'starts_on' => '2026-09-01', 'ends_on' => '2026-09-30']);
    myCalendarSignUp($member, $guides, '2026-09-13 14:00', ['schedule_id' => $draft->id, 'audience' => ShiftAudience::Open]);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->where('filterGroups', []));
});

/** Sign-ups in Docents and Reception and an accepted Invitation, all in September 2026. */
function myCalendarFilterFixture(): Member
{
    $member = Member::factory()->create();
    $docents = myCalendarGroup('Docents', 'docents');
    $reception = myCalendarGroup('Reception', 'reception');
    myCalendarJoin($member, $docents);
    myCalendarJoin($member, $reception);
    myCalendarSignUp($member, $docents, '2026-09-11 14:00');
    myCalendarSignUp($member, $reception, '2026-09-12 14:00');
    myCalendarInvitation($member, '2026-09-13', attributes: ['name' => 'Gala']);

    return $member;
}

it('shows only one Group\'s Sign-ups when filtered to that Group', function () {
    $this->travelTo(myCalendarNow());
    $member = myCalendarFilterFixture();

    $this->actingAs($member)
        ->get('/calendar?filter=reception')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'reception')
            ->has('filterGroups', 2)
            ->has('entries', 1)
            ->where('entries.0.kind', 'sign_up')
            ->where('entries.0.group', 'Reception'));
});

it('shows only Invitations when filtered to Invitations', function () {
    $this->travelTo(myCalendarNow());
    $member = myCalendarFilterFixture();

    $this->actingAs($member)
        ->get('/calendar?filter=invitations')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'invitations')
            ->has('entries', 1)
            ->where('entries.0.kind', 'invitation')
            ->where('entries.0.title', 'Gala'));
});

it('keeps the filter on another month', function () {
    $this->travelTo(myCalendarNow());
    $member = myCalendarFilterFixture();
    $docents = Group::query()->where('slug', 'docents')->firstOrFail();
    myCalendarSignUp($member, $docents, '2026-10-05 14:00');
    myCalendarSignUp($member, Group::query()->where('slug', 'reception')->firstOrFail(), '2026-10-06 14:00');

    $this->actingAs($member)
        ->get('/calendar?month=202610&filter=docents')
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', ['year' => 2026, 'month' => 10])
            ->where('filter', 'docents')
            ->has('entries', 1)
            ->where('entries.0.starts_at', '2026-10-05T14:00:00+00:00'));
});

it('falls back to All for a filter that is not one of the Member\'s choices', function (mixed $filter) {
    $this->travelTo(myCalendarNow());
    $member = myCalendarFilterFixture();
    // A real scheduling Group, but not one of this Member's.
    myCalendarGroup('Gallery Guides', 'gallery-guides');

    $this->actingAs($member)
        ->get('/calendar?'.http_build_query(['filter' => $filter]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'all')
            ->has('entries', 3));
})->with([
    'unknown' => ['nope'],
    'another Group' => ['gallery-guides'],
    'empty' => [''],
    'all' => ['all'],
    'array' => [['docents']],
]);

/*
 * Meetings (spec #1192, ticket #1196): each published meeting the Member is a Participant of,
 * resolved live from its Participant entries, beside Sign-ups and Invitations. Behind the
 * `meetings` flag. A meeting has no end time.
 */
function calMeetingFlag(bool $on = true): void
{
    Feature::for(Rollout::SCOPE)->activate('meetings', ['everyone' => $on]);
    Feature::flushCache();
}

/** A Group with meetings on, listed org-wide. */
function calMeetingGroup(string $name, string $slug): Group
{
    return Group::factory()->workingGroup()->publicListing()->create(['name' => $name, 'slug' => $slug]);
}

/**
 * A meeting of the Group at the given UTC time, published unless overridden, whose Participant
 * is the Group itself.
 *
 * @param  array<string, mixed>  $attributes  Meeting attributes to override
 */
function calMeeting(Group $group, string $heldAt, array $attributes = []): Meeting
{
    $meeting = Meeting::factory()->create(['group_id' => $group->id, 'held_at' => $heldAt, 'is_published' => true, ...$attributes]);
    MeetingParticipant::create(['meeting_id' => $meeting->id, 'type' => ParticipantType::Group, 'group_id' => $group->id]);

    return $meeting;
}

/** A Chair of the Group, who runs its roster. */
function calMeetingChairOf(Group $group): Member
{
    $chair = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $chair->id, 'status' => MembershipStatus::Full]);
    GroupMemberRole::factory()->role(Role::Chair)->create(['group_member_id' => $membership->id]);

    return $chair;
}

it('lists a published meeting of the Member\'s Group with its start, place and Group, and no end', function () {
    $this->travelTo(myCalendarNow());
    calMeetingFlag();

    $member = Member::factory()->create();
    $board = calMeetingGroup('Programme Board', 'programme-board');
    myCalendarJoin($member, $board);
    $meeting = calMeeting($board, '2026-09-14 22:00', ['title' => 'September board meeting', 'location' => 'Boardroom']);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetingsOption', true)
            ->has('entries', 1)
            ->where('entries.0', [
                'kind' => 'meeting',
                'id' => $meeting->id,
                'starts_at' => '2026-09-14T22:00:00+00:00',
                'ends_at' => null,
                'title' => 'September board meeting',
                'href' => "/groups/programme-board/meetings#meeting-{$meeting->id}",
                'is_past' => false,
                'group' => 'Programme Board',
                'location' => 'Boardroom',
            ]));
});

it('marks a meeting past once it has started', function () {
    $this->travelTo(myCalendarNow());
    calMeetingFlag();

    $member = Member::factory()->create();
    $board = calMeetingGroup('Programme Board', 'programme-board');
    myCalendarJoin($member, $board);
    calMeeting($board, '2026-09-03 22:00');

    $this->actingAs($member)
        ->get('/calendar?month=202609')
        ->assertInertia(fn (Assert $page) => $page->where('entries.0.is_past', true));
});

it('leaves out drafts, other months, and meetings the Member is no Participant of', function () {
    $this->travelTo(myCalendarNow());
    calMeetingFlag();

    $member = Member::factory()->create();
    $board = calMeetingGroup('Programme Board', 'programme-board');
    $other = calMeetingGroup('Library', 'library');
    myCalendarJoin($member, $board);
    calMeeting($board, '2026-09-14 22:00', ['is_published' => false]);
    calMeeting($board, '2026-10-14 22:00');
    calMeeting($other, '2026-09-15 22:00');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->has('entries', 0));

    // The published October meeting shows in its own month.
    $this->actingAs($member)
        ->get('/calendar?month=202610')
        ->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.kind', 'meeting'));
});

it('lists a meeting the Member was named on by name, in another Group', function () {
    $this->travelTo(myCalendarNow());
    calMeetingFlag();

    $member = Member::factory()->create();
    $board = calMeetingGroup('Programme Board', 'programme-board');
    $meeting = calMeeting($board, '2026-09-14 22:00');
    MeetingParticipant::create(['meeting_id' => $meeting->id, 'type' => ParticipantType::Member, 'member_id' => $member->id]);

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.id', $meeting->id));
});

it('mixes meetings with Sign-ups and Invitations by start, meetings last at the same start', function () {
    $this->travelTo(myCalendarNow());
    calMeetingFlag();

    $member = myCalendarFilterFixture();
    $board = calMeetingGroup('Programme Board', 'programme-board');
    myCalendarJoin($member, $board);
    calMeeting($board, '2026-09-11 14:00');
    calMeeting($board, '2026-09-10 20:00');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page
            ->has('entries', 5)
            ->where('entries.0.kind', 'meeting')
            ->where('entries.1.kind', 'sign_up')
            ->where('entries.2.kind', 'meeting')
            ->where('entries.2.starts_at', '2026-09-11T14:00:00+00:00')
            ->where('entries.3.kind', 'sign_up')
            ->where('entries.4.kind', 'invitation'));
});

it('shows only meetings when filtered to Meetings, and none on a Group or Invitations filter', function () {
    $this->travelTo(myCalendarNow());
    calMeetingFlag();

    $member = myCalendarFilterFixture();
    $board = calMeetingGroup('Programme Board', 'programme-board');
    myCalendarJoin($member, $board);
    calMeeting($board, '2026-09-14 22:00', ['title' => 'Board']);

    $this->actingAs($member)
        ->get('/calendar?filter=meetings')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'meetings')
            ->has('entries', 1)
            ->where('entries.0.title', 'Board'));

    $this->get('/calendar?filter=docents')
        ->assertInertia(fn (Assert $page) => $page->where('filter', 'docents')->has('entries', 1)->where('entries.0.kind', 'sign_up'));

    $this->get('/calendar?filter=invitations')
        ->assertInertia(fn (Assert $page) => $page->where('filter', 'invitations')->has('entries', 1)->where('entries.0.kind', 'invitation'));
});

it('gives no Schedule links when filtered to Meetings', function () {
    $this->travelTo(myCalendarNow());
    calMeetingFlag();

    $member = Member::factory()->create();
    myCalendarJoin($member, myCalendarGroup('Docents', 'docents'));

    $this->actingAs($member)
        ->get('/calendar?filter=meetings')
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', 'meetings')
            ->has('entries', 0)
            ->where('scheduleLinks', []));
});

it('has no meetings and no Meetings option with the flag off', function () {
    $this->travelTo(myCalendarNow());
    calMeetingFlag(false);

    $member = Member::factory()->create();
    $board = calMeetingGroup('Programme Board', 'programme-board');
    myCalendarJoin($member, $board);
    calMeeting($board, '2026-09-14 22:00');

    $this->actingAs($member)
        ->get('/calendar')
        ->assertInertia(fn (Assert $page) => $page->where('meetingsOption', false)->has('entries', 0));

    $this->get('/calendar?filter=meetings')
        ->assertInertia(fn (Assert $page) => $page->where('filter', 'all'));
});

it('links a meeting to its Group\'s French Meetings tab', function () {
    $this->travelTo(myCalendarNow());
    calMeetingFlag();

    $member = Member::factory()->create();
    $board = calMeetingGroup('Programme Board', 'programme-board');
    myCalendarJoin($member, $board);
    $meeting = calMeeting($board, '2026-09-14 22:00');
    $this->actingAs($member);

    $this->withLocaleRoutes('fr', function () use ($meeting) {
        $this->get('/fr/calendrier')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('entries.0.href', "/fr/groupes/programme-board/reunions#meeting-{$meeting->id}"));
    });
});

it('adds a Group\'s meetings when the Member joins, and drops them on leave or resignation', function () {
    $this->travelTo(myCalendarNow());
    calMeetingFlag();

    $member = Member::factory()->create();
    $board = calMeetingGroup('Programme Board', 'programme-board');
    $chair = calMeetingChairOf($board);
    calMeeting($board, '2026-09-14 22:00');

    $calendar = fn () => $this->actingAs($member)->get('/calendar');

    $calendar()->assertInertia(fn (Assert $page) => $page->has('entries', 0));

    $this->actingAs($chair)
        ->post(route('group-members.store', $board), ['member_ids' => [$member->id]])
        ->assertSessionHasNoErrors();
    $calendar()->assertInertia(fn (Assert $page) => $page->has('entries', 1)->where('entries.0.kind', 'meeting'));

    $membership = GroupMember::query()->where('group_id', $board->id)->where('member_id', $member->id)->firstOrFail();

    $this->actingAs($chair)
        ->patch(route('group-members.update', $membership), ['status' => 'loa', 'loa_start' => '2026-09-01', 'loa_end' => '2026-12-31'])
        ->assertSessionHasNoErrors();
    $calendar()->assertInertia(fn (Assert $page) => $page->has('entries', 0));

    $this->actingAs($chair)
        ->patch(route('group-members.update', $membership), ['status' => 'full', 'loa_start' => null, 'loa_end' => null])
        ->assertSessionHasNoErrors();
    $calendar()->assertInertia(fn (Assert $page) => $page->has('entries', 1));

    $this->actingAs($chair)
        ->patch(route('group-members.update', $membership), ['status' => 'resigned'])
        ->assertSessionHasNoErrors();
    $calendar()->assertInertia(fn (Assert $page) => $page->has('entries', 0));
});
