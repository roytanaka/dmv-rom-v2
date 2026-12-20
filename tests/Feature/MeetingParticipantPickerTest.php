<?php

use App\Enums\AudienceKey;
use App\Enums\Category;
use App\Enums\LifecycleState;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Meeting;
use App\Models\Member;
use App\Support\Audiences\AudienceResolver;
use App\Support\Flags\Rollout;
use App\Support\Meetings\MeetingParticipants;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * The Participant picker (#1194, spec #1192, ADR-0044 §2), behind the `meetings` flag: the
 * picker's options as an on-demand prop on the Meetings tab, saving Participants with a meeting,
 * and who each picked entry opens a meeting's papers to, live as rosters change.
 */

beforeEach(function () {
    Feature::for(Rollout::SCOPE)->activate('meetings', ['everyone' => true]);
});

function pickerGroup(array $attributes = []): Group
{
    return Group::factory()->workingGroup()->create($attributes);
}

/** A membership of the Member in the Group, with an optional Role. */
function pickerJoin(Member $member, Group $group, ?Role $role = null, MembershipStatus $status = MembershipStatus::Full): GroupMember
{
    $membership = GroupMember::factory()->status($status)->create(['group_id' => $group->id, 'member_id' => $member->id]);

    if ($role !== null) {
        $membership->roles()->create(['role' => $role]);
    }

    return $membership;
}

function pickerSecretaryOf(Group $group): Member
{
    $secretary = Member::factory()->create();
    pickerJoin($secretary, $group, Role::Secretary);

    return $secretary;
}

/** The Meetings tab's props as the viewer gets them, with the picker options asked for. */
function pickerOptionsFor(Member $viewer, Group $group): ?array
{
    $options = null;
    test()->actingAs($viewer)
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertOk()
        // A whole closure, not `fn`: an arrow function would capture `$options` by value.
        ->assertInertia(function (Assert $page) use (&$options) {
            $page->missing('meetingParticipantOptions')
                ->reloadOnly('meetingParticipantOptions', function (Assert $reload) use (&$options) {
                    $options = $reload->toArray()['props']['meetingParticipantOptions'];
                });
        });

    return $options;
}

/** The Participant entries the edit dialog gets for the Group's first meeting. */
function pickerEntriesFor(Member $viewer, Group $group): array
{
    $entries = null;
    test()->actingAs($viewer)
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$entries) {
            $entries = $page->toArray()['props']['meetings'][0]['participants'];
        });

    return $entries;
}

/** Whether the viewer gets the meeting's papers on its Group's Meetings tab. */
function pickerSeesPapers(Member $viewer, Meeting $meeting): bool
{
    $seen = null;
    test()->actingAs($viewer)
        ->get(route('groups.show', ['group' => $meeting->group, 'section' => 'meetings']))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$seen, $meeting) {
            $row = collect($page->toArray()['props']['meetings'])->firstWhere('id', $meeting->id);
            $seen = $row['can']['viewFiles'];
        });

    return $seen;
}

/** A published meeting of the Group with the given Participant entries. */
function pickerMeeting(Group $group, array $entries): Meeting
{
    $meeting = Meeting::factory()->create(['group_id' => $group->id, 'description' => 'Private notes']);
    foreach ($entries as $entry) {
        $meeting->participants()->create($entry);
    }

    return $meeting;
}

function pickerPayload(array $participants): array
{
    return ['title' => 'Planning', 'held_at' => '2027-03-01 14:00', 'participants' => $participants];
}

it('offers a meeting manager every active Group, each Group\'s Executive, and every Member', function () {
    $group = pickerGroup(['name' => 'Gallery Interpreters']);
    pickerGroup(['name' => 'Archived Group', 'lifecycle_state' => LifecycleState::Archived]);
    $secretary = pickerSecretaryOf($group);
    $secretary->update(['first_name' => 'Ada', 'last_name' => 'Lovelace']);

    $options = collect(pickerOptionsFor($secretary, $group));

    expect($options)->toContain(
        ['type' => 'group', 'id' => $group->id, 'label' => 'Gallery Interpreters'],
        ['type' => 'executive', 'id' => $group->id, 'label' => 'Gallery Interpreters · Executive'],
        ['type' => 'member', 'id' => $secretary->id, 'label' => 'Ada Lovelace'],
    )
        ->and($options->pluck('label'))->not->toContain('Archived Group');
});

