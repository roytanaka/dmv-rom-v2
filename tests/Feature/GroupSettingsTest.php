<?php

use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\HandlingObject;
use App\Models\Member;
use App\Models\ShiftKind;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The Group Settings tab (#604, spec #603, ADR-0027 §1). A section of the Group page, shown
 * only to a viewer holding a Group-scoped configuration right, holding one page of settings
 * cards. It carries the Reminders, Empty-desk alert, Self-serve shifts, Shift kinds and Objects
 * cards, moved off the Scheduling tab (#604, #606, #607). Asserted at the Inertia prop seam per
 * actor. Prior art: GroupPageTest, GroupSchedulingTest, GroupSettingsSaveTest,
 * SelfServeSettingsTest, ShiftKindManagementTest, ObjectManagementTest.
 */

/** A Member of $group carrying an optional role. */
function settingsMemberOf(Group $group, ?Role $role = null): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => $group->id, 'member_id' => $member->id]);

    if ($role !== null) {
        GroupMemberRole::factory()->create(['group_member_id' => $membership->id, 'role' => $role]);
    }

    return $member;
}

/** A scheduling Group, listed org-wide, with known Reminder settings. */
function settingsGroup(): Group
{
    return Group::factory()->program()->publicListing()->create([
        'reminders_enabled' => true,
        'reminder_lead_days' => 5,
    ]);
}

// --- Who reaches the section ------------------------------------------------

it('opens the Settings section to a Scheduler with the Reminders payload', function () {
    $group = settingsGroup();

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('groups/Show')
            ->where('section', 'settings')
            ->where('can.manageSettings', true)
            ->where('can.manageReminders', true)
            ->where('settings.reminders', ['enabled' => true, 'leadDays' => 5]));
});

it('opens the Settings section to a Chair who holds no Scheduler role', function () {
    $group = settingsGroup();

    $this->actingAs(settingsMemberOf($group, role: Role::Chair))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageSettings', true)
            ->where('settings.reminders.leadDays', 5));
});

it('forbids the Settings section to an ordinary Member', function () {
    $group = settingsGroup();

    $this->actingAs(settingsMemberOf($group))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertForbidden();
});

it('forbids the Settings section to a non-member', function () {
    $group = settingsGroup();

    $this->actingAs(Member::factory()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertForbidden();
});

it('opens the Settings section to a super-tier Member without membership', function () {
    // The super-tier passes every gate (the Gate::before short-circuit), so it sees the tab.
    $group = settingsGroup();

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageSettings', true)
            ->where('settings.reminders.leadDays', 5));
});

it('forbids the Settings section to a super-tier Member on a Group with no configurable capability', function () {
    // The super-tier holds a configuration right only where the Group runs its capability
    // (#872), so a Group with none gives it no Settings tab, the same as its Chair.
    $group = Group::factory()->publicListing()->create(['has_scheduling' => false]);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertForbidden();
});

it('gives a super-tier Member no scheduling cards on a vetting Group that runs no scheduling', function () {
    // The tab opens on the Tours right; the Reminders card is a scheduling card, so it has no
    // payload here.
    $group = Group::factory()->publicListing()->create(['has_scheduling' => false, 'has_vetting' => true]);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageSettings', true)
            ->where('can.manageReminders', false)
            ->where('settings.reminders', null));
});

// --- The "Manage sub-groups" link (#888, ADR-0036 §11) --------------------------

it('opens the Settings section to the Chair and Secretary with a link to their subtree in DMV Settings', function (Role $role) {
    // A Group with no configurable capability: the link alone opens the tab.
    $group = Group::factory()->publicListing()->create(['slug' => 'docents', 'has_scheduling' => false]);

    $this->actingAs(settingsMemberOf($group, role: $role))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageSettings', true)
            ->where('settings.subGroupsHref', '/officer/settings#group-docents'));
})->with([Role::Chair, Role::Secretary]);

