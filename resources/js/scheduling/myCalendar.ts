/**
 * My Calendar's small pure helpers (spec #898), shared by the page, its month grid and its
 * entry card. No router, no network, no clock.
 */

/**
 * A Sign-up card's details line: its shift kind and Tour, either left out when missing. A Tour
 * named like the shift kind (a "Museum Highlights" Tour on a "Museum Highlights" Shift) is named
 * once, as the Dashboard names it.
 */
export function signUpDetails(shiftKind: string | null, tour: string | null): string[] {
    return [...new Set([shiftKind, tour].filter((part): part is string => !!part))];
}

/** A month as the `?month=` value, `YYYYMM`. */
export function monthParam(year: number, month: number): string {
    return `${year}${String(month).padStart(2, '0')}`;
}

/**
 * A day heading (`Tuesday, September 1`), as the Group Schedule's Agenda spells it. A plain
 * calendar date, parsed as local midnight so no zone shift lands it on the day before.
 */
export function formatDayHeading(date: string, locale: string): string {
    return new Intl.DateTimeFormat(locale, { weekday: 'long', month: 'long', day: 'numeric' }).format(new Date(`${date}T00:00:00`));
}
