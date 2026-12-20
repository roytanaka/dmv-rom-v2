<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeleteDonationRequest;
use App\Http\Requests\StoreDonationRequest;
use App\Http\Requests\UpdateDonationRequest;
use App\Models\Donation;
use App\Models\GroupMember;
use Illuminate\Http\RedirectResponse;

/**
 * Keeping a membership's Donations (#1212, ADR-0038 §16) from the roster's Donations dialog: add,
 * change and delete. Every write is authorized in its Form Request through the DonationPolicy and
 * records who made it.
 */
class DonationController extends Controller
{
    public function store(StoreDonationRequest $request, GroupMember $membership): RedirectResponse
    {
        $membership->donations()->create([
            ...$request->validated(),
            'created_by' => $request->user()->id,
            'updated_by' => $request->user()->id,
        ]);

        return back();
    }

    public function update(UpdateDonationRequest $request, Donation $donation): RedirectResponse
    {
        $donation->update([
            ...$request->validated(),
            'updated_by' => $request->user()->id,
        ]);

        return back();
    }

    public function destroy(DeleteDonationRequest $request, Donation $donation): RedirectResponse
    {
        $donation->delete();

        return back();
    }
}
