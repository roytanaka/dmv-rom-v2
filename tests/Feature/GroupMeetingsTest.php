<?php

use App\Enums\Category;
use App\Enums\LifecycleState;
use App\Enums\ListingVisibility;
use App\Enums\MeetingLinkKind;
use App\Enums\MembershipStatus;
use App\Enums\ParticipantType;
use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Meeting;
use App\Models\Member;
use App\Support\Flags\Rollout;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * Group Meetings tab (#190, PRD #186). The Group's first own-data capability,
 * asserted at the Inertia prop seam: the list is members-only (visible to Group
 * members and the super-tier; a non-member gets the tab with a join notice and no
 * Meeting data, ADR-0037 §2), present only when the
 * Group runs meetings, and the published/hidden flag is respected for ordinary
 * members.
 */

/**
 * Make a member of the given Group (Full standing by default).
 */
function memberOf(Group $group): Member
{
    $member = Member::factory()->create();
    GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);

    return $member;
}

it('lists a meetings-Group meetings for a Group member', function () {
    $group = Group::factory()->workingGroup()->create();
    $meeting = Meeting::factory()->create(['group_id' => $group->id, 'title' => 'Spring planning']);

    $this->actingAs(memberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('groups/Show')
            ->where('section', 'meetings')
            ->where('meetings', fn (Collection $meetings) => $meetings->contains('title', $meeting->title)));
});

it('shows a non-member the members-only Meetings tab with no Meeting data (ADR-0037 §2)', function () {
    $group = Group::factory()->workingGroup()->create();
    Meeting::factory()->create(['group_id' => $group->id, 'title' => 'Spring planning']);

    $this->actingAs(Member::factory()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('section', 'meetings')
            ->where('group.capabilities.meetings', true)
            ->where('joinNotice', true)
            ->where('meetings', []));
});

it('404s a non-member of a Private Group on the Meetings section', function () {
    $group = Group::factory()->workingGroup()->create(['listing_visibility' => ListingVisibility::Private]);

    $this->actingAs(Member::factory()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertNotFound();
});

it('shows the meetings list to the super-tier without membership', function () {
    $group = Group::factory()->workingGroup()->create();
    Meeting::factory()->create(['group_id' => $group->id]);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('meetings', 1));
});

