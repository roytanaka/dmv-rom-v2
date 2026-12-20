<?php

namespace App\Http\Controllers;

use App\Actions\AddDonor;
use App\Http\Requests\StoreDonorRequest;
use App\Http\Requests\UpdateDonorRequest;
use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Http\RedirectResponse;

/**
 * Add donor on a Friends Group roster (#1210, ADR-0038 §16): create a new Donor, or edit a Donor's
 * identity fields. An existing person found by the search joins through
 * {@see GroupMemberController::store} with Donor standing instead. Each write is authorized in its
 * Form Request through the GroupMemberPolicy. Behind the `people-records` flag.
 */
class GroupDonorController extends Controller
{
    public function store(StoreDonorRequest $request, Group $group, AddDonor $addDonor): RedirectResponse
    {
        $addDonor->add($group, $request->validated(), $request->user());

        return back();
    }

    public function update(UpdateDonorRequest $request, GroupMember $membership): RedirectResponse
    {
        $donor = $membership->member;
        $donor->forceFill($request->validated());
        $donor->markUpdatedBy($request->user());

        return back();
    }
}
