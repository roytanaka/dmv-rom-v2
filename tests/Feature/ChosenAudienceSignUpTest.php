<?php

use App\Enums\MembershipStatus;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Models\Schedule;
use App\Models\Shift;
use Inertia\Testing\AssertableInertia as Assert;

// Freeze "now" early in the month so the Shift on day 10 has not started yet.
beforeEach(fn () => $this->travelTo(now()->startOfMonth()->addDays(7)->setTime(9, 0)));

/*
 * The `chosen` audience (#1012, ADR-0021 §4). A Chosen Shift is offered to Members of the Groups
 * stored on it. Two seams: the sign-up write (SignUpPolicy::create, enforced on POST whatever the
 * card showed) and the "Open to you" foreign set on another Group's Schedule read.
 */

/** A publicly listed scheduling Group. */
function chosenGroup(): Group
{
    return Group::factory()->program()->publicListing()->create(['chosen_audiences' => true]);
}

/** A Member with one membership in $group at $status. */
function chosenMemberOf(Group $group, MembershipStatus $status = MembershipStatus::Full): Member
{
    $member = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id, 'status' => $status]);

    return $member;
}

/**
 * A Chosen Shift on $owner's published Schedule, offered to $chosen.
 *
 * @param  list<Group>  $chosen
 */
function chosenShift(Group $owner, array $chosen): Shift
{
    $schedule = Schedule::factory()->published()->create(['group_id' => $owner->id]);
    $shift = Shift::factory()->create([
        'schedule_id' => $schedule->id,
        'audience' => 'chosen',
        'starts_at' => now()->startOfMonth()->addDays(9)->setTime(10, 0),
        'ends_at' => now()->startOfMonth()->addDays(9)->setTime(13, 0),
    ]);
    $shift->audienceGroups()->attach(array_map(fn (Group $group) => $group->id, $chosen));

    return $shift;
}

dataset('chosen sign-up', [
    'a member of a chosen Group' => fn () => [fn (Group $owner, Group $chosen, Group $other) => chosenMemberOf($chosen), true],
    'a member of the owning Group when it is not chosen' => fn () => [fn (Group $owner, Group $chosen, Group $other) => chosenMemberOf($owner), false],
    'a member of no chosen Group' => fn () => [fn (Group $owner, Group $chosen, Group $other) => chosenMemberOf($other), false],
    'a departed member of a chosen Group' => fn () => [fn (Group $owner, Group $chosen, Group $other) => chosenMemberOf($chosen, MembershipStatus::Resigned), false],
    'a paused member of a chosen Group' => fn () => [fn (Group $owner, Group $chosen, Group $other) => chosenMemberOf($chosen, MembershipStatus::Inactive), false],
    'a Member with no Group at all' => fn () => [fn (Group $owner, Group $chosen, Group $other) => Member::factory()->create(), false],
]);

it('admits only a sign-up-eligible member of a chosen Group', function (array $case) {
    [$makeActor, $allowed] = $case;
    $owner = chosenGroup();
    $chosen = chosenGroup();
    $other = chosenGroup();
    $shift = chosenShift($owner, [$chosen]);

    $response = $this->actingAs($makeActor($owner, $chosen, $other))
        ->post(route('sign-ups.store', ['shift' => $shift->id]));

    $allowed ? $response->assertRedirect() : $response->assertForbidden();
    expect($shift->signUps()->count())->toBe($allowed ? 1 : 0);
})->with('chosen sign-up');

it('admits a member of the owning Group when it is among the chosen', function () {
    $owner = chosenGroup();
    $shift = chosenShift($owner, [$owner, chosenGroup()]);

    $member = chosenMemberOf($owner);

    $this->actingAs($member)
        ->post(route('sign-ups.store', ['shift' => $shift->id]))
        ->assertSessionHasNoErrors();

    expect($shift->signUps()->sole()->member_id)->toBe($member->id);
});

it('admits a member eligible in one chosen Group though paused in another', function () {
    $owner = chosenGroup();
    [$first, $second] = [chosenGroup(), chosenGroup()];
    $member = chosenMemberOf($first, MembershipStatus::Inactive);
    GroupMember::factory()->create(['group_id' => $second->id, 'member_id' => $member->id, 'status' => MembershipStatus::Full]);
    $shift = chosenShift($owner, [$first, $second]);

    $this->actingAs($member)
        ->post(route('sign-ups.store', ['shift' => $shift->id]))
        ->assertSessionHasNoErrors();

    expect($shift->signUps()->sole()->member_id)->toBe($member->id);
});

it('keeps a Private Group’s Chosen Shift from a chosen member who cannot read it', function () {
    $owner = Group::factory()->program()->create(['chosen_audiences' => true, 'listing_visibility' => 'private']);
    $chosen = chosenGroup();
    $shift = chosenShift($owner, [$chosen]);

    $this->actingAs(chosenMemberOf($chosen))
        ->post(route('sign-ups.store', ['shift' => $shift->id]))
        ->assertForbidden();

    expect($shift->signUps()->count())->toBe(0);
});

it('keeps a Chosen Shift working after the owning Group turns the setting off', function () {
    $owner = chosenGroup();
    $chosen = chosenGroup();
    $shift = chosenShift($owner, [$chosen]);
    $owner->update(['chosen_audiences' => false]);

    $member = chosenMemberOf($chosen);

    $this->actingAs($member)
        ->post(route('sign-ups.store', ['shift' => $shift->id]))
        ->assertSessionHasNoErrors();

    expect($shift->signUps()->sole()->member_id)->toBe($member->id);
});

// --- Open to you ---------------------------------------------------------------

it('lists a Chosen Shift under Open to you for an eligible member of another Group, and for no one else', function () {
    $owner = chosenGroup();
    $chosen = chosenGroup();
    $other = chosenGroup();
    $shift = chosenShift($owner, [$chosen]);
    $range = ['starts_on' => now()->startOfMonth(), 'ends_on' => now()->endOfMonth()];

    $chosenSchedule = Schedule::factory()->published()->create(['group_id' => $chosen->id, ...$range]);
    $otherSchedule = Schedule::factory()->published()->create(['group_id' => $other->id, ...$range]);

    $this->actingAs(chosenMemberOf($chosen))
        ->get(route('groups.scheduling.show', ['group' => $chosen, 'schedule' => $chosenSchedule->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('scheduling.open.foreign', fn ($foreign) => collect($foreign)->pluck('id')->all() === [$shift->id]));

    $this->actingAs(chosenMemberOf($other))
        ->get(route('groups.scheduling.show', ['group' => $other, 'schedule' => $otherSchedule->id]))
        ->assertInertia(fn (Assert $page) => $page->where('scheduling.open.foreign', []));
});
