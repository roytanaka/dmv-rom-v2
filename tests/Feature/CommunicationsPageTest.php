<?php

use App\Enums\Role;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\Member;
use App\Support\Flags\Rollout;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;

/*
 * Officer Tools › Communications (#1160, spec #1158, ADR-0043 §1): one page for an org-wide
 * sender and the super-tier, behind the `communications` Feature flag. Asserted at the HTTP
 * seam: the rail row in the shared prop, the page's status and its Inertia props.
 */

function communicationsOn(): void
{
    Feature::for(Rollout::SCOPE)->activate('communications', ['everyone' => true]);
}

/** A Member holding one Role in a new active Group. A Chair is an org-wide sender. */
function communicationsRoleHolder(Role $role): Member
{
    $member = Member::factory()->create();
    $membership = GroupMember::factory()->create(['group_id' => Group::factory()->create()->id, 'member_id' => $member->id]);
    GroupMemberRole::factory()->role($role)->create(['group_member_id' => $membership->id]);

    return $member;
}

it('gives an org-wide sender the Communications row and page', function () {
    communicationsOn();

    $this->actingAs(communicationsRoleHolder(Role::Chair))
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('rail.officer.items', fn ($items) => collect($items)->contains('key', 'communications')));

    $this->get('/officer/communications')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('officer/Communications')->where('attachmentMaxMegabytes', 10));
});

it('gives the super-tier the Communications row and page', function () {
    communicationsOn();

    $this->actingAs(Member::factory()->superTier()->create())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('rail.officer.items', fn ($items) => collect($items)->contains('key', 'communications')));

    $this->get('/officer/communications')->assertOk();
});

it('hides the row from a Group Officer who is not an org-wide sender and refuses the page', function () {
    communicationsOn();

    $this->actingAs(communicationsRoleHolder(Role::Secretary))
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('rail.officer.items', fn ($items) => ! collect($items)->contains('key', 'communications')));

    $this->get('/officer/communications')->assertForbidden();
});

it('refuses a plain Member', function () {
    communicationsOn();

    $this->actingAs(Member::factory()->create())->get('/officer/communications')->assertForbidden();
});

it('answers 404 and shows no row while the flag is off', function () {
    $this->actingAs(Member::factory()->superTier()->create())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('rail.officer.items', fn ($items) => ! collect($items)->contains('key', 'communications')));

    $this->get('/officer/communications')->assertNotFound();
});

it('drops the Flash Messages rail row and its stub route', function () {
    communicationsOn();

    $this->actingAs(Member::factory()->superTier()->create())
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page->where('rail.officer.items', fn ($items) => ! collect($items)->contains('key', 'flash-messages')));

    $this->get('/officer/flash-messages')->assertNotFound();
});

it('serves the French twin', function () {
    communicationsOn();
    $this->actingAs(Member::factory()->superTier()->create());

    $this->withLocaleRoutes('fr', function () {
        $this->get('/fr/officier/communications')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('officer/Communications')->where('locale', 'fr'));
    });
});
