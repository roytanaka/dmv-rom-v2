// The Save bar's unsaved-change count (#1074), pure so it tests without a DOM: one per field whose
// value differs from the saved one. A list of ids is one field, compared as a set, so ticking
// boxes in another order is no change. A list of rows (an Applicant's languages) is one field too,
// each row compared by its values.

type Row = Readonly<Record<string, string | number | boolean | null>>;
export type Value = string | number | boolean | null | File | readonly (string | number)[] | readonly Row[];

// A row's values, its keys sorted, so two rows with the same values match. A number and its
// string are kept apart.
const itemKey = (item: string | number | Row): string =>
    typeof item === 'object' ? JSON.stringify(item, Object.keys(item).sort()) : `${typeof item}:${item}`;

// The same items, each as many times, in any order.
const sameItems = (a: readonly (string | number | Row)[], b: readonly (string | number | Row)[]): boolean => {
    if (a.length !== b.length) return false;

    const left = new Map<string, number>();
    for (const item of a) left.set(itemKey(item), (left.get(itemKey(item)) ?? 0) + 1);
    for (const item of b) {
        const remaining = left.get(itemKey(item)) ?? 0;
        if (remaining === 0) return false;
        left.set(itemKey(item), remaining - 1);
    }

    return true;
};

// A picked file is one field, changed while it is picked: a File only ever equals itself.
const sameValue = (a: Value | undefined, b: Value | undefined): boolean => (Array.isArray(a) && Array.isArray(b) ? sameItems(a, b) : a === b);

export const countUnsavedChanges = <T extends Record<string, Value>>(saved: T, current: T): number =>
    Object.keys(saved).filter((field) => !sameValue(saved[field], current[field])).length;
