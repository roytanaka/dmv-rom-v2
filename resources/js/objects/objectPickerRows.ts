/**
 * The Object picker's rows and their disabled states (#1061, ADR-0039 §7). An Unavailable Object
 * shows disabled with "Unavailable". An Object another Sign-up holds at the time the dialog would
 * reserve it for shows disabled with "Taken at" and the start of the Shift holding it. Unavailable
 * wins when both apply. The server's clash check on save stays the rule; this only shows the
 * answer early. Kept free of Vue so Node's test runner can exercise it directly.
 */

type PickerOption = { id: number; name: string; status: 'available' | 'unavailable' | 'archived' };
type Held = { id: number; startsAt: string };

export type ObjectPickerRow<T extends PickerOption> = T & {
    disabled: boolean;
    reason: 'unavailable' | 'taken' | null;
    // The holding Shift's start, a UTC instant, when the row is taken.
    takenAt: string | null;
};

export function objectPickerRows<T extends PickerOption>(options: T[], held: Held[]): ObjectPickerRow<T>[] {
    const heldAt = new Map(held.map((hold) => [hold.id, hold.startsAt]));

    return options.map((option) => {
        if (option.status === 'unavailable') {
            return { ...option, disabled: true, reason: 'unavailable', takenAt: null };
        }

        const takenAt = heldAt.get(option.id) ?? null;

        return { ...option, disabled: takenAt !== null, reason: takenAt !== null ? 'taken' : null, takenAt };
    });
}

/**
 * The chosen Objects as the picker's removable chips, A to Z. A chip comes from the options, or,
 * on an owner's edit, from the Objects the seat already carries (`kept`): one since made Archived
 * is no longer an option, yet the seat keeps it (ADR-0039 §3a), so it still shows, with its
 * status, and the owner can remove it.
 */
export function objectPickerChips<T extends PickerOption>(options: T[], kept: PickerOption[], selectedIds: number[]): PickerOption[] {
    const byId = new Map<number, PickerOption>([...kept, ...options].map((option) => [option.id, option]));

    return selectedIds
        .map((id) => byId.get(id))
        .filter((option): option is PickerOption => option !== undefined)
        .sort((a, b) => a.name.localeCompare(b.name));
}
