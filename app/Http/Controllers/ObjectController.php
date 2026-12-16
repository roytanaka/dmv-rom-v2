<?php

namespace App\Http\Controllers;

use App\Enums\ObjectStatus;
use App\Http\Requests\HeldObjectsRequest;
use App\Http\Requests\StoreObjectRequest;
use App\Http\Requests\UpdateObjectRequest;
use App\Models\Group;
use App\Models\HandlingObject;
use App\Support\Objects\HeldObjects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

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
     * Add an Available Object to the route-bound Group. The name, optional comment and optional
     * Folder come from the Form Request whitelist. Returns to the page the officer added from (the
     * Objects tab, in its locale) with the new Object selected (#1061, ADR-0039 §3).
     */
    public function store(StoreObjectRequest $request, Group $group): RedirectResponse
    {
        $object = $group->objects()->create([
            ...$request->validated(),
            'status' => ObjectStatus::Available,
        ]);

        $tab = strtok(url()->previous(), '?');

        return redirect()->to($tab.'?'.http_build_query(['object' => $object->id]));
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

    /**
     * The number of future Sign-ups carrying the Object (#1061, ADR-0039 §3a). The tab fetches it
     * before Mark Unavailable or Archive to warn the officer; the change is allowed either way.
     * A data endpoint (JSON, non-localized), gated like the writes: 404 while the Group keeps no
     * Objects, then the HandlingObjectPolicy's `manage`.
     */
    public function upcoming(HandlingObject $object): JsonResponse
    {
        abort_unless($object->group->has_objects, 404);
        Gate::authorize('manage', [HandlingObject::class, $object->group]);

        return response()->json(['count' => $object->signUps()->upcoming()->count()]);
    }

    /**
     * The Group's Objects already held at a time the picker is about to reserve them for (#1061,
     * ADR-0039 §7), so the picker can show each as "Taken at :when" before save. Validated and
     * authorized by its Form Request; {@see HeldObjects} answers. JSON: each held Object and the
     * start of the Shift holding it, in UTC.
     */
    public function held(HeldObjectsRequest $request, Group $group): JsonResponse
    {
        return response()->json(['held' => HeldObjects::at($group, $request->user(), $request->validated())]);
    }
}
