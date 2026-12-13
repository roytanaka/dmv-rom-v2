/**
 * The Shift dialog's date and times (#1003). A Shift starts and ends on the same day, so the
 * New shift dialog asks for one date and two grid times (ADR-0028), not two full date-times.
 * It still sends the `starts_at` / `ends_at` pair the server reads on the org wall clock
 * (`App\Support\OrgTime`); the server's `after:starts_at` rule is the enforcing check, and
 * {@see endsAfterStart} is the client's matching predicate.
 *
 * ── Purity ───────────────────────────────────────────────────────────────────
 *   Pure functions of `YYYY-MM-DD` dates and `HH:mm` times. Today comes in as an argument
 *   (the server's org-wall-clock `today`), so nothing here reads a clock.
 */

/** The dialog's three fields: a `YYYY-MM-DD` date and two `HH:mm` times. */
export type ShiftDayTimes = { date: string; starts_time: string; ends_time: string };

/**
 * The date a new Shift starts on: today when today falls inside the Schedule's
 * `[startsOn, endsOn]`, otherwise the Schedule's first day. ISO dates compare as strings.
 */
export function defaultShiftDate(today: string, startsOn: string, endsOn: string): string {
    return today >= startsOn && today <= endsOn ? today : startsOn;
}

/**
 * Whether the end time falls after the start time. True until both are picked, so the dialog
 * shows no error on a half-filled form. Zero-padded `HH:mm` values compare as strings.
 */
export function endsAfterStart(startsTime: string, endsTime: string): boolean {
    return startsTime === '' || endsTime === '' || endsTime > startsTime;
}

/** The `YYYY-MM-DDTHH:mm` pair the Shift endpoints take, both on the dialog's one date. */
export function toShiftInstants({ date, starts_time, ends_time }: ShiftDayTimes): { starts_at: string; ends_at: string } {
    return { starts_at: `${date}T${starts_time}`, ends_at: `${date}T${ends_time}` };
}

/** A Shift's wall-clock `YYYY-MM-DDTHH:mm` start and end, split into the dialog's fields. */
export function splitShiftInstants(startsAt: string, endsAt: string): ShiftDayTimes {
    return { date: startsAt.slice(0, 10), starts_time: startsAt.slice(11, 16), ends_time: endsAt.slice(11, 16) };
}