it('opens the root DMV Group meetings to a listed Member with no stored root row', function () {
    // Root-DMV membership is derived from Category, never stored (ADR-0020 §B, ADR-0036 §9):
    // an Active Member with no memberships at all still reaches the org-wide meetings.
    $root = Group::factory()->standingCommittee()->create(['slug' => Group::ROOT_SLUG, 'name' => 'DMV', 'has_meetings' => true]);
    $meeting = Meeting::factory()->create(['group_id' => $root->id, 'title' => 'Annual general meeting']);

    $this->actingAs(Member::factory()->create())
        ->get(route('groups.show', ['group' => $root, 'section' => 'meetings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('joinNotice', false)
            ->where('meetings', fn (Collection $meetings) => $meetings->contains('title', $meeting->title)));
});

it('shows the root DMV Group join notice to a Member whose Category grants no listing', function () {
    $root = Group::factory()->standingCommittee()->create(['slug' => Group::ROOT_SLUG, 'name' => 'DMV', 'has_meetings' => true]);
    Meeting::factory()->create(['group_id' => $root->id]);

    $this->actingAs(Member::factory()->category(Category::Provisional)->create())
        ->get(route('groups.show', ['group' => $root, 'section' => 'meetings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('joinNotice', true)
            ->where('meetings', []));
});

it('404s the meetings section on a Group that does not run meetings', function () {
    $group = Group::factory()->create(['has_meetings' => false]);

    $this->actingAs(memberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertNotFound();

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertNotFound();
});

it('hides an unpublished meeting from an ordinary member', function () {
    $group = Group::factory()->workingGroup()->create();
    Meeting::factory()->create(['group_id' => $group->id, 'title' => 'Published meeting']);
    Meeting::factory()->hidden()->create(['group_id' => $group->id, 'title' => 'Draft meeting']);

    $this->actingAs(memberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetings', function (Collection $meetings) {
                $titles = $meetings->pluck('title')->all();

                return in_array('Published meeting', $titles, true)
                    && ! in_array('Draft meeting', $titles, true);
            }));
});

it('carries each meeting location, video link, and agenda/minutes/report links', function () {
    $group = Group::factory()->workingGroup()->create();
    $meeting = Meeting::factory()->create([
        'group_id' => $group->id,
        'location' => 'Room 204',
        'video_url' => 'https://example.test/call',
    ]);
    $meeting->links()->create(['kind' => MeetingLinkKind::Agenda, 'url' => 'https://example.test/agenda']);
    $meeting->links()->create(['kind' => MeetingLinkKind::Minutes, 'url' => 'https://example.test/minutes']);

    $this->actingAs(memberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetings.0.location', 'Room 204')
            ->where('meetings.0.video_url', 'https://example.test/call')
            ->where('meetings.0.links', fn (Collection $links) => $links->contains('kind', MeetingLinkKind::Agenda->value)
                && $links->contains('kind', MeetingLinkKind::Minutes->value)));
});

it('leaves the meetings prop empty on the Overview section', function () {
    $group = Group::factory()->workingGroup()->create();
    Meeting::factory()->create(['group_id' => $group->id]);

    $this->actingAs(memberOf($group))
        ->get(route('groups.show', $group))
        ->assertInertia(fn (Assert $page) => $page->where('meetings', []));
});

// --- Ordering ---------------------------------------------------------------
//
// The tab answers "when do we next meet" first and is an archive second, so the
// list is upcoming soonest-first, then past most-recent-first — never the order
// the rows happened to be entered in.

it('orders meetings upcoming soonest-first, then past most-recent-first', function () {
    $group = Group::factory()->workingGroup()->create();

    // Created deliberately out of order, so entry order cannot pass by accident.
    foreach ([
        'Last year' => '-12 months',
        'Furthest ahead' => '+3 months',
        'Last week' => '-1 week',
        'Next week' => '+1 week',
    ] as $title => $offset) {
        Meeting::factory()->create([
            'group_id' => $group->id,
            'title' => $title,
            'held_at' => now()->modify($offset),
        ]);
    }

    $this->actingAs(memberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetings', fn (Collection $meetings) => $meetings->pluck('title')->all() === [
                'Next week',
                'Furthest ahead',
                'Last week',
                'Last year',
            ])->etc());
});

it('marks each meeting as upcoming or past for the client to head the two blocks', function () {
    $group = Group::factory()->workingGroup()->create();
    Meeting::factory()->create(['group_id' => $group->id, 'title' => 'Ahead', 'held_at' => now()->addWeek()]);
    Meeting::factory()->create(['group_id' => $group->id, 'title' => 'Behind', 'held_at' => now()->subWeek()]);

    $this->actingAs(memberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('meetings.0.is_upcoming', true)
            ->where('meetings.1.is_upcoming', false)
            ->etc());
});

// The Meetings tab (ADR-0037 §2): the tab shows wherever the Group runs meetings; the
// `joinNotice` flag tells the section to show the join notice instead of the list.
it('sends a Group member the Meetings tab with its content', function () {
    $group = Group::factory()->workingGroup()->create();

    $this->actingAs(memberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('group.capabilities.meetings', true)
            ->where('joinNotice', false));
});

it('flags the join notice for a member of the parent Group only', function () {
    $parent = Group::factory()->workingGroup()->create();
    $subgroup = Group::factory()->workingGroup()->create(['parent_id' => $parent->id]);

    $this->actingAs(memberOf($parent))
        ->get(route('groups.show', ['group' => $subgroup, 'section' => 'meetings']))
        ->assertInertia(fn (Assert $page) => $page->where('joinNotice', true));
});

it('opens the Meetings tab to the super-tier without membership', function () {
    $group = Group::factory()->workingGroup()->create();

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertInertia(fn (Assert $page) => $page->where('joinNotice', false));
});

it('flags no join notice on the Overview, even for a non-member', function () {
    $group = Group::factory()->workingGroup()->create();

    $this->actingAs(Member::factory()->create())
        ->get(route('groups.show', ['group' => $group]))
        ->assertInertia(fn (Assert $page) => $page->where('joinNotice', false));
});

// --- Inactive Groups are read-only (#839, ADR-0036 §2) ------------------------

it('refuses a Chair a new meeting on an archived Group while the list still reads', function () {
    $group = Group::factory()->workingGroup()->archived()->create();
    $meeting = Meeting::factory()->create(['group_id' => $group->id]);
    $chair = memberOf($group);
    GroupMember::where(['group_id' => $group->id, 'member_id' => $chair->id])->sole()->roles()->create(['role' => Role::Chair]);

    $this->actingAs($chair)
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('meetings', 1)->where('can.createMeeting', false));

    $this->actingAs($chair)
        ->post(route('meetings.store', $group), ['title' => 'Too late', 'held_at' => '2026-07-01 14:00:00'])
        ->assertForbidden();

    $this->actingAs($chair)
        ->delete(route('meetings.destroy', $meeting))
        ->assertForbidden();

    expect(Meeting::count())->toBe(1);
});