it('gives a plain Member no sub-groups link', function () {
    $group = settingsGroup();

    $this->actingAs(settingsMemberOf($group))
        ->get(route('groups.show', $group))
        ->assertInertia(fn (Assert $page) => $page->where('settings.subGroupsHref', null));
});

it('gives a Scheduler who administers nothing no sub-groups link', function () {
    $group = settingsGroup();

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('settings.subGroupsHref', null));
});

it('points the French sub-groups link at the French DMV Settings path', function () {
    $group = Group::factory()->publicListing()->create(['slug' => 'docents', 'has_scheduling' => false]);
    $chair = settingsMemberOf($group, role: Role::Chair);

    $this->withLocaleRoutes('fr', function () use ($chair) {
        $this->actingAs($chair)
            ->get('/fr/groupes/docents/parametres')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('settings.subGroupsHref', '/fr/officier/parametres#group-docents'));
    });
});

// --- The Empty-desk and Self-serve cards (#606) ------------------------------

it('carries the Empty-desk payload with its watched shift kinds on the Settings section', function () {
    $group = settingsGroup();
    $group->update(['empty_desk_alert_enabled' => true, 'empty_desk_days_ahead' => 4]);
    $desk = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Desk', 'sort_order' => 1, 'alert_when_empty' => true]);
    $tour = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Tour', 'sort_order' => 2, 'alert_when_empty' => false]);

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageEmptyDesk', true)
            ->where('settings.emptyDesk', [
                'enabled' => true,
                'daysAhead' => 4,
                'shiftKinds' => [
                    ['id' => $desk->id, 'name' => 'Desk', 'watched' => true],
                    ['id' => $tour->id, 'name' => 'Tour', 'watched' => false],
                ],
            ]));
});

it('carries the Self-serve payload on the Settings section', function () {
    $group = settingsGroup();
    $group->update(['self_serve_shifts' => true, 'self_serve_unit_minutes' => 45]);

    $this->actingAs(settingsMemberOf($group, role: Role::Chair))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageSelfServe', true)
            ->where('settings.selfServe', ['enabled' => true, 'unitMinutes' => 45]));
});

it('gives no Empty-desk or Self-serve payload on a Group that runs no scheduling', function () {
    $group = Group::factory()->publicListing()->create(['has_scheduling' => false, 'has_vetting' => true]);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.emptyDesk', null)
            ->where('settings.selfServe', null));
});

// --- The Shift kinds card (#607); the Objects moved to their own tab (#1061) ---------

it('carries the full shift-kind list, retired kinds too, on the Settings section', function () {
    $group = settingsGroup();
    $active = ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Desk', 'sort_order' => 0]);
    $retired = ShiftKind::factory()->inactive()->create(['group_id' => $group->id, 'name' => 'Old tour', 'sort_order' => 1, 'off_site' => true]);

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageShiftKinds', true)
            ->where('settings.shiftKinds', [
                ['id' => $active->id, 'name' => 'Desk', 'active' => true, 'offSite' => false, 'sortOrder' => 0, 'tours' => []],
                ['id' => $retired->id, 'name' => 'Old tour', 'active' => false, 'offSite' => true, 'sortOrder' => 1, 'tours' => []],
            ]));
});

it('has no Objects card on Settings: Objects are managed on their own tab (#1061, ADR-0039 §4)', function () {
    $group = settingsGroup();
    $group->update(['has_objects' => true]);
    HandlingObject::factory()->create(['group_id' => $group->id]);

    $this->actingAs(settingsMemberOf($group, role: Role::Chair))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertInertia(fn (Assert $page) => $page
            ->missing('settings.objects')
            ->missing('can.manageObjects'));
});

it('gives no shift-kind or Object list on a Group that runs no scheduling', function () {
    $group = Group::factory()->publicListing()->create(['has_scheduling' => false, 'has_vetting' => true]);

    $this->actingAs(Member::factory()->superTier()->create())
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.shiftKinds', null));
});

