<?php

namespace App\Http\Controllers;

use App\Enums\ObjectStatus;
use App\Http\Requests\StoreObjectRequest;
use App\Http\Requests\UpdateObjectRequest;
use App\Models\Group;
use App\Models\HandlingObject;
use Illuminate\Http\RedirectResponse;

/**
 * Maintaining a Group's Objects (#584, #1058, ADR-0026 §3, ADR-0039 §3a): add, rename, comment and
 * change the status of the handling collection a Gallery Interpreter takes onto the floor, edited
 * by a Scheduler or Chair. Every mutation is structurally authorized in its Form Request, which
 * delegates to the HandlingObjectPolicy's `manage` gate (#1059). There is no delete: an Object is
 * archived and restored, never removed, so the Sign-ups already reserving it keep their name.
 * There is no order either — Objects are always listed A to Z.
 */
class ObjectController extends Controller
{
    /**
     * Add an Available Object to the route-bound Group. The name and optional comment come from
     * the Form Request whitelist.
     */
    public function store(StoreObjectRequest $request, Group $group): RedirectResponse
    {
        $group->objects()->create([
            ...$request->validated(),
            'status' => ObjectStatus::Available,
        ]);

        return back();
    }

    /**
     * Rename an Object, edit its comment, or change its status. The fields come from the Form
     * Request whitelist. A move to Unavailable or Archived is accepted even while future Sign-ups
     * carry the Object; those Sign-ups keep it (ADR-0039 §3a).
     */
    public function update(UpdateObjectRequest $request, HandlingObject $object): RedirectResponse
    {
        $object->update($request->validated());

        return back();
    }
}
