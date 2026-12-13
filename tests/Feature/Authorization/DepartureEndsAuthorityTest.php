<?php

use App\Actions\ChangeCategory;
use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Enums\Role;
use App\Enums\StewardshipFunction;
use App\Models\Booking;
use App\Models\Document;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\HoursRecord;
use App\Models\Meeting;
use App\Models\Member;
use App\Models\Post;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\SignUp;
use App\Models\Tour;

/*
 * Departure ends authority (#1011, ADR-0011 §1). A membership in `resigned` or `deceased`
 * standing confers nothing: leaving removes its roles, and every role, steward and
 * "member of the Group" check treats a departed row as no membership, so a stray role row
 * from old data grants nothing either. `inactive` and `loa` keep their roles.
 */

/** A Group with every capability on, so each capability-backed role can attach. */
function departureGroup(array $attributes = []): Group
{
    return Group::factory()->create([
        'has_meetings' => true,
        'has_documents' => true,
        'has_scheduling' => true,
        'has_vetting' => true,
        'has_bookings' => true,
        ...$attributes,
    ]);
}

/**
 * A membership holding the roles, then moved to the standing behind the model's back, as
 * old data could leave it: the role rows survive on a departed membership.
 */
function departureOfficer(Group $group, MembershipStatus $status, Role ...$roles): Member
{
    $membership = GroupMember::factory()->create(['group_id' => $group->id]);

    foreach ($roles as $role) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    GroupMember::query()->whereKey($membership->id)->update(['status' => $status->value]);

    return $membership->member->fresh();
}

dataset('departed', [MembershipStatus::Resigned, MembershipStatus::Deceased]);
dataset('present', [MembershipStatus::Full, MembershipStatus::Loa, MembershipStatus::Inactive]);

// --- Layer 1: departure removes roles ----------------------------------------------------

it('removes every role when a member resigns from the roster', function () {
    $group = departureGroup();
    $membership = GroupMember::factory()->create(['group_id' => $group->id]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Scheduler]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Librarian]);
    $secretary = departureOfficer($group, MembershipStatus::Full, Role::Secretary);

    $this->actingAs($secretary)
        ->patch(route('group-members.update', $membership), ['status' => MembershipStatus::Resigned->value])
        ->assertSessionHasNoErrors();

    expect($membership->fresh()->status)->toBe(MembershipStatus::Resigned)
        ->and($membership->roles()->count())->toBe(0);
});

it('does not keep roles sent with a resignation', function () {
    $group = departureGroup();
    $membership = GroupMember::factory()->create(['group_id' => $group->id]);
    $secretary = departureOfficer($group, MembershipStatus::Full, Role::Secretary);

    $this->actingAs($secretary)
        ->patch(route('group-members.update', $membership), [
            'status' => MembershipStatus::Resigned->value,
            'roles' => [Role::Scheduler->value],
        ])
        ->assertSessionHasNoErrors();

    expect($membership->roles()->count())->toBe(0);
});

it('keeps roles when a member goes on leave or inactive', function (MembershipStatus $status) {
    $membership = GroupMember::factory()->create(['group_id' => departureGroup()->id]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Chair]);

    $membership->update(['status' => $status]);

    expect($membership->roles()->count())->toBe(1);
})->with([MembershipStatus::Loa, MembershipStatus::Inactive]);

it('removes the roles on every membership a Category change departs', function (Category $category) {
    $member = Member::factory()->create();
    $memberships = collect([departureGroup(), departureGroup()])->map(function (Group $group) use ($member) {
        $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Chair]);

        return $membership;
    });

    app(ChangeCategory::class)->change($member, $category, now());

    $memberships->each(fn (GroupMember $membership) => expect($membership->roles()->count())->toBe(0));
})->with([Category::Resigned, Category::Deceased]);

it('brings no roles back on Reinstate', function () {
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => departureGroup()->id, 'member_id' => $member->id]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Chair]);
    $action = app(ChangeCategory::class);

    $action->change($member, Category::Resigned, now()->subDay());
    $action->reinstate($member->fresh());

    expect($member->fresh()->category)->toBe(Category::Active)
        ->and($membership->roles()->count())->toBe(0);
});

it('reinstates a resigned membership from the roster to Full, with no roles', function () {
    $group = departureGroup();
    $membership = GroupMember::factory()->create(['group_id' => $group->id]);
    GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => Role::Scheduler]);
    $secretary = departureOfficer($group, MembershipStatus::Full, Role::Secretary);

    $this->actingAs($secretary)
        ->patch(route('group-members.update', $membership), ['status' => MembershipStatus::Resigned->value])
        ->assertSessionHasNoErrors();

    // The roster's Reinstate sends only the standing.
    $this->actingAs($secretary)
        ->patch(route('group-members.update', $membership), ['status' => MembershipStatus::Full->value])
        ->assertSessionHasNoErrors();

    expect($membership->fresh()->status)->toBe(MembershipStatus::Full)
        ->and($membership->roles()->count())->toBe(0);
});

