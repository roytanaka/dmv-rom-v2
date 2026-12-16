<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateGroupSettingsRequest;
use App\Models\Group;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * The Group Settings combined save (#1074, spec #1071, ADR-0027 §3): the Settings tab's one Save.
 * The Form Request gates each submitted section and validates every field before this runs, so
 * the write is all or nothing. The `can` hints on the page are UI hints only.
 */
class GroupSettingsController extends Controller
{
    /**
     * Fields that are not columns on the Group: each submitted one is written by its own step.
     */
    private const NON_GROUP_FIELDS = ['watched_shift_kinds'];

    /**
     * Save the submitted sections on the route-bound Group in one transaction, and stamp the
     * Group's last-changed line with the actor. The empty-desk watch list sets the flag on the
     * Group's own kinds only: the kinds on it are watched, every other kind is cleared.
     */
    public function update(UpdateGroupSettingsRequest $request, Group $group): RedirectResponse
    {
        DB::transaction(function () use ($request, $group): void {
            $group->update([
                ...$request->safe()->except(self::NON_GROUP_FIELDS),
                ...Group::settingsStamp($request->user()),
            ]);

            if (in_array('empty_desk', $request->submittedSections(), true)) {
                $watched = $request->validated('watched_shift_kinds');
                $group->shiftKinds()->whereIn('id', $watched)->update(['alert_when_empty' => true]);
                $group->shiftKinds()->whereNotIn('id', $watched)->update(['alert_when_empty' => false]);
            }
        });

        return back();
    }
}
