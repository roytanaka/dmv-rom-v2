<?php

use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;

/*
 * The Group's self-serve settings (#582, spec #576, ADR-0026 §1 and §2). A Chair or Scheduler of a
 * scheduling Group edits two things: self-serve shifts on/off and the unit length in minutes. Since
 * #1075 (spec #1071) they save through the Group Settings combined save as part of the Sign-ups
 * section, alongside "Choose who can sign up" (ChosenAudienceSettingsTest). A plain member is
 * refused. Prior art: GroupSettingsSaveTest.
 */

/** A Member of $group carrying an optional role. */
function selfServeMemberOf(Group $group, ?Role $role = null): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);

    if ($role !== null) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    return $member;
}

it('lets a Scheduler switch self-serve on and set the unit minutes', function () {
    $group = Group::factory()->program()->create(['self_serve_shifts' => false, 'self_serve_unit_minutes' => 45]);
    $scheduler = selfServeMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'self_serve_shifts' => true,
            'self_serve_unit_minutes' => 30,
        ])
        ->assertRedirect();

    $group->refresh();
    expect($group->self_serve_shifts)->toBeTrue();
    expect($group->self_serve_unit_minutes)->toBe(30);
});

it('lets a Chair edit the settings', function () {
    $group = Group::factory()->program()->create(['self_serve_shifts' => true]);
    $chair = selfServeMemberOf($group, role: Role::Chair);

    $this->actingAs($chair)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'self_serve_shifts' => false,
            'self_serve_unit_minutes' => 45,
        ])
        ->assertRedirect();

    expect($group->refresh()->self_serve_shifts)->toBeFalse();
});

it('forbids a plain member from editing the settings', function () {
    $group = Group::factory()->program()->create();
    $plain = selfServeMemberOf($group);

    $this->actingAs($plain)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'self_serve_shifts' => true,
            'self_serve_unit_minutes' => 45,
        ])
        ->assertForbidden();
});

it('forbids an admin of another Group', function () {
    $group = Group::factory()->program()->create();
    $other = Group::factory()->program()->create();
    $outsider = selfServeMemberOf($other, role: Role::Scheduler);

    $this->actingAs($outsider)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'self_serve_shifts' => true,
            'self_serve_unit_minutes' => 45,
        ])
        ->assertForbidden();
});

it('forbids editing on a Group that runs no scheduling', function () {
    $group = Group::factory()->create(['has_scheduling' => false]);
    $chair = selfServeMemberOf($group, role: Role::Chair);

    $this->actingAs($chair)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'self_serve_shifts' => true,
            'self_serve_unit_minutes' => 45,
        ])
        ->assertForbidden();
});

it('rejects unit minutes below the floor', function () {
    $group = Group::factory()->program()->create();
    $scheduler = selfServeMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'self_serve_shifts' => true,
            'self_serve_unit_minutes' => 10,
        ])
        ->assertSessionHasErrors('self_serve_unit_minutes');
});

it('rejects unit minutes above the ceiling', function () {
    $group = Group::factory()->program()->create();
    $scheduler = selfServeMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'self_serve_shifts' => true,
            'self_serve_unit_minutes' => 300,
        ])
        ->assertSessionHasErrors('self_serve_unit_minutes');
});

it('rejects a non-integer unit length', function () {
    $group = Group::factory()->program()->create();
    $scheduler = selfServeMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'self_serve_shifts' => true,
            'self_serve_unit_minutes' => 'forty-five',
        ])
        ->assertSessionHasErrors('self_serve_unit_minutes');
});

// --- Sign-ups with one Save (#1075) -----------------------------------------

/** Both Sign-ups settings, with overrides. */
function signUpsPayload(array $overrides = []): array
{
    return [
        'self_serve_shifts' => true,
        'self_serve_unit_minutes' => 30,
        'chosen_audiences' => true,
        ...$overrides,
    ];
}

it('saves both Sign-ups settings with the Emails settings in one Save', function (Role $role) {
    $group = Group::factory()->program()->create([
        'self_serve_shifts' => false,
        'self_serve_unit_minutes' => 45,
        'chosen_audiences' => false,
        'reminders_enabled' => false,
    ]);
    $actor = selfServeMemberOf($group, role: $role);

    $this->actingAs($actor)
        ->patch(route('groups.settings.update', ['group' => $group]), signUpsPayload(['reminders_enabled' => true, 'reminder_lead_days' => 4]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $group->refresh();
    expect($group->self_serve_shifts)->toBeTrue()
        ->and($group->self_serve_unit_minutes)->toBe(30)
        ->and($group->chosen_audiences)->toBeTrue()
        ->and($group->reminders_enabled)->toBeTrue()
        ->and($group->updated_by)->toBe($actor->id);
})->with([Role::Scheduler, Role::Chair]);

it('refuses each Sign-ups setting to a viewer without the right and saves nothing', function (?Role $role, array $payload) {
    $group = Group::factory()->program()->create(['has_bookings' => true, 'self_serve_shifts' => false, 'chosen_audiences' => false]);

    $this->actingAs(selfServeMemberOf($group, role: $role))
        ->patch(route('groups.settings.update', ['group' => $group]), $payload)
        ->assertForbidden();

    $group->refresh();
    expect($group->self_serve_shifts)->toBeFalse()
        ->and($group->chosen_audiences)->toBeFalse();
})->with([
    'plain member, both' => [null, signUpsPayload()],
    'Booker, self-serve' => [Role::Booker, ['self_serve_shifts' => true, 'self_serve_unit_minutes' => 30]],
    'Booker, choose who can sign up' => [Role::Booker, ['chosen_audiences' => true]],
]);

it('saves no Sign-ups or Emails setting when one field is invalid', function (array $override, string $field) {
    $group = Group::factory()->program()->create([
        'self_serve_shifts' => false,
        'self_serve_unit_minutes' => 45,
        'chosen_audiences' => false,
        'reminders_enabled' => false,
        'reminder_lead_days' => 3,
    ]);

    $this->actingAs(selfServeMemberOf($group, role: Role::Scheduler))
        ->patch(route('groups.settings.update', ['group' => $group]), signUpsPayload(['reminders_enabled' => true, 'reminder_lead_days' => 4, ...$override]))
        ->assertSessionHasErrors($field);

    $group->refresh();
    expect($group->self_serve_shifts)->toBeFalse()
        ->and($group->self_serve_unit_minutes)->toBe(45)
        ->and($group->chosen_audiences)->toBeFalse()
        ->and($group->reminders_enabled)->toBeFalse()
        ->and($group->reminder_lead_days)->toBe(3);
})->with([
    'unit minutes too few' => [['self_serve_unit_minutes' => 10], 'self_serve_unit_minutes'],
    'self-serve switch missing' => [['self_serve_shifts' => null], 'self_serve_shifts'],
    'choose switch not a boolean' => [['chosen_audiences' => 'maybe'], 'chosen_audiences'],
    'lead days zero' => [['reminder_lead_days' => 0], 'reminder_lead_days'],
]);
