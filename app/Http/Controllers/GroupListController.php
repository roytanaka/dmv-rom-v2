<?php

namespace App\Http\Controllers;

use App\Http\Requests\SaveGroupListRequest;
use App\Models\Group;
use App\Models\GroupList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * DMV Settings › Group lists (#1012, ADR-0021 §4, ADR-0036 §3): the super-tier's saved group
 * lists, such as "MIS". A Shift form uses a list to fill its chosen Groups in one step; the Shift
 * keeps the Groups, so creating, editing or deleting a list never changes a saved Shift.
 * Every action gates on `administer-groups`, which only the super-tier `Gate::before` grants.
 */
class GroupListController extends Controller
{
    /** The section: every list with its Groups, and the Groups a list may hold. */
    public function index(): Response
    {
        Gate::authorize('administer-groups');

        return Inertia::render('officer/settings/GroupLists', [
            ...DmvSettingsController::shell(),
            'lists' => GroupList::query()
                ->with(['groups' => fn ($query) => $query->orderBy('name')])
                ->orderBy('name')
                ->get()
                ->map(fn (GroupList $list) => [
                    'id' => $list->id,
                    'name' => $list->name,
                    'groups' => $list->groups->map(fn (Group $group) => ['id' => $group->id, 'name' => $group->name])->all(),
                ])
                ->all(),
            'groups' => Group::query()->audienceChoices()->get(['id', 'name'])
                ->map(fn (Group $group) => ['id' => $group->id, 'name' => $group->name])
                ->all(),
        ]);
    }

    public function store(SaveGroupListRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            GroupList::create(['name' => $request->validated('name')])
                ->groups()->sync($request->validated('group_ids'));
        });

        return back();
    }

    public function update(SaveGroupListRequest $request, GroupList $groupList): RedirectResponse
    {
        DB::transaction(function () use ($request, $groupList): void {
            $groupList->update(['name' => $request->validated('name')]);
            $groupList->groups()->sync($request->validated('group_ids'));
        });

        return back();
    }

    public function destroy(GroupList $groupList): RedirectResponse
    {
        Gate::authorize('administer-groups');

        $groupList->delete();

        return back();
    }
}