// --- The hint and the payload on other sections -----------------------------

it('carries the manage-Settings hint on every section, and the card payloads only on Settings', function () {
    $group = settingsGroup();
    $group->update(['self_serve_unit_minutes' => 45]);

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->get(route('groups.show', ['group' => $group, 'section' => 'scheduling']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageSettings', true)
            ->where('settings.reminders', null)
            ->where('settings.emptyDesk', null)
            ->where('settings.selfServe', null)
            ->where('settings.shiftKinds', null)
            ->missing('settings.objects')
            ->missing('group.reminders')
            ->missing('group.emptyDesk')
            ->missing('group.selfServe')
            // The self-serve write dialog on the Scheduling tab still derives a Shift's end.
            ->where('group.selfServeUnitMinutes', 45));
});

it('withholds the manage-Settings hint from an ordinary Member', function () {
    $group = settingsGroup();

    $this->actingAs(settingsMemberOf($group))
        ->get(route('groups.show', $group))
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageSettings', false)
            ->where('settings.reminders', null)
            ->where('settings.emptyDesk', null)
            ->where('settings.selfServe', null)
            ->where('settings.shiftKinds', null));
});

it('gives a Booker the Group tours payload and no scheduling-section payloads', function () {
    $group = settingsGroup();
    $group->update(['has_bookings' => true]);
    ShiftKind::factory()->create(['group_id' => $group->id]);

    $this->actingAs(settingsMemberOf($group, role: Role::Booker))
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('can.manageSettings', true)
            ->where('can.manageBookings', true)
            ->whereNot('settings.bookings', null)
            ->where('can.manageReminders', false)
            ->where('can.manageEmptyDesk', false)
            ->where('can.manageSelfServe', false)
            ->where('can.manageShiftKinds', false)
            ->where('settings.reminders', null)
            ->where('settings.emptyDesk', null)
            ->where('settings.selfServe', null)
            ->where('settings.audiences', null)
            ->where('settings.shiftKinds', null)
            ->where('settings.subGroupsHref', null));
});

it('names who last saved the Settings tab, and when', function () {
    $editor = Member::factory()->superTier()->create(['first_name' => 'Ruth', 'last_name' => 'Okafor']);
    $group = settingsGroup();

    $this->travelTo('2026-10-24 15:00:00');
    $this->actingAs($editor)
        ->patch(route('groups.settings.update', ['group' => $group]), ['reminders_enabled' => true, 'reminder_lead_days' => 3])
        ->assertSessionHasNoErrors();

    $this->actingAs($editor)
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.lastChanged', ['name' => 'Ruth Okafor', 'date' => '2026-10-24']));
});

it('keeps the last-changed date when the About text is edited later', function () {
    $editor = Member::factory()->superTier()->create(['first_name' => 'Ruth', 'last_name' => 'Okafor']);
    $group = settingsGroup();

    $this->travelTo('2026-10-24 15:00:00');
    $this->actingAs($editor)
        ->patch(route('groups.settings.update', ['group' => $group]), ['reminders_enabled' => true, 'reminder_lead_days' => 3])
        ->assertSessionHasNoErrors();

    $this->travelTo('2026-11-02 09:00:00');
    $this->actingAs($editor)
        ->patch(route('groups.update', $group), ['description' => 'New about text.'])
        ->assertSessionHasNoErrors();

    $this->actingAs($editor)
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('settings.lastChanged', ['name' => 'Ruth Okafor', 'date' => '2026-10-24']));
});

