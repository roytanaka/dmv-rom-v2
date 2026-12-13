/**
 * The Shift card's "N needed" count beside Sign up (#969, Feedback item 107).
 *
 * A Volunteer sees how many places are still open right next to the button that takes one.
 * `ShiftCard.vue` decides when Sign up shows and renders the count only there; this module
 * gives the number. The "taken" counter on the time row stays for everyone else.
 */
import type { ShiftAgendaItem } from '@/types';

/** The free seats on a Shift, or `null` when none is left. */
export function seatsNeeded(shift: Pick<ShiftAgendaItem, 'taken' | 'capacity'>): number | null {
    const free = shift.capacity - shift.taken;

    return free > 0 ? free : null;
}
