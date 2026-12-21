<?php

namespace App\Http\Controllers;

use App\Actions\RemoveDonor;
use App\Enums\MembershipStatus;
use App\Http\Requests\DeleteGroupMemberRequest;
use App\Http\Requests\StoreGroupMemberRequest;
use App\Http\Requests\UpdateGroupMemberRequest;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Support\Tours\QualificationRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Officer roster CRUD (#192, PRD #186) — the write seam for a Group's membership
 * roster, parallel to the read surface on {@see GroupController::show}. Every
 * mutation is structurally authorized in its Form Request, which delegates to the
 * GroupMemberPolicy (a Secretary or Chair of the Group, plus the super-tier). The
 * `can` props on the Roster tab are UI hints only — the server enforces here.
 *
 * "Removing" a member has two shapes: a resign — the default — is a soft status
 * change handled by {@see update()} (status set to Resigned, keeping the row and its
 * history); a hard-remove is the true row delete in {@see destroy()}, reserved for
 * the added-in-error case where no dependent records exist.
 */
class GroupMemberController extends Controller
{
    /**
     * Add one or more Members to a Group (#873). The owning Group comes from the route;
     * the Members, standing, and any roles come from the Form Request whitelist. Standing
     * defaults to Full when the request omits it and applies to every Member; roles come
     * only with a single Member. The batch runs in one transaction, so it lands whole or
     * not at all. The status rules (#793) treat the first standing as a change: a new
     * Trainee gets the trainee Tour, a new Full Member the starter Tours.
     */
    public function store(StoreGroupMemberRequest $request, Group $group, QualificationRules $rules): RedirectResponse
    {
        $data = $request->validated();
        $status = $data['status'] ?? MembershipStatus::Full->value;

        DB::transaction(function () use ($data, $status, $group, $rules) {
            foreach ($data['member_ids'] as $memberId) {
                $membership = $group->memberships()->create([
                    'member_id' => $memberId,
                    'status' => $status,
                ]);

                $this->syncRoles($membership, $data['roles'] ?? []);

                $membership->setRelation('group', $group);
                $rules->apply($membership, null);
            }
        });

        return back();
    }

    /**
     * Change a membership — its standing, leave window, and/or roles. A resign is
     * this edit with `status` set to Resigned. Roles are synced wholesale only when
     * the request carries them, so a standing-only edit never silently drops them.
     */
    public function update(UpdateGroupMemberRequest $request, GroupMember $membership, QualificationRules $rules): RedirectResponse
    {
        $data = $request->validated();
        $hasRoles = array_key_exists('roles', $data);
        $roles = $data['roles'] ?? [];
        unset($data['roles']);

        // The leave window belongs to On leave only (#892): any other standing, Resigned
        // included, clears it, as legacy does on a return to Active.
        if (($data['status'] ?? $membership->status->value) !== MembershipStatus::Loa->value) {
            $data['loa_start'] = null;
            $data['loa_end'] = null;
        }

        // A Position the officer changes drops its Legacy places (#1238): they no longer line
        // up with the text, so the Leadership card lists it after the ordered ones.
        if (array_key_exists('position', $data) && $data['position'] !== $membership->position) {
            $data['position_orders'] = null;
        }

        $from = $membership->status;

        // One transaction: a Resign removes the roles in the same write (#1011).
        DB::transaction(function () use ($membership, $data, $from, $rules, $hasRoles, $roles) {
            $membership->update($data);

            // The status rules (#793, ADR-0033 §7) run only on an actual change of standing.
            $rules->apply($membership, $from);

            if ($hasRoles) {
                $this->syncRoles($membership, $roles);
            }
        });

        return back();
    }

    /**
     * Hard-remove a membership — the added-in-error case. The Form Request has
     * already confirmed there are no dependent records; the row is deleted outright. Its
     * qualifications (#793) go with it by the foreign key's cascade and never block the delete.
     * On a Donor-standing membership in a Group that takes donors it is Remove a Donor (#1211),
     * which may delete the person too.
     */
    public function destroy(DeleteGroupMemberRequest $request, GroupMember $membership, RemoveDonor $removeDonor): RedirectResponse
    {
        if (RemoveDonor::appliesTo($membership, $request->user())) {
            $removeDonor->remove($membership, $request->user());

            return back();
        }

        $membership->delete();

        return back();
    }

    /**
     * Replace a membership's roles with the supplied set — the simplest sync for the
     * small officer-role set, where each save sends the complete intended state. The
     * capability-gating invariant on {@see GroupMemberRole} still guards
     * each write, the validation rule having already failed-closed on a bad role.
     * A departed membership takes none (#1011): roles sent with a Resign are dropped.
     *
     * @param  list<string>  $roles
     */
    private function syncRoles(GroupMember $membership, array $roles): void
    {
        $membership->roles()->delete();

        if (! $membership->confersAuthority()) {
            return;
        }

        foreach ($roles as $role) {
            $membership->roles()->create(['role' => $role]);
        }
    }
}