it('carries no last-changed line off the Settings section, or before anyone has saved the settings', function () {
    $group = settingsGroup();
    $scheduler = settingsMemberOf($group, role: Role::Scheduler);

    $this->actingAs($scheduler)
        ->get(route('groups.show', ['group' => $group, 'section' => 'settings']))
        ->assertInertia(fn (Assert $page) => $page->where('settings.lastChanged', null));

    $this->actingAs($scheduler)
        ->patch(route('groups.settings.update', ['group' => $group]), ['reminders_enabled' => true, 'reminder_lead_days' => 3])
        ->assertSessionHasNoErrors();
    $this->actingAs($scheduler)
        ->get(route('groups.show', ['group' => $group]))
        ->assertInertia(fn (Assert $page) => $page->where('settings.lastChanged', null));
});

// --- Saving returns to the Settings tab -------------------------------------

it('returns the Scheduler to the Settings tab after saving Emails to members', function () {
    $group = settingsGroup();
    $settingsUrl = route('groups.show', ['group' => $group, 'section' => 'settings']);

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->from($settingsUrl)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'reminders_enabled' => false,
            'reminder_lead_days' => 3,
        ])
        ->assertRedirect($settingsUrl)
        ->assertSessionHasNoErrors();
});

it('returns a validation error to the Settings tab', function () {
    $group = settingsGroup();
    $settingsUrl = route('groups.show', ['group' => $group, 'section' => 'settings']);

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->from($settingsUrl)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'reminders_enabled' => true,
            'reminder_lead_days' => 0,
        ])
        ->assertRedirect($settingsUrl)
        ->assertSessionHasErrors('reminder_lead_days');
});

it('returns the Scheduler to the Settings tab after saving the Empty-desk alert', function () {
    $group = settingsGroup();
    $settingsUrl = route('groups.show', ['group' => $group, 'section' => 'settings']);

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->from($settingsUrl)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'empty_desk_alert_enabled' => true,
            'empty_desk_days_ahead' => 3,
            'watched_shift_kinds' => [],
        ])
        ->assertRedirect($settingsUrl)
        ->assertSessionHasNoErrors();
});

it('returns an Empty-desk validation error to the Settings tab', function () {
    $group = settingsGroup();
    $settingsUrl = route('groups.show', ['group' => $group, 'section' => 'settings']);

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->from($settingsUrl)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'empty_desk_alert_enabled' => true,
            'empty_desk_days_ahead' => 0,
            'watched_shift_kinds' => [],
        ])
        ->assertRedirect($settingsUrl)
        ->assertSessionHasErrors('empty_desk_days_ahead');
});

it('returns the Scheduler to the Settings tab after saving the Self-serve settings', function () {
    $group = settingsGroup();
    $settingsUrl = route('groups.show', ['group' => $group, 'section' => 'settings']);

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->from($settingsUrl)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'self_serve_shifts' => true,
            'self_serve_unit_minutes' => 45,
        ])
        ->assertRedirect($settingsUrl)
        ->assertSessionHasNoErrors();
});

it('returns a Self-serve validation error to the Settings tab', function () {
    $group = settingsGroup();
    $settingsUrl = route('groups.show', ['group' => $group, 'section' => 'settings']);

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->from($settingsUrl)
        ->patch(route('groups.settings.update', ['group' => $group]), [
            'self_serve_shifts' => true,
            'self_serve_unit_minutes' => 5,
        ])
        ->assertRedirect($settingsUrl)
        ->assertSessionHasErrors('self_serve_unit_minutes');
});

it('returns the Scheduler to the Settings tab after every shift-kind write', function () {
    $group = settingsGroup();
    $kind = ShiftKind::factory()->create(['group_id' => $group->id, 'sort_order' => 0]);
    $other = ShiftKind::factory()->create(['group_id' => $group->id, 'sort_order' => 1]);
    $scheduler = settingsMemberOf($group, role: Role::Scheduler);
    $settingsUrl = route('groups.show', ['group' => $group, 'section' => 'settings']);

    $writes = [
        ['post', route('groups.shift-kinds.store', ['group' => $group]), ['name' => 'Highlights tour']],
        ['patch', route('shift-kinds.update', ['shiftKind' => $kind]), ['name' => 'Front desk']],
        ['patch', route('shift-kinds.update', ['shiftKind' => $kind]), ['active' => false]],
        ['patch', route('shift-kinds.update', ['shiftKind' => $kind]), ['active' => true]],
        ['patch', route('shift-kinds.update', ['shiftKind' => $kind]), ['off_site' => true]],
        ['patch', route('groups.shift-kinds.reorder', ['group' => $group]), ['ids' => [$other->id, $kind->id]]],
    ];

    foreach ($writes as [$method, $url, $body]) {
        $this->actingAs($scheduler)
            ->from($settingsUrl)
            ->{$method}($url, $body)
            ->assertRedirect($settingsUrl)
            ->assertSessionHasNoErrors();
    }
});