it('refuses the super-tier a new meeting on an expired time-boxed Group', function () {
    $group = Group::factory()->workingGroup()->timeBoxed()->create(['end_date' => now()->subDay()->toDateString()]);

    $this->actingAs(Member::factory()->superTier()->create())
        ->post(route('meetings.store', $group), ['title' => 'Too late', 'held_at' => '2026-07-01 14:00:00'])
        ->assertForbidden();

    expect(Meeting::count())->toBe(0);
});

// --- Meetings with Participants, behind the `meetings` flag (#1193, spec #1192, ADR-0044) ----

function meetingsFlagOn(): void
{
    Feature::for(Rollout::SCOPE)->activate('meetings', ['everyone' => true]);
}

/** A Member holding the given Role in the given Group. */
function meetingsRoleHolderIn(Group $group, Role $role): Member
{
    $member = memberOf($group);
    GroupMember::where(['group_id' => $group->id, 'member_id' => $member->id])->sole()->roles()->create(['role' => $role]);

    return $member;
}

/** The Meetings tab props, as the given viewer gets them. */
function meetingsTabFor(Member $viewer, Group $group): array
{
    $props = [];
    test()->actingAs($viewer)
        ->get(route('groups.show', ['group' => $group, 'section' => 'meetings']))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$props) {
            $props = $page->toArray()['props'];
        });

    return $props;
}

it('saves a new meeting as a draft with its own Group as its one Participant', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create(['name' => 'Gallery Interpreters']);
    $secretary = meetingsRoleHolderIn($group, Role::Secretary);

    $this->actingAs($secretary)
        ->post(route('meetings.store', $group), [
            'title' => 'Spring planning',
            'held_at' => '2027-03-01 14:00',
            'is_published' => true,
            'participants' => [['type' => 'group', 'id' => $group->id]],
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $meetings = meetingsTabFor($secretary, $group)['meetings'];

    expect($meetings)->toHaveCount(1)
        ->and($meetings[0]['title'])->toBe('Spring planning')
        ->and($meetings[0]['is_published'])->toBeFalse()
        ->and($meetings[0]['participants'])->toBe([
            ['type' => 'group', 'id' => $group->id, 'label' => 'Gallery Interpreters'],
        ]);
});

it('shows drafts only to the Group Secretaries and Chair and the super-tier', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create();
    Meeting::factory()->hidden()->create(['group_id' => $group->id, 'title' => 'Draft meeting']);
    Meeting::factory()->create(['group_id' => $group->id, 'title' => 'Published meeting']);

    foreach ([meetingsRoleHolderIn($group, Role::Chair), meetingsRoleHolderIn($group, Role::Secretary), Member::factory()->superTier()->create()] as $manager) {
        expect(collect(meetingsTabFor($manager, $group)['meetings'])->pluck('title')->all())
            ->toContain('Draft meeting', 'Published meeting');
    }

    foreach ([memberOf($group), meetingsRoleHolderIn($group, Role::Treasurer), Member::factory()->create()] as $viewer) {
        expect(collect(meetingsTabFor($viewer, $group)['meetings'])->pluck('title')->all())
            ->toBe(['Published meeting']);
    }
});

