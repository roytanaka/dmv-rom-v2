<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAudienceSettingsRequest;
use App\Models\Group;
use Illuminate\Http\RedirectResponse;

/**
 * The Group's "Choose who can sign up" write seam (#1012, ADR-0021 §4) — the Settings tab's card
 * (ADR-0027 §2), parallel to {@see GroupSelfServeSettingsController}. Authorized in the Form
 * Request on the SchedulePolicy `updateAudiences` gate. Turning it off leaves existing Chosen
 * Shifts as saved.
 */
class GroupAudienceSettingsController extends Controller
{
    /** Save the switch on the route-bound Group; nothing else on the Group is touched. */
    public function update(UpdateAudienceSettingsRequest $request, Group $group): RedirectResponse
    {
        $group->update($request->validated());

        return back();
    }
}
