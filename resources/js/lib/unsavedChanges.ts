// The Save bar's unsaved-change count (#1074), pure so it tests without a DOM: one per field whose
// value differs from the saved one. A list of ids is one field, compared as a set, so ticking
// boxes in another order is no change. A list of rows (an Applicant's languages) is one field too,
// each row compared by its values.

// A picked file is one field, changed while it is picked.
type Row = Readonly<Record<string, string | number | boolean | null>>;
export type Value = string | number | boolean | null | File | readonly (string | number)[] | readonly Row[];

// A row's values, its keys sorted, so two rows with the same values match.
const itemKey = (item: string | number | Row): string | number => (typeof item === 'object' ? JSON.stringify(item, Object.keys(item).sort()) : item);

const sameValue = (a: Value | undefined, b: Value | undefined): boolean => {
    if (Array.isArray(a) && Array.isArray(b)) {
        const keys = b.map(itemKey);

        return a.length === b.length && a.every((item) => keys.includes(itemKey(item)));
    }

    return a === b;
};

export const countUnsavedChanges = <T extends Record<string, Value>>(saved: T, current: T): number =>
    Object.keys(saved).filter((field) => !sameValue(saved[field], current[field])).length;
