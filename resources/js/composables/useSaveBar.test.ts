// A long form's Save bar (#1101, spec #1100): the unsaved count, Discard, the error count and
// the index's per-section error dots, against a stand-in for Inertia's form, without a DOM.
import assert from 'node:assert/strict';
import test from 'node:test';
import { reactive } from 'vue';
import { useSaveBar } from './useSaveBar.ts';

type Values = { name: string; days: number; kinds: number[] };

// What Inertia's useForm gives a page: its fields, the errors, and defaults/reset/clearErrors.
const fakeForm = (initial: Values) => {
    let defaults: Values = { ...initial, kinds: [...initial.kinds] };
    const form = reactive({
        ...initial,
        errors: {} as Record<string, string>,
        data: (): Values => ({ name: form.name, days: form.days, kinds: form.kinds }),
        defaults: (values: Values) => (defaults = values),
        reset: () => Object.assign(form, { ...defaults, kinds: [...defaults.kinds] }),
        clearErrors: () => (form.errors = {}),
    });

    return form;
};

test('an untouched form has nothing unsaved; each changed field counts once', () => {
    const form = fakeForm({ name: 'Docents', days: 3, kinds: [1, 2] });
    const { unsavedCount } = useSaveBar(form, { baseline: () => ({ name: 'Docents', days: 3, kinds: [1, 2] }) });

    assert.equal(unsavedCount.value, 0);

    form.name = 'Guides';
    form.kinds = [2, 1];
    assert.equal(unsavedCount.value, 1);

    form.days = 5;
    assert.equal(unsavedCount.value, 2);
});

test('Discard puts every field back to the saved values and clears the errors', () => {
    const form = fakeForm({ name: 'Docents', days: 3, kinds: [1, 2] });
    const { unsavedCount, discard } = useSaveBar(form, { baseline: () => ({ name: 'Docents', days: 3, kinds: [1, 2] }) });
    form.name = 'Guides';
    form.kinds = [1];
    form.errors = { name: 'Too long.' };

    discard();

    assert.deepEqual(form.data(), { name: 'Docents', days: 3, kinds: [1, 2] });
    assert.equal(unsavedCount.value, 0);
    assert.deepEqual(form.errors, {});
});

const SECTIONS = [
    { id: 'identity', fields: ['name'] },
    { id: 'shifts', fields: ['days', 'kinds'] },
    { id: 'archive', fields: [] },
];

test('the error count counts every error, and a section is flagged by an error on one of its fields', () => {
    const form = fakeForm({ name: 'Docents', days: 3, kinds: [1, 2] });
    const { errorCount, sectionHasError } = useSaveBar(form, { baseline: () => form.data(), sections: () => SECTIONS });

    assert.equal(errorCount.value, 0);
    assert.equal(sectionHasError('identity'), false);

    form.errors = { days: 'Too many.', group: 'Archived.' };

    assert.equal(errorCount.value, 2);
    assert.equal(sectionHasError('shifts'), true);
    assert.equal(sectionHasError('identity'), false);
    assert.equal(sectionHasError('archive'), false);
});

test('an error keyed `kinds.0` belongs to `kinds`, and its message is the field error', () => {
    const form = fakeForm({ name: 'Docents', days: 3, kinds: [1, 2] });
    const { sectionHasError, fieldHasError, fieldError } = useSaveBar(form, { baseline: () => form.data(), sections: () => SECTIONS });

    form.errors = { 'kinds.0': 'No such kind.' };

    assert.equal(sectionHasError('shifts'), true);
    assert.equal(fieldHasError('kinds'), true);
    assert.equal(fieldError('kinds'), 'No such kind.');
    assert.equal(fieldHasError('name'), false);
    assert.equal(fieldError('name'), undefined);
});

test('after a save the baseline is what the server now holds, not what was sent', async () => {
    const props = reactive({ group: { name: 'Docents', days: 3, kinds: [1, 2] } });
    const form = fakeForm({ ...props.group });
    const { unsavedCount, discard, saved } = useSaveBar(form, { baseline: () => ({ ...props.group, kinds: [...props.group.kinds] }) });
    form.name = '  Guides ';
    form.days = 4;

    // The server trims the name; the page re-renders with its fresh props, then the save succeeds.
    props.group = { name: 'Guides', days: 4, kinds: [1, 2] };
    await saved();

    assert.deepEqual(form.data(), { name: 'Guides', days: 4, kinds: [1, 2] });
    assert.equal(unsavedCount.value, 0);

    form.days = 9;
    discard();
    assert.equal(form.days, 4);
});

test('only the fields the page sends count as unsaved', () => {
    const form = fakeForm({ name: 'Docents', days: 3, kinds: [1, 2] });
    const { unsavedCount } = useSaveBar(form, { baseline: () => ({ name: 'Docents', days: 3, kinds: [1, 2] }), fields: () => ['name'] });

    form.days = 5;
    assert.equal(unsavedCount.value, 0);

    form.name = 'Guides';
    assert.equal(unsavedCount.value, 1);
});

test('a field the server moved on its own takes its new value as saved, and other edits stay unsaved', () => {
    const form = fakeForm({ name: 'Docents', days: 3, kinds: [1, 2] });
    const { unsavedCount, adopt, discard } = useSaveBar(form, { baseline: () => ({ name: 'Docents', days: 3, kinds: [1, 2] }) });
    form.name = 'Guides';

    form.days = 5;
    adopt({ days: 5 });

    assert.equal(unsavedCount.value, 1);

    discard();
    assert.deepEqual(form.data(), { name: 'Docents', days: 5, kinds: [1, 2] });
});
