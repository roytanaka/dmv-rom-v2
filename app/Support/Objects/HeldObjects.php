<?php

namespace App\Support\Objects;

use App\Models\Group;
use App\Models\Member;
use App\Models\Shift;
use App\Support\OrgTime;
use App\Support\Scheduling\ObjectClash;
use Carbon\CarbonImmutable;

/**
 * The Group's Objects already held at the time a picker would reserve them for (#1061, ADR-0039
 * §7), so the picker can show each as "Taken at :when" before save. The same {@see ObjectClash}
 * pass the save runs; the save's check stays the rule.
 */
class HeldObjects
{
    /**
     * Each listed Object another Sign-up holds at the candidate time, with the start of the Shift
     * holding it, in UTC. The candidate is an existing Shift of the Group (`shift`) or a written
     * one (`starts_at` on the org wall clock, `units`, optional `shift_kind_id`). `editing` names a
     * Shift whose viewer's own seat is not held against them. A Shift of another Group is a 404.
     *
     * @param  array{shift?: int|string|null, starts_at?: string|null, units?: int|string|null, shift_kind_id?: int|string|null, editing?: int|string|null}  $input
     * @return list<array{id: int, startsAt: string}>
     */
    public static function at(Group $group, Member $viewer, array $input): array
    {
        $ownSignUp = filled($input['editing'] ?? null)
            ? $group->shifts()->findOrFail((int) $input['editing'])->seatOf($viewer)
            : null;

        return ObjectClash::against(
            self::candidate($group, $input),
            $group->objects()->listed()->pluck('id')->all(),
            $ownSignUp?->getKey(),
        )
            ->map(fn (array $clash): array => [
                'id' => $clash['object']->id,
                'startsAt' => $clash['shift']->starts_at->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * The Shift the Objects would be reserved on: an existing one, or an unsaved one written from
     * a start and a unit count, its end derived as the self-serve save derives it.
     *
     * @param  array<string, mixed>  $input
     */
    private static function candidate(Group $group, array $input): Shift
    {
        if (filled($input['shift'] ?? null)) {
            return $group->shifts()->with('kind')->findOrFail((int) $input['shift']);
        }

        $startsAt = CarbonImmutable::parse(OrgTime::toUtc((string) $input['starts_at']), 'UTC');
        $candidate = new Shift([
            'starts_at' => $startsAt,
            'ends_at' => Shift::deriveEndsAt($startsAt, (int) $input['units'], $group->self_serve_unit_minutes),
        ]);

        return $candidate->setRelation('kind', filled($input['shift_kind_id'] ?? null)
            ? $group->shiftKinds()->find((int) $input['shift_kind_id'])
            : null);
    }
}