it('returns a shift-kind validation error to the Settings tab', function () {
    $group = settingsGroup();
    ShiftKind::factory()->create(['group_id' => $group->id, 'name' => 'Desk']);
    $settingsUrl = route('groups.show', ['group' => $group, 'section' => 'settings']);

    $this->actingAs(settingsMemberOf($group, role: Role::Scheduler))
        ->from($settingsUrl)
        ->post(route('groups.shift-kinds.store', ['group' => $group]), ['name' => 'Desk'])
        ->assertRedirect($settingsUrl)
        ->assertSessionHasErrors('name');
});

// --- The French path ----------------------------------------------------------

it('resolves the Settings section under its French path segment /fr/groupes/{group}/parametres', function () {
    $group = settingsGroup();
    $scheduler = settingsMemberOf($group, role: Role::Scheduler);
    $plain = settingsMemberOf($group);

    $this->withLocaleRoutes('fr', function () use ($group, $scheduler, $plain) {
        $this->actingAs($scheduler)
            ->get("/fr/groupes/{$group->slug}/parametres")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('locale', 'fr')
                ->where('section', 'settings')
                ->where('settings.reminders.leadDays', 5));

        $this->actingAs($plain)
            ->get("/fr/groupes/{$group->slug}/parametres")
            ->assertForbidden();
    });
});

// --- Inactive Groups are read-only (#839, ADR-0036 §2) ------------------------

it('refuses a Settings write on an archived Group while its page still opens', function () {
    $group = Group::factory()->program()->publicListing()->archived()->create(['reminders_enabled' => true, 'reminder_lead_days' => 5]);
    $chair = settingsMemberOf($group, role: Role::Chair);

    $this->actingAs($chair)
        ->get(route('groups.show', ['group' => $group]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('group.archived', true)->where('can.manageSettings', false));

    $this->actingAs($chair)
        ->patch(route('groups.settings.update', ['group' => $group]), ['reminders_enabled' => false, 'reminder_lead_days' => 3])
        ->assertForbidden();

    expect($group->fresh()->reminder_lead_days)->toBe(5);
});

it('refuses a Settings write on an expired time-boxed Group while its page still opens', function () {
    $group = Group::factory()->program()->publicListing()->timeBoxed()->create([
        'end_date' => now()->subDay()->toDateString(),
        'reminders_enabled' => true,
        'reminder_lead_days' => 5,
    ]);
    $chair = settingsMemberOf($group, role: Role::Chair);

    $this->actingAs($chair)
        ->get(route('groups.show', ['group' => $group]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('can.manageSettings', false));

    $this->actingAs($chair)
        ->post(route('groups.shift-kinds.store', ['group' => $group]), ['name' => 'Desk'])
        ->assertForbidden();

    expect(ShiftKind::count())->toBe(0);
});

it('refuses the super-tier a Settings write on an archived Group', function () {
    $group = Group::factory()->program()->publicListing()->archived()->create(['reminder_lead_days' => 5]);

    $this->actingAs(Member::factory()->superTier()->create())
        ->patch(route('groups.settings.update', ['group' => $group]), ['reminders_enabled' => false, 'reminder_lead_days' => 3])
        ->assertForbidden();

    expect($group->fresh()->reminder_lead_days)->toBe(5);
});