/** A published meeting of the Group with papers, and its own Group as its Participant. */
function meetingsWithPapers(Group $group, array $attributes = []): Meeting
{
    $meeting = Meeting::factory()->create([
        'group_id' => $group->id,
        'description' => 'Private notes',
        'video_url' => 'https://example.test/call',
        ...$attributes,
    ]);
    $meeting->participants()->create(['type' => 'group', 'group_id' => $group->id]);

    return $meeting;
}

it('publishes a draft and moves it back to draft, each through its own action', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create();
    $meeting = Meeting::factory()->hidden()->create(['group_id' => $group->id, 'title' => 'Spring planning']);
    $secretary = meetingsRoleHolderIn($group, Role::Secretary);
    $member = memberOf($group);

    expect(meetingsTabFor($secretary, $group)['meetings'][0]['can'])->toMatchArray(['publish' => true, 'unpublish' => false, 'delete' => true]);

    $this->actingAs($secretary)->post(route('meetings.publish', $meeting))->assertRedirect();
    expect(collect(meetingsTabFor($member, $group)['meetings'])->pluck('title')->all())->toBe(['Spring planning'])
        ->and(meetingsTabFor($secretary, $group)['meetings'][0]['can'])->toMatchArray(['publish' => false, 'unpublish' => true, 'delete' => false]);

    $this->actingAs($secretary)->post(route('meetings.unpublish', $meeting))->assertRedirect();
    expect(meetingsTabFor($member, $group)['meetings'])->toBe([]);
});

it('refuses Publish and Unpublish to a parent Group Chair and an ordinary member', function () {
    meetingsFlagOn();
    $parent = Group::factory()->workingGroup()->create();
    $group = Group::factory()->workingGroup()->create(['parent_id' => $parent->id]);
    $draft = Meeting::factory()->hidden()->create(['group_id' => $group->id]);
    $published = Meeting::factory()->create(['group_id' => $group->id]);

    foreach ([meetingsRoleHolderIn($parent, Role::Chair), memberOf($group)] as $actor) {
        $this->actingAs($actor)->post(route('meetings.publish', $draft))->assertForbidden();
        $this->actingAs($actor)->post(route('meetings.unpublish', $published))->assertForbidden();
    }

    expect($draft->fresh()->is_published)->toBeFalse()
        ->and($published->fresh()->is_published)->toBeTrue();
});

it('deletes a draft and refuses to delete a published meeting, super-tier included', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create();
    $draft = Meeting::factory()->hidden()->create(['group_id' => $group->id]);
    $published = Meeting::factory()->create(['group_id' => $group->id]);

    foreach ([meetingsRoleHolderIn($group, Role::Chair), Member::factory()->superTier()->create()] as $actor) {
        $this->actingAs($actor)->delete(route('meetings.destroy', $published))->assertForbidden();
    }

    $this->actingAs(meetingsRoleHolderIn($group, Role::Secretary))->delete(route('meetings.destroy', $draft))->assertRedirect();

    expect(Meeting::pluck('id')->all())->toBe([$published->id]);
});

