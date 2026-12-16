<?php

use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Models\ShiftKind;

/*
 * The Group Settings combined save (#1074, spec #1071, ADR-0027 §3). One Group-scoped PATCH
 * takes any subset of the switch sections; each submitted section is checked against its own
 * existing gate (the SchedulePolicy `updateReminders` and `updateEmptyDeskAlert` abilities for
 * Emails to members), a refused section refuses the whole request, and one invalid field saves
 * nothing. Replaces ReminderSettingsTest and EmptyDeskSettingsTest (the per-card endpoints).
 */

/** A Member of $group carrying an optional role. */
function saveMemberOf(Group $group, ?Role $role = null): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);

    if ($role !== null) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    return $member;
}

/** A scheduling Group with known Emails-to-members settings. */
function saveGroup(): Group
{
    return Group::factory()->program()->create([
        'reminders_enabled' => false,
        'reminder_lead_days' => 3,
        'empty_desk_alert_enabled' => false,
        'empty_desk_days_ahead' => 3,
    ]);
}

/** Both Emails-to-members sections, with overrides. */
function emailsPayload(array $overrides = []): array
{
    return [
        'reminders_enabled' => true,
        'reminder_lead_days' => 5,
        'empty_desk_alert_enabled' => true,
        'empty_desk_days_ahead' => 7,
        'watched_shift_kinds' => [],
        ...$overrides,
    ];
}

// --- Emails to members: both settings with one Save ------------------------