it('tells "DMV Executive" the Group apart from "DMV · Executive"', function () {
    $root = Group::factory()->standingCommittee()->create(['slug' => Group::ROOT_SLUG, 'name' => 'DMV']);
    $executive = Group::factory()->standingCommittee()->create(['name' => 'DMV Executive', 'parent_id' => $root->id]);
    $group = pickerGroup();

    $labels = collect(pickerOptionsFor(pickerSecretaryOf($group), $group))->pluck('label');

    expect($labels)->toContain('DMV', 'DMV · Executive', 'DMV Executive', 'DMV Executive · Executive');
});

it('sends the picker options to meeting managers only, and only when asked', function () {
    $group = pickerGroup();
    $member = Member::factory()->create();
    pickerJoin($member, $group);

    expect(pickerOptionsFor($member, $group))->toBe([])
        ->and(pickerOptionsFor(Member::factory()->create(), $group))->toBe([])
        ->and(pickerOptionsFor(pickerSecretaryOf($group), $group))->not->toBe([]);
});

it('saves the picked Participants and shows them with plain labels in the edit dialog props', function () {
    $group = pickerGroup(['name' => 'Gallery Interpreters']);
    $other = pickerGroup(['name' => 'Tours']);
    $named = Member::factory()->create(['first_name' => 'Grace', 'last_name' => 'Hopper']);
    $secretary = pickerSecretaryOf($group);

    $this->actingAs($secretary)
        ->post(route('meetings.store', $group), pickerPayload([
            ['type' => 'executive', 'id' => $other->id],
            ['type' => 'member', 'id' => $named->id],
        ]))
        ->assertSessionHasNoErrors();

    $meeting = Meeting::sole();
    expect(pickerEntriesFor($secretary, $group))->toBe([
        ['type' => 'executive', 'id' => $other->id, 'label' => 'Tours · Executive'],
        ['type' => 'member', 'id' => $named->id, 'label' => 'Grace Hopper'],
    ]);

    $this->actingAs($secretary)
        ->patch(route('meetings.update', $meeting), pickerPayload([['type' => 'group', 'id' => $group->id]]))
        ->assertSessionHasNoErrors();

    expect(pickerEntriesFor($secretary, $group))->toBe([
        ['type' => 'group', 'id' => $group->id, 'label' => 'Gallery Interpreters'],
    ]);
});

it('refuses to save a meeting with no Participants', function () {
    $group = pickerGroup();
    $secretary = pickerSecretaryOf($group);
    $meeting = pickerMeeting($group, [['type' => 'group', 'group_id' => $group->id]]);

    $this->actingAs($secretary)->post(route('meetings.store', $group), pickerPayload([]))
        ->assertSessionHasErrors('participants');
    $this->actingAs($secretary)->post(route('meetings.store', $group), ['title' => 'Planning', 'held_at' => '2027-03-01 14:00'])
        ->assertSessionHasErrors('participants');
    $this->actingAs($secretary)->patch(route('meetings.update', $meeting), pickerPayload([]))
        ->assertSessionHasErrors('participants');

    expect(Meeting::count())->toBe(1)
        ->and($meeting->participants()->count())->toBe(1);
});

it('rejects unknown and inactive Groups and unknown Members', function (Closure $entry) {
    $group = pickerGroup();

    $this->actingAs(pickerSecretaryOf($group))
        ->post(route('meetings.store', $group), pickerPayload([$entry()]))
        ->assertSessionHasErrors('participants.0');

    expect(Meeting::count())->toBe(0);
})->with([
    'unknown Group' => [fn () => ['type' => 'group', 'id' => 999999]],
    'archived Group' => [fn () => ['type' => 'group', 'id' => pickerGroup(['lifecycle_state' => LifecycleState::Archived])->id]],
    'expired Group Executive' => [fn () => ['type' => 'executive', 'id' => pickerGroup(['time_boxed' => true, 'end_date' => now()->subDay()])->id]],
    'unknown Member' => [fn () => ['type' => 'member', 'id' => 999999]],
    'unknown type' => [fn () => ['type' => 'kind', 'id' => 1]],
]);

it('opens a meeting to a named person outside the Group', function () {
    $group = pickerGroup();
    $named = Member::factory()->create();
    $meeting = pickerMeeting($group, [['type' => 'member', 'member_id' => $named->id]]);

    expect(pickerSeesPapers($named, $meeting))->toBeTrue()
        ->and(pickerSeesPapers(Member::factory()->create(), $meeting))->toBeFalse();
});