it('keeps Publish and Unpublish 404 and today\'s Meetings tab with the flag off', function () {
    $group = Group::factory()->workingGroup()->create();
    $meeting = Meeting::factory()->hidden()->create(['group_id' => $group->id]);
    $secretary = meetingsRoleHolderIn($group, Role::Secretary);

    $this->actingAs($secretary)->post(route('meetings.publish', $meeting))->assertNotFound();
    $this->actingAs($secretary)->post(route('meetings.unpublish', $meeting))->assertNotFound();

    // Publish on save, a published meeting deletes, and no Participant entries on the tab. The
    // meeting is stored with its own Group as its Participant all the same, for when the flag
    // turns on, and the agenda upload is not looked at.
    $this->actingAs($secretary)
        ->post(route('meetings.store', $group), ['title' => 'Old way', 'held_at' => '2027-03-01 14:00', 'agenda' => 'not a file'])
        ->assertSessionHasNoErrors();
    $tab = meetingsTabFor($secretary, $group);
    $saved = collect($tab['meetings'])->firstWhere('title', 'Old way');
    expect($saved['is_published'])->toBeTrue()
        ->and($saved)->not->toHaveKey('participants')
        ->and($saved['can'])->toBe(['update' => true, 'delete' => true])
        ->and(Meeting::find($saved['id'])->participants->map->only(['type', 'group_id', 'member_id'])->all())
        ->toBe([['type' => ParticipantType::Group, 'group_id' => $group->id, 'member_id' => null]]);

    expect(meetingsTabFor(Member::factory()->create(), $group))->toMatchArray(['joinNotice' => true, 'meetings' => []]);
});

it('shows a non-member published meetings without their description or video link', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create(['name' => 'Gallery Interpreters']);
    meetingsWithPapers($group, ['title' => 'Spring planning', 'location' => 'Room 204']);

    $tab = meetingsTabFor(Member::factory()->create(), $group);
    $meeting = $tab['meetings'][0];

    expect($tab['joinNotice'])->toBeFalse()
        ->and($meeting)->toMatchArray([
            'title' => 'Spring planning',
            'location' => 'Room 204',
            'group' => ['name' => 'Gallery Interpreters', 'slug' => $group->slug],
        ])
        ->and($meeting)->toHaveKey('held_at')
        ->and($meeting)->not->toHaveKeys(['description', 'video_url', 'links', 'participants'])
        ->and($meeting['can'])->toMatchArray(['viewFiles' => false, 'update' => false, 'delete' => false]);
});

it('sends the papers to a Group member in present standing only', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create();
    meetingsWithPapers($group);

    foreach ([MembershipStatus::Full, MembershipStatus::Trainee] as $status) {
        $member = Member::factory()->create();
        GroupMember::factory()->status($status)->create(['group_id' => $group->id, 'member_id' => $member->id]);

        expect(meetingsTabFor($member, $group)['meetings'][0])
            ->toMatchArray(['description' => 'Private notes', 'video_url' => 'https://example.test/call']);
    }

    foreach ([MembershipStatus::Loa, MembershipStatus::Inactive, MembershipStatus::Resigned] as $status) {
        $member = Member::factory()->create();
        GroupMember::factory()->status($status)->create(['group_id' => $group->id, 'member_id' => $member->id]);

        expect(meetingsTabFor($member, $group)['meetings'][0])->not->toHaveKeys(['description', 'video_url']);
    }
});

it('drops the papers when a Member leaves the Group, live', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create();
    meetingsWithPapers($group);
    $member = memberOf($group);

    expect(meetingsTabFor($member, $group)['meetings'][0]['can']['viewFiles'])->toBeTrue();

    GroupMember::where(['group_id' => $group->id, 'member_id' => $member->id])->sole()->update(['status' => MembershipStatus::Resigned]);

    expect(meetingsTabFor($member, $group)['meetings'][0]['can']['viewFiles'])->toBeFalse();
});

it('counts a picked Group roster only, never its sub-groups', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create();
    $subGroup = Group::factory()->workingGroup()->create(['parent_id' => $group->id]);
    meetingsWithPapers($group);

    expect(meetingsTabFor(memberOf($subGroup), $group)['meetings'][0]['can']['viewFiles'])->toBeFalse();
});

it('counts every Member of the "All Members" Audience as a Participant when DMV is picked, on leave excepted', function () {
    meetingsFlagOn();
    $root = Group::factory()->standingCommittee()->create(['slug' => Group::ROOT_SLUG, 'name' => 'DMV', 'has_meetings' => true]);
    meetingsWithPapers($root);

    expect(meetingsTabFor(Member::factory()->create(), $root)['meetings'][0]['can']['viewFiles'])->toBeTrue()
        ->and(meetingsTabFor(Member::factory()->category(Category::Loa)->create(), $root)['meetings'][0]['can']['viewFiles'])->toBeFalse()
        ->and(meetingsTabFor(Member::factory()->category(Category::Provisional)->create(), $root)['meetings'][0]['can']['viewFiles'])->toBeTrue();
});