// --- Layer 2: a departed membership confers nothing --------------------------------------

it('resolves no role on a departed membership', function (Role $role, MembershipStatus $status) {
    $group = departureGroup();
    $member = departureOfficer($group, $status, $role);

    expect($member->holdsRole($role, $group))->toBeFalse()
        ->and($member->canActAs($role, $group))->toBeFalse();
})->with(Role::cases())->with('departed');

it('resolves every role on a present membership', function (Role $role, MembershipStatus $status) {
    $group = departureGroup();
    $member = departureOfficer($group, $status, $role);

    expect($member->holdsRole($role, $group))->toBeTrue()
        ->and($member->canActAs($role, $group))->toBeTrue();
})->with(Role::cases())->with('present');

it('denies every Group-level authority check to a departed Chair', function (MembershipStatus $status) {
    $group = departureGroup();
    $child = departureGroup(['parent_id' => $group->id]);
    $member = departureOfficer($group, $status, Role::Chair, Role::Secretary, Role::Statistician);

    expect($member->administers($group))->toBeFalse()
        ->and($member->administersAncestorOf($child))->toBeFalse()
        ->and($member->administeredGroups())->toBeEmpty()
        ->and($member->administersAnyGroup())->toBeFalse()
        ->and($member->isOfficerOf($group))->toBeFalse()
        ->and($member->isOrgWideSender())->toBeFalse()
        ->and($member->chairsAnActiveGroup())->toBeFalse()
        ->and($member->seesEveryDirectoryList())->toBeFalse()
        ->and($member->isMemberOf($group))->toBeFalse()
        ->and($member->membershipIn($group))->toBeNull()
        ->and($member->can('enter-dmv-settings'))->toBeFalse()
        ->and($member->can('create-sub-group', $group))->toBeFalse();
})->with('departed');

it('keeps every Group-level authority check for a present Chair', function (MembershipStatus $status) {
    $group = departureGroup();
    $child = departureGroup(['parent_id' => $group->id]);
    $member = departureOfficer($group, $status, Role::Chair, Role::Secretary, Role::Statistician);

    expect($member->administers($group))->toBeTrue()
        ->and($member->administersAncestorOf($child))->toBeTrue()
        ->and($member->administersAnyGroup())->toBeTrue()
        ->and($member->isOfficerOf($group))->toBeTrue()
        ->and($member->isOrgWideSender())->toBeTrue()
        ->and($member->chairsAnActiveGroup())->toBeTrue()
        ->and($member->seesEveryDirectoryList())->toBeTrue()
        ->and($member->can('enter-dmv-settings'))->toBeTrue();
})->with('present');

it('denies a departed Chair every officer policy, and a present one keeps them', function (MembershipStatus $status, bool $allowed) {
    $group = departureGroup();
    $member = departureOfficer($group, $status, Role::Chair);
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);
    $post = Post::factory()->create(['author_id' => $member->id, 'group_id' => $group->id, 'audience' => 'group']);

    $checks = [
        'roster' => $member->can('create', [GroupMember::class, $group]),
        'meetings' => $member->can('create', [Meeting::class, $group]),
        'schedules' => $member->can('create', [Schedule::class, $group]),
        'shifts' => $member->can('create', [Shift::class, $schedule]),
        'sign-ups' => $member->can('removeAny', [SignUp::class, $schedule]),
        'hours' => $member->can('viewReports', [HoursRecord::class, $group]),
        'tours' => $member->can('manage', [Tour::class, $group]),
        'documents' => $member->can('create', [Document::class, $group]),
        'bookings' => $member->can('create', [Booking::class, $group]),
        'post' => $member->can('create', [Post::class, $group]),
        'pin' => $member->can('pin', $post),
        'edit post' => $member->can('update', $post),
    ];

    expect($checks)->each->toBe($allowed);
})->with([
    'resigned' => [MembershipStatus::Resigned, false],
    'deceased' => [MembershipStatus::Deceased, false],
    'full' => [MembershipStatus::Full, true],
    'loa' => [MembershipStatus::Loa, true],
    'inactive' => [MembershipStatus::Inactive, true],
]);