it('counts a role holder of a picked Executive, not a plain member, and drops them when the role goes', function () {
    $group = pickerGroup();
    $other = pickerGroup();
    $meeting = pickerMeeting($group, [['type' => 'executive', 'group_id' => $other->id]]);
    $officer = Member::factory()->create();
    $membership = pickerJoin($officer, $other, Role::Treasurer);
    $plain = Member::factory()->create();
    pickerJoin($plain, $other);

    expect(pickerSeesPapers($officer, $meeting))->toBeTrue()
        ->and(pickerSeesPapers($plain, $meeting))->toBeFalse();

    $membership->roles()->delete();

    expect(pickerSeesPapers($officer, $meeting))->toBeFalse();
});

it('opens a picked Group\'s meeting to a Member who joins it, and closes it when they go on leave', function () {
    $group = pickerGroup();
    $other = pickerGroup();
    $meeting = pickerMeeting($group, [['type' => 'group', 'group_id' => $other->id]]);
    $member = Member::factory()->create();

    expect(pickerSeesPapers($member, $meeting))->toBeFalse();

    $membership = pickerJoin($member, $other);
    expect(pickerSeesPapers($member, $meeting))->toBeTrue();

    $membership->update(['status' => MembershipStatus::Loa]);
    expect(pickerSeesPapers($member, $meeting))->toBeFalse();
});

it('makes DMV picked as a Group exactly the "All Members" Audience set', function () {
    $root = Group::factory()->standingCommittee()->create(['slug' => Group::ROOT_SLUG, 'name' => 'DMV', 'has_meetings' => true]);
    $meeting = pickerMeeting($root, [['type' => 'group', 'group_id' => $root->id]]);

    $in = [Category::Active, Category::PreActive, Category::Provisional, Category::Sustaining, Category::Honourary];
    $out = [Category::Loa, Category::Withdrawn, Category::Resigned, Category::Deceased, Category::Donor, Category::Guest, Category::Volunteer, Category::Admin, Category::Security];

    // Through the Participant module, as My Calendar asks: several of these cannot sign in.
    foreach ($in as $category) {
        expect(MeetingParticipants::includes($meeting, Member::factory()->category($category)->create()))->toBeTrue("{$category->value} should count");
    }
    foreach ($out as $category) {
        expect(MeetingParticipants::includes($meeting, Member::factory()->category($category)->create()))->toBeFalse("{$category->value} should not count");
    }

    // And it is the "All Members" Audience's set exactly, one definition for both.
    $participants = Member::all()->filter(fn (Member $member) => MeetingParticipants::includes($meeting, $member))->pluck('id')->sort()->values();
    $allMembers = app(AudienceResolver::class)->directoryMembers(AudienceKey::AllMembers)->pluck('id')->sort()->values();

    expect($participants->all())->toBe($allMembers->all())
        ->and($participants)->toHaveCount(count($in))
        ->and(pickerSeesPapers(Member::factory()->category(Category::Provisional)->create(), $meeting))->toBeTrue();
});

it('copies a meeting with the Participants the dialog picked, and refuses an empty set', function () {
    $group = pickerGroup();
    $other = pickerGroup(['name' => 'Tours']);
    $secretary = pickerSecretaryOf($group);
    $source = pickerMeeting($group, [['type' => 'group', 'group_id' => $group->id]]);

    $this->actingAs($secretary)->post(route('meetings.copy', $source), pickerPayload([]))
        ->assertSessionHasErrors('participants');
    $this->actingAs($secretary)->post(route('meetings.copy', $source), pickerPayload([['type' => 'group', 'id' => 999999]]))
        ->assertSessionHasErrors('participants.0');

    $this->actingAs($secretary)
        ->post(route('meetings.copy', $source), pickerPayload([['type' => 'executive', 'id' => $other->id]]))
        ->assertSessionHasNoErrors();

    $copy = Meeting::whereKeyNot($source->id)->sole();
    expect($copy->participants()->get(['type', 'group_id', 'member_id'])->toArray())
        ->toBe([['type' => 'executive', 'group_id' => $other->id, 'member_id' => null]])
        ->and($source->participants()->pluck('group_id')->all())->toBe([$group->id]);
});
