// A long form's Save bar (#1101, spec #1100): one helper owns the saved baseline and derives the
// unsaved-change count, Discard, the error count and the index's per-section error dots. Every
// long form (Group Settings, DMV Settings › Group, Profile, Member record, Applicant record,
// Renewal settings) uses it; the page keeps its own fields, sections and submit.
import { computed, nextTick, ref } from 'vue';
import { countUnsavedChanges, type Value } from '../lib/unsavedChanges.ts';

type Values = Record<string, Value>;

// The part of Inertia's useForm the Save bar reads and drives.
export interface SaveBarForm<T extends Values> {
    data(): T;
    errors: Partial<Record<string, string>>;
    defaults(values: T): unknown;
    reset(): unknown;
    clearErrors(): unknown;
}

export interface SaveBarOptions<T extends Values> {
    // The values as the server holds them, read from the page's props.
    baseline: () => T;
    // The form's sections and the fields whose errors flag each in the index.
    sections?: () => readonly SaveBarSection[];
    // The fields the page sends, when it sends fewer than all (a section hidden from the viewer).
    fields?: () => readonly (keyof T & string)[];
}

export interface SaveBarSection {
    id: string;
    fields: readonly string[];
}

export function useSaveBar<T extends Values>(form: SaveBarForm<T>, options: SaveBarOptions<T>) {
    const baseline = ref(options.baseline()) as { value: T };

    const pick = (values: T): Values => {
        const fields = options.fields?.();

        return fields === undefined ? values : Object.fromEntries(fields.map((field) => [field, values[field]]));
    };
    const unsavedCount = computed(() => countUnsavedChanges(pick(baseline.value), pick(form.data())));

    // An error keyed `kinds.0` belongs to `kinds`.
    const errorKeys = computed(() => Object.keys(form.errors));
    const errorKeyOf = (field: string): string | undefined => errorKeys.value.find((key) => key === field || key.startsWith(`${field}.`));
    const fieldHasError = (field: string): boolean => errorKeyOf(field) !== undefined;
    const fieldError = (field: string): string | undefined => {
        const key = errorKeyOf(field);

        return key === undefined ? undefined : form.errors[key];
    };
    const errorCount = computed(() => errorKeys.value.length);
    const sectionHasError = (id: string): boolean =>
        options
            .sections?.()
            .find((section) => section.id === id)
            ?.fields.some(fieldHasError) ?? false;

    // Back to the saved values, errors cleared.
    const discard = (): void => {
        form.defaults({ ...baseline.value });
        form.reset();
        form.clearErrors();
    };

    // A field the server moved on its own (activation sets the next award year): its new value is
    // saved, so it never counts as unsaved; the page's other edits stay as they are.
    const adopt = (values: Partial<T>): void => {
        baseline.value = { ...baseline.value, ...values };
    };

    // After a successful save: once the page has re-rendered with the server's fresh props, they
    // are the new baseline (the server may have trimmed or normalized a value). Pass as onSuccess.
    const saved = (): Promise<void> =>
        nextTick(() => {
            baseline.value = options.baseline();
            discard();
        });

    return { unsavedCount, errorCount, fieldHasError, fieldError, sectionHasError, discard, saved, adopt };
}