it('denies a departed member of a Private Group its plain member read gates', function (MembershipStatus $status, bool $allowed) {
    $group = departureGroup()->fresh();
    $group->update(['listing_visibility' => 'private']);
    $member = departureOfficer($group, $status);
    $schedule = Schedule::factory()->create(['group_id' => $group->id]);
    $document = Document::factory()->create(['group_id' => $group->id]);

    $checks = [
        'meetings' => $member->can('viewAny', [Meeting::class, $group]),
        'documents' => $member->can('download', $document),
        'schedule' => $member->can('view', $schedule),
        'hours' => $member->can('create', [HoursRecord::class, $group]),
    ];

    expect($checks)->each->toBe($allowed);
})->with([
    'resigned' => [MembershipStatus::Resigned, false],
    'deceased' => [MembershipStatus::Deceased, false],
    'full' => [MembershipStatus::Full, true],
    'loa' => [MembershipStatus::Loa, true],
    'inactive' => [MembershipStatus::Inactive, true],
]);

it('keeps a member who resigned from the owning Group off its open Shifts', function () {
    $group = departureGroup();
    $member = departureOfficer($group, MembershipStatus::Resigned);
    $outsider = Member::factory()->create();
    $shift = Shift::factory()->create([
        'schedule_id' => Schedule::factory()->create(['group_id' => $group->id])->id,
        'audience' => 'open',
        'starts_at' => now()->addDay()->setTime(10, 0),
        'ends_at' => now()->addDay()->setTime(13, 0),
    ]);

    expect($member->can('create', [SignUp::class, $shift]))->toBeFalse()
        ->and($outsider->can('create', [SignUp::class, $shift]))->toBeTrue();
});

it('hides contact details from a departed Scheduler of the target\'s Group', function (MembershipStatus $status, bool $allowed) {
    $group = departureGroup();
    $viewer = departureOfficer($group, $status, Role::Scheduler);
    $target = GroupMember::factory()->create(['group_id' => $group->id])->member;

    expect($viewer->can('viewContact', $target))->toBe($allowed);
})->with([
    'resigned' => [MembershipStatus::Resigned, false],
    'deceased' => [MembershipStatus::Deceased, false],
    'full' => [MembershipStatus::Full, true],
]);

// --- Steward powers ----------------------------------------------------------------------

it('ends steward powers held by plain membership on departure', function (MembershipStatus $status) {
    $records = departureGroup();
    $records->stewardships()->create(['function' => StewardshipFunction::MemberAdmin]);
    $records->stewardships()->create(['function' => StewardshipFunction::OrgMail]);
    $membership = departureGroup();
    $membership->stewardships()->create(['function' => StewardshipFunction::Applicants]);

    $recordsMember = departureOfficer($records, $status);
    $applicantChair = departureOfficer($membership, $status, Role::Chair);

    expect($recordsMember->hasMemberAdminAuthority())->toBeFalse()
        ->and($recordsMember->can('administer-members'))->toBeFalse()
        ->and($recordsMember->isOrgWideSender())->toBeFalse()
        ->and($applicantChair->hasApplicantAuthority())->toBeFalse()
        ->and($applicantChair->can('administer-applicants'))->toBeFalse()
        ->and($applicantChair->isApplicantChair())->toBeFalse();
})->with('departed');

it('keeps steward powers for a present membership', function (MembershipStatus $status) {
    $records = departureGroup();
    $records->stewardships()->create(['function' => StewardshipFunction::MemberAdmin]);
    $records->stewardships()->create(['function' => StewardshipFunction::OrgMail]);
    $membership = departureGroup();
    $membership->stewardships()->create(['function' => StewardshipFunction::Applicants]);

    $recordsMember = departureOfficer($records, $status);
    $applicantChair = departureOfficer($membership, $status, Role::Chair);

    expect($recordsMember->can('administer-members'))->toBeTrue()
        ->and($recordsMember->isOrgWideSender())->toBeTrue()
        ->and($applicantChair->can('administer-applicants'))->toBeTrue()
        ->and($applicantChair->isApplicantChair())->toBeTrue();
})->with('present');

// --- Existing data -----------------------------------------------------------------------

it('clears role rows from departed memberships and leaves present ones alone', function () {
    $group = departureGroup();
    $resigned = departureOfficer($group, MembershipStatus::Resigned, Role::Chair);
    $deceased = departureOfficer($group, MembershipStatus::Deceased, Role::Scheduler);
    $onLeave = departureOfficer($group, MembershipStatus::Loa, Role::Secretary);
    $full = departureOfficer($group, MembershipStatus::Full, Role::Librarian);

    (require database_path('migrations/2026_12_13_000000_clear_roles_on_departed_memberships.php'))->up();

    $roleCount = fn (Member $member) => $member->memberships()->first()->roles()->count();

    expect($roleCount($resigned))->toBe(0)
        ->and($roleCount($deceased))->toBe(0)
        ->and($roleCount($onLeave))->toBe(1)
        ->and($roleCount($full))->toBe(1);
});
