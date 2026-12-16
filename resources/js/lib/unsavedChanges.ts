// The Save bar's unsaved-change count (#1074), pure so it tests without a DOM: one per field whose
// value differs from the saved one. A list of ids is one field, compared as a set, so ticking
// boxes in another order is no change.

type Value = string | number | boolean | null | readonly (string | number)[];

const sameValue = (a: Value | undefined, b: Value | undefined): boolean => {
    if (Array.isArray(a) && Array.isArray(b)) {
        return a.length === b.length && a.every((item) => b.includes(item));
    }

    return a === b;
};

export const countUnsavedChanges = <T extends Record<string, Value>>(saved: T, current: T): number =>
    Object.keys(saved).filter((field) => !sameValue(saved[field], current[field])).length;