it('opens the papers through an Executive entry or a named entry', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create();
    $other = Group::factory()->workingGroup()->create();
    $meeting = Meeting::factory()->create(['group_id' => $group->id, 'description' => 'Private notes']);
    $named = Member::factory()->create();
    $meeting->participants()->create(['type' => 'executive', 'group_id' => $other->id]);
    $meeting->participants()->create(['type' => 'member', 'member_id' => $named->id]);

    expect(meetingsTabFor(meetingsRoleHolderIn($other, Role::Treasurer), $group)['meetings'][0]['can']['viewFiles'])->toBeTrue()
        ->and(meetingsTabFor($named, $group)['meetings'][0]['can']['viewFiles'])->toBeTrue()
        ->and(meetingsTabFor(memberOf($other), $group)['meetings'][0]['can']['viewFiles'])->toBeFalse()
        ->and(meetingsTabFor(memberOf($group), $group)['meetings'][0]['can']['viewFiles'])->toBeFalse();
});

it('does not count an Inactive role-holder as the Group\'s Executive (#1224)', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create();
    $other = Group::factory()->workingGroup()->create();
    $meeting = Meeting::factory()->create(['group_id' => $group->id, 'description' => 'Private notes']);
    $meeting->participants()->create(['type' => 'executive', 'group_id' => $other->id]);
    $inactive = Member::factory()->create();
    GroupMember::factory()->status(MembershipStatus::Inactive)->create(['group_id' => $other->id, 'member_id' => $inactive->id])
        ->roles()->create(['role' => Role::Chair]);

    expect(meetingsTabFor($inactive, $group)['meetings'][0]['can']['viewFiles'])->toBeFalse();
});

it('gives the papers to the Group managers and the super-tier, not to a parent Group Chair', function () {
    meetingsFlagOn();
    $parent = Group::factory()->workingGroup()->create();
    $group = Group::factory()->workingGroup()->create(['parent_id' => $parent->id]);
    $meeting = Meeting::factory()->create(['group_id' => $group->id, 'description' => 'Private notes']);
    $meeting->participants()->create(['type' => 'member', 'member_id' => Member::factory()->create()->id]);

    expect(meetingsTabFor(meetingsRoleHolderIn($group, Role::Secretary), $group)['meetings'][0]['description'])->toBe('Private notes')
        ->and(meetingsTabFor(Member::factory()->superTier()->create(), $group)['meetings'][0]['description'])->toBe('Private notes')
        ->and(meetingsTabFor(meetingsRoleHolderIn($parent, Role::Chair), $group)['meetings'][0])->not->toHaveKey('description');
});

// --- Copy a meeting (#1197, ADR-0044 §5) ----------------------------------------------------

/** A published meeting with papers, links and one Participant entry of each type. */
function copyMeetingSource(Group $group, Member $named): Meeting
{
    $meeting = meetingsWithPapers($group, ['title' => 'Monthly meeting', 'location' => 'Room 204', 'held_at' => '2027-02-01 19:00:00']);
    $meeting->links()->create(['kind' => MeetingLinkKind::Agenda, 'url' => 'https://example.test/agenda']);
    $meeting->participants()->create(['type' => 'executive', 'group_id' => $group->id]);
    $meeting->participants()->create(['type' => 'member', 'member_id' => $named->id]);

    return $meeting;
}

