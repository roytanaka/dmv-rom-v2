<?php

namespace App\Http\Controllers;

use App\Enums\ObjectStatus;
use App\Http\Requests\StoreObjectRequest;
use App\Http\Requests\UpdateObjectRequest;
use App\Models\Group;
use App\Models\HandlingObject;
use App\Models\Shift;
use App\Support\OrgTime;
use App\Support\Scheduling\ObjectClash;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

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
    public function upcoming(Request $request, HandlingObject $object): JsonResponse
    {
        $group = $object->group;
        abort_unless($group->has_objects, 404);
        abort_unless($request->user()->can('manage', [HandlingObject::class, $group]), 403);

        return response()->json(['count' => $object->signUps()->upcoming()->count()]);
    }

    /**
     * The Group's Objects already held at a time the picker is about to reserve them for (#1061,
     * ADR-0039 §7), so the picker can show each as "Taken at :when" before save. The time is an
     * existing Shift (`shift`, a take or a placement) or a written one (`starts_at` on the org wall
     * clock, `units`, optional `shift_kind_id`: write my shift). `editing` names the Shift an owner
     * is editing, so their own seat is not held against them. The same {@see ObjectClash} pass the
     * save runs; the save's check stays the rule. JSON: each held Object and the start of the Shift
     * holding it, in UTC.
     *
     * Gated like the tab: 404 unless the Group keeps Objects and runs scheduling, then members only
     * (HandlingObjectPolicy `view`). A Shift of another Group is a 404.
     */
    public function held(Request $request, Group $group): JsonResponse
    {
        abort_unless($group->has_objects && $group->has_scheduling, 404);
        abort_unless($request->user()->can('view', [HandlingObject::class, $group]), 403);

        $request->validate([
            'shift' => ['required_without:starts_at', 'integer'],
            'starts_at' => ['required_without:shift', 'date'],
            'units' => ['required_with:starts_at', 'integer', 'min:1', 'max:'.Shift::SELF_SERVE_MAX_UNITS],
            'shift_kind_id' => ['nullable', 'integer'],
            'editing' => ['nullable', 'integer'],
        ]);

        if ($request->filled('shift')) {
            $candidate = $group->shifts()->with('kind')->findOrFail($request->integer('shift'));
        } else {
            $startsAt = CarbonImmutable::parse(OrgTime::toUtc($request->string('starts_at')->toString()), 'UTC');
            $candidate = new Shift([
                'starts_at' => $startsAt,
                'ends_at' => Shift::deriveEndsAt($startsAt, $request->integer('units'), $group->self_serve_unit_minutes),
            ]);
            $candidate->setRelation('kind', $request->filled('shift_kind_id')
                ? $group->shiftKinds()->find($request->integer('shift_kind_id'))
                : null);
        }

        $ownSignUp = $request->filled('editing')
            ? $group->shifts()->findOrFail($request->integer('editing'))
                ->signUps()->where('member_id', $request->user()->getKey())->first()
            : null;

        $clashes = ObjectClash::against(
            $candidate,
            $group->objects()->listed()->pluck('id')->all(),
            $ownSignUp?->getKey(),
        );

        return response()->json([
            'held' => $clashes
                ->map(fn (array $clash): array => [
                    'id' => $clash['object']->id,
                    'startsAt' => $clash['shift']->starts_at->toIso8601String(),
                ])
                ->values()
                ->all(),
        ]);
    }
}
