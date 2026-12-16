<?php

namespace App\Http\Requests;

use App\Http\Controllers\ShiftController;
use App\Models\Shift;
use App\Policies\ShiftPolicy;

/**
 * Bulk-deleting Shifts on the same filter that created them (#362, PRD #352, ADR-0021 §2)
 * — legacy's skip-dates job without a field. The filter rules live in
 * {@see BulkShiftFilterRequest}.
 *
 * Authorization is the schedule-admin gate on the route-bound Schedule
 * ({@see ShiftPolicy::deleteAny}); the per-row zero-Sign-ups rule is *not* an authority
 * question and is not enforced here — a Shift with Members on it is skipped and reported,
 * and the batch deletes the rest ({@see ShiftController::bulkDestroy}).
 */
class BulkDeleteShiftRequest extends BulkShiftFilterRequest
{
    /**
     * Authorize against the ShiftPolicy: the actor must administer scheduling for the
     * route-bound Schedule's Group (a Scheduler / Chair / super-tier, scheduling on).
     */
    public function authorize(): bool
    {
        return $this->user()->can('deleteAny', [Shift::class, $this->route('schedule')]);
    }
}