it('copies a meeting into a new draft with its title, Participants, location and video link', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create(['name' => 'Gallery Interpreters']);
    $named = Member::factory()->create(['first_name' => 'Ada', 'last_name' => 'Board']);
    $source = copyMeetingSource($group, $named);
    $secretary = meetingsRoleHolderIn($group, Role::Secretary);

    expect(meetingsTabFor($secretary, $group)['meetings'][0]['can']['copy'])->toBeTrue();

    $this->actingAs($secretary)
        ->post(route('meetings.copy', $source), [
            'title' => 'Monthly meeting',
            'held_at' => '2027-03-01 19:00',
            'location' => 'Room 204',
            'video_url' => 'https://example.test/call',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $copy = collect(meetingsTabFor($secretary, $group)['meetings'])->firstWhere('id', '!=', $source->id);

    expect($copy)->toMatchArray([
        'title' => 'Monthly meeting',
        'location' => 'Room 204',
        'video_url' => 'https://example.test/call',
        'description' => null,
        'links' => [],
        'is_published' => false,
    ])->and($copy['participants'])->toEqualCanonicalizing([
        ['type' => 'group', 'id' => $group->id, 'label' => 'Gallery Interpreters'],
        ['type' => 'executive', 'id' => $group->id, 'label' => 'Gallery Interpreters · Executive'],
        ['type' => 'member', 'id' => $named->id, 'label' => $named->fullName()],
    ]);

    // The source is unchanged.
    $source->refresh();
    expect($source->is_published)->toBeTrue()
        ->and($source->description)->toBe('Private notes')
        ->and($source->links)->toHaveCount(1)
        ->and($source->participants)->toHaveCount(3);
});

it('requires a date before it saves the copy', function () {
    meetingsFlagOn();
    $group = Group::factory()->workingGroup()->create();
    $source = copyMeetingSource($group, Member::factory()->create());

    $this->actingAs(meetingsRoleHolderIn($group, Role::Secretary))
        ->post(route('meetings.copy', $source), ['title' => 'Monthly meeting', 'held_at' => ''])
        ->assertSessionHasErrors('held_at');

    expect(Meeting::count())->toBe(1);
});

it('lets the Chair and the super-tier copy, and refuses a parent Group Chair, an ordinary member and an archived Group', function () {
    meetingsFlagOn();
    $parent = Group::factory()->workingGroup()->create();
    $group = Group::factory()->workingGroup()->create(['parent_id' => $parent->id]);
    $source = copyMeetingSource($group, Member::factory()->create());
    $payload = ['title' => 'Monthly meeting', 'held_at' => '2027-03-01 19:00'];

    foreach ([meetingsRoleHolderIn($parent, Role::Chair), memberOf($group)] as $actor) {
        $this->actingAs($actor)->post(route('meetings.copy', $source), $payload)->assertForbidden();
        expect(meetingsTabFor($actor, $group)['meetings'][0]['can']['copy'])->toBeFalse();
    }
    expect(Meeting::count())->toBe(1);

    foreach ([meetingsRoleHolderIn($group, Role::Chair), Member::factory()->superTier()->create()] as $actor) {
        $this->actingAs($actor)->post(route('meetings.copy', $source), $payload)->assertRedirect();
    }
    expect(Meeting::count())->toBe(3);

    $group->update(['lifecycle_state' => LifecycleState::Archived]);
    $this->actingAs(Member::factory()->superTier()->create())->post(route('meetings.copy', $source), $payload)->assertForbidden();
    expect(Meeting::count())->toBe(3);
});

it('404s Copy with the flag off, and on a Group that no longer runs meetings', function () {
    $group = Group::factory()->workingGroup()->create();
    $source = copyMeetingSource($group, Member::factory()->create());
    $payload = ['title' => 'Monthly meeting', 'held_at' => '2027-03-01 19:00'];
    $secretary = meetingsRoleHolderIn($group, Role::Secretary);

    $this->actingAs($secretary)->post(route('meetings.copy', $source), $payload)->assertNotFound();
    expect(meetingsTabFor($secretary, $group)['meetings'][0]['can'])->not->toHaveKey('copy');

    meetingsFlagOn();
    $group->update(['has_meetings' => false]);
    $this->actingAs(Member::factory()->superTier()->create())->post(route('meetings.copy', $source), $payload)->assertNotFound();

    expect(Meeting::count())->toBe(1);
});
