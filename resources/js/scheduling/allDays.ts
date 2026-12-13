/**
 * The All days checkbox above the weekday checkboxes in the Bulk create and Bulk assign
 * dialogs (#1002). Day numbers are Carbon's (0 = Sunday … 6 = Saturday), the same list the
 * form already sends as `days_of_week`, so the payload does not change.
 */

export const ALL_DAYS: readonly number[] = [0, 1, 2, 3, 4, 5, 6];

// Ticking All days picks every day; unticking it clears them.
export const toggleAllDays = (checked: boolean): number[] => (checked ? [...ALL_DAYS] : []);

// Ticked when all seven are chosen, unticked when none are, indeterminate in between.
export const allDaysState = (days: readonly number[]): { checked: boolean; indeterminate: boolean } => {
    const chosen = ALL_DAYS.filter((day) => days.includes(day)).length;

    return { checked: chosen === ALL_DAYS.length, indeterminate: chosen > 0 && chosen < ALL_DAYS.length };
};
