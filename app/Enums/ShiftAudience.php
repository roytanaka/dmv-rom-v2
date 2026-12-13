<?php

namespace App\Enums;

use App\Models\Shift;

/**
 * A Shift's audience (ADR-0021 §4) — who sees a Sign-up button on it. This is the
 * discovery filter, distinct from the two *floors* (may this person work at all); the
 * floors answer "may they", the audience answers "who is shown the offer".
 *
 * - `group` (default) — Members of the owning Group. The permissive case is always a
 *   deliberate choice, so the default is the narrow one, not legacy's `everyone`.
 * - `open` — any Member who can see the Schedule, so a Scheduler can invite the whole
 *   org to a Shift they cannot staff internally.
 * - `chosen` — Members of the Groups stored on the Shift ({@see Shift::audienceGroups()},
 *   #1012). Offered only while the owning Group has `chosen_audiences` on. Replaces legacy's
 *   hardcoded "MIS" union, committee id and subcommittee id; a saved group list fills the
 *   chosen Groups at save time and the Shift keeps no link to the list.
 *
 * Backed string enum: the stored value is the snake_case case value.
 */
enum ShiftAudience: string
{
    case Group = 'group';
    case Open = 'open';
    case Chosen = 'chosen';
}