it('lets a Scheduler save both email settings with one Save', function (Role $role) {
    $group = saveGroup();
    $desk = ShiftKind::factory()->create(['group_id' => $group->id, 'alert_when_empty' => false]);
    $tour = ShiftKind::factory()->create(['group_id' => $group->id, 'alert_when_empty' => true]);
    $actor = saveMemberOf($group, role: $role);

    $this->actingAs($actor)
        ->patch(route('groups.settings.update', ['group' => $group]), emailsPayload(['watched_shift_kinds' => [$desk->id]]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $group->refresh();
    expect($group->reminders_enabled)->toBeTrue()
        ->and($group->reminder_lead_days)->toBe(5)
        ->and($group->empty_desk_alert_enabled)->toBeTrue()
        ->and($group->empty_desk_days_ahead)->toBe(7)
        ->and($group->updated_by)->toBe($actor->id)
        // The Desk kind is now watched; the Tour kind, left off the list, is un-watched.
        ->and($desk->refresh()->alert_when_empty)->toBeTrue()
        ->and($tour->refresh()->alert_when_empty)->toBeFalse();
})->with([Role::Scheduler, Role::Chair]);

it('saves one section alone and leaves the other untouched', function () {
    $group = saveGroup();

    $this->actingAs(saveMemberOf($group, role: Role::Scheduler))
        ->patch(route('groups.settings.update', ['group' => $group]), ['reminders_enabled' => true, 'reminder_lead_days' => 4])
        ->assertSessionHasNoErrors();

    $group->refresh();
    expect($group->reminder_lead_days)->toBe(4)
        ->and($group->empty_desk_alert_enabled)->toBeFalse()
        ->and($group->empty_desk_days_ahead)->toBe(3);
});

it('returns the Scheduler to the Settings tab', function () {
    $group = saveGroup();
    $settingsUrl = route('groups.show', ['group' => $group, 'section' => 'settings']);

    $this->actingAs(saveMemberOf($group, role: Role::Scheduler))
        ->from($settingsUrl)
        ->patch(route('groups.settings.update', ['group' => $group]), emailsPayload())
        ->assertRedirect($settingsUrl);
});

// --- Per-section gates ------------------------------------------------------

it('refuses a viewer without the reminder or empty-desk right and saves nothing', function (?Role $role) {
    $group = saveGroup();
    $group->update(['has_bookings' => true]);

    $this->actingAs(saveMemberOf($group, role: $role))
        ->patch(route('groups.settings.update', ['group' => $group]), emailsPayload())
        ->assertForbidden();

    $group->refresh();
    expect($group->reminders_enabled)->toBeFalse()
        ->and($group->empty_desk_alert_enabled)->toBeFalse();
})->with(['plain member' => [null], 'Booker' => [Role::Booker], 'Treasurer' => [Role::Treasurer]]);

it('refuses each Emails section on its own for a viewer without the right', function (array $payload) {
    $group = saveGroup();

    $this->actingAs(saveMemberOf($group))
        ->patch(route('groups.settings.update', ['group' => $group]), $payload)
        ->assertForbidden();
})->with([
    'reminders' => [['reminders_enabled' => true, 'reminder_lead_days' => 5]],
    'empty desk' => [['empty_desk_alert_enabled' => true, 'empty_desk_days_ahead' => 5, 'watched_shift_kinds' => []]],
]);

it('refuses the save on a Group that runs no scheduling', function () {
    $group = Group::factory()->create(['has_scheduling' => false, 'reminder_lead_days' => 3]);

    $this->actingAs(saveMemberOf($group, role: Role::Chair))
        ->patch(route('groups.settings.update', ['group' => $group]), emailsPayload())
        ->assertForbidden();

    expect($group->refresh()->reminder_lead_days)->toBe(3);
});

it('refuses a request that names no section', function () {
    $group = saveGroup();

    $this->actingAs(saveMemberOf($group, role: Role::Chair))
        ->patch(route('groups.settings.update', ['group' => $group]), ['unknown' => 1])
        ->assertForbidden();
});

it('refuses the save on an archived Group, the super-tier too', function () {
    $group = Group::factory()->program()->archived()->create(['reminder_lead_days' => 5]);

    $this->actingAs(Member::factory()->superTier()->create())
        ->patch(route('groups.settings.update', ['group' => $group]), emailsPayload())
        ->assertForbidden();

    expect($group->fresh()->reminder_lead_days)->toBe(5);
});

// --- All or nothing ---------------------------------------------------------

it('saves nothing when one field is invalid and returns that field\'s error', function (array $override, string $field) {
    $group = saveGroup();
    $kind = ShiftKind::factory()->create(['group_id' => $group->id, 'alert_when_empty' => false]);

    $this->actingAs(saveMemberOf($group, role: Role::Scheduler))
        ->patch(route('groups.settings.update', ['group' => $group]), emailsPayload(['watched_shift_kinds' => [$kind->id], ...$override]))
        ->assertSessionHasErrors($field);

    $group->refresh();
    expect($group->reminders_enabled)->toBeFalse()
        ->and($group->reminder_lead_days)->toBe(3)
        ->and($group->empty_desk_alert_enabled)->toBeFalse()
        ->and($group->empty_desk_days_ahead)->toBe(3)
        ->and($kind->refresh()->alert_when_empty)->toBeFalse();
})->with([
    'lead days zero' => [['reminder_lead_days' => 0], 'reminder_lead_days'],
    'lead days too many' => [['reminder_lead_days' => 91], 'reminder_lead_days'],
    'look-ahead zero' => [['empty_desk_days_ahead' => 0], 'empty_desk_days_ahead'],
    'switch missing' => [['reminders_enabled' => null], 'reminders_enabled'],
]);

it('rejects a watched kind that belongs to another Group', function () {
    $group = saveGroup();
    $foreign = ShiftKind::factory()->create(['group_id' => Group::factory()->program()->create()->id]);

    $this->actingAs(saveMemberOf($group, role: Role::Scheduler))
        ->patch(route('groups.settings.update', ['group' => $group]), emailsPayload(['watched_shift_kinds' => [$foreign->id]]))
        ->assertSessionHasErrors('watched_shift_kinds.0');

    expect($group->refresh()->reminders_enabled)->toBeFalse();
});

// --- Group tours (#1076): the Booker's section ------------------------------

/** A Group running scheduling and bookings, with known group-tour settings. */
function saveBookingGroup(): Group
{
    return Group::factory()->program()->create([
        'has_bookings' => true,
        'group_tour_label' => 'Group tours',
        'booking_copy_email' => null,
        'reminders_enabled' => false,
        'reminder_lead_days' => 3,
    ]);
}

/** The Group tours section, with overrides. */
function groupToursPayload(array $overrides = []): array
{
    return [
        'group_tour_shift_kind_id' => null,
        'group_tour_label' => 'Visites de groupe',
        'booking_copy_email' => 'groupsales@example.test',
        ...$overrides,
    ];
}

it('lets a Booker or Chair save the group-tour fields with the one Save', function (Role $role) {
    $group = saveBookingGroup();
    $kind = ShiftKind::factory()->create(['group_id' => $group->id]);
    $actor = saveMemberOf($group, role: $role);

    $this->actingAs($actor)
        ->patch(route('groups.settings.update', ['group' => $group]), groupToursPayload(['group_tour_shift_kind_id' => $kind->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $group->refresh();
    expect($group->group_tour_shift_kind_id)->toBe($kind->id)
        ->and($group->group_tour_label)->toBe('Visites de groupe')
        ->and($group->booking_copy_email)->toBe('groupsales@example.test')
        ->and($group->updated_by)->toBe($actor->id);
})->with([Role::Booker, Role::Chair]);

it('refuses the group-tour fields to a viewer who is not a Booker', function (?Role $role) {
    $group = saveBookingGroup();

    $this->actingAs(saveMemberOf($group, role: $role))
        ->patch(route('groups.settings.update', ['group' => $group]), groupToursPayload())
        ->assertForbidden();

    expect($group->refresh()->group_tour_label)->toBe('Group tours');
})->with(['plain member' => [null], 'Scheduler' => [Role::Scheduler], 'Statistician' => [Role::Statistician]]);

it('refuses the group-tour fields on a Group that runs no bookings', function () {
    $group = saveBookingGroup();
    $group->update(['has_bookings' => false]);

    $this->actingAs(saveMemberOf($group, role: Role::Chair))
        ->patch(route('groups.settings.update', ['group' => $group]), groupToursPayload())
        ->assertForbidden();

    expect($group->refresh()->group_tour_label)->toBe('Group tours');
});

it('refuses a Booker who also sends an Emails section, and saves nothing', function () {
    $group = saveBookingGroup();

    $this->actingAs(saveMemberOf($group, role: Role::Booker))
        ->patch(route('groups.settings.update', ['group' => $group]), [
            ...groupToursPayload(),
            'reminders_enabled' => true,
            'reminder_lead_days' => 5,
        ])
        ->assertForbidden();

    $group->refresh();
    expect($group->group_tour_label)->toBe('Group tours')
        ->and($group->reminders_enabled)->toBeFalse();
});

it('saves a Chair\'s Emails and Group tours sections together', function () {
    $group = saveBookingGroup();

    $this->actingAs(saveMemberOf($group, role: Role::Chair))
        ->patch(route('groups.settings.update', ['group' => $group]), [
            ...groupToursPayload(),
            'reminders_enabled' => true,
            'reminder_lead_days' => 5,
        ])
        ->assertSessionHasNoErrors();

    $group->refresh();
    expect($group->group_tour_label)->toBe('Visites de groupe')
        ->and($group->reminders_enabled)->toBeTrue();
});

it('saves no group-tour field when one is invalid', function (array $override, string $field) {
    $group = saveBookingGroup();

    $this->actingAs(saveMemberOf($group, role: Role::Booker))
        ->patch(route('groups.settings.update', ['group' => $group]), groupToursPayload($override))
        ->assertSessionHasErrors($field);

    $group->refresh();
    expect($group->group_tour_label)->toBe('Group tours')
        ->and($group->booking_copy_email)->toBeNull();
})->with([
    'blank schedule name' => [['group_tour_label' => ''], 'group_tour_label'],
    'bad copy address' => [['booking_copy_email' => 'not an address'], 'booking_copy_email'],
    'another Group\'s kind' => [['group_tour_shift_kind_id' => 999999], 'group_tour_shift_kind_id'],
]);
