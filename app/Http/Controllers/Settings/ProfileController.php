<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureSessionIdentity;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Support\ProfilePhotoStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        // Fresh, because these columns may not be hydrated on the authenticated model (strict mode).
        $member = $request->user()->fresh();

        return Inertia::render('settings/Profile', [
            'status' => $request->session()->get('status'),
            // The Records fields a Member sees about themself (ADR-0038 §3).
            'membership' => [
                'paid_through_year' => $member->paid_through_year,
                'membership_expiry' => $member->membership_expiry?->toDateString(),
                'membership_lifetime' => (bool) $member->membership_lifetime,
                'last_award_year' => $member->last_award_year,
                // The year the Member last renewed for (#941): ahead of the paid-through year
                // means renewed, payment pending (ADR-0038 §9).
                'renewal_year' => $member->renewal_year,
                'payment_pending' => $member->paymentPending(),
            ],
            // Whether the Member shows their photo to peers (#922, ADR-0038 §3).
            'photoPublic' => (bool) $member->photo_public,
            // Fine-grained, per-resource UI hint (ADR-0017 §9): may this member edit
            // this record? The server still enforces the action; this only drives
            // whether the form's controls render enabled.
            'can' => [
                'update' => $request->user()->can('update', $request->user()),
            ],
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, ProfilePhotoStorage $photos): RedirectResponse
    {
        $member = $request->user();

        // `photo` is a file, not a column — fill the text fields, then set photo_path
        // from the processed upload separately. current_password only re-authenticates.
        $member->fill($request->safe()->except('current_password', 'photo'));

        if ($member->isDirty('email')) {
            $member->email_verified_at = null;
        }

        $previousPath = null;

        if ($request->hasFile('photo')) {
            // Stash before storing so a failed save never leaves the member without a photo.
            // Read the raw attribute, not $member->photo_path: under strict mode an
            // unhydrated column (e.g. an actingAs/factory model) would throw (see photoUrl).
            $previousPath = $member->getAttributes()['photo_path'] ?? null;
            $member->photo_path = $photos->store($request->file('photo'));
        }

        if ($member->isDirty()) {
            $member->markUpdatedBy($member);
        }

        // A changed email is still the same person: keep the session's identity check in step (#1022).
        EnsureSessionIdentity::remember($request->session(), EnsureSessionIdentity::MEMBER_KEY, $member);

        if ($previousPath !== null) {
            $photos->delete($previousPath);
        }

        return to_route('settings.profile');
    }

    /**
     * Remove the member's profile photo entirely (#234): unlink the stored file — not
     * just null the column — so no picture lingers fetchable under its UUID URL, then
     * clear `photo_path` so rendering reverts to initials everywhere the member appears.
     */
    public function destroyPhoto(Request $request, ProfilePhotoStorage $photos): RedirectResponse
    {
        $member = $request->user();

        abort_unless($member->can('update', $member), 403);

        // Raw read for the same strict-mode reason as update() above.
        $photos->delete($member->getAttributes()['photo_path'] ?? null);
        $member->photo_path = null;
        $member->save();

        return to_route('settings.profile');
    }
}
