<?php

namespace App\Http\Requests\Concerns;

use App\Http\Controllers\GroupController;
use App\Models\Schedule;

/**
 * Refuse the owning Group's group-tour kind on an ordinary Schedule (#1006 follow-up).
 *
 * The group-tour kind goes on a Shift only through a Booking (#795, #796, ADR-0032), so an
 * ordinary Schedule's pickers leave it out ({@see GroupController}'s
 * `shiftKinds()`, #1003). Hiding it in the picker is not enough: a hand-made request could
 * still send its id. This rule is the server half of the same decision, shared by every Shift
 * write seam that takes a `shift_kind_id`.
 *
 * An edit may keep the kind a Shift already carries, so an old Shift stays editable, the same
 * way a retired kind does (#567, ADR-0021 §3).
 */
trait RefusesGroupTourKind
{
    protected function notTheGroupTourKind(Schedule $schedule, ?int $current = null): callable
    {
        return function (string $attribute, mixed $value, callable $fail) use ($schedule, $current): void {
            $groupTourKindId = $schedule->group->group_tour_shift_kind_id;

            if ($value === null || $groupTourKindId === null || $schedule->isGroupTour()) {
                return;
            }

            if ((int) $value === $groupTourKindId && (int) $value !== $current) {
                $fail('group.scheduling_panel.group_tour_kind_refused')->translate();
            }
        };
    }
}
