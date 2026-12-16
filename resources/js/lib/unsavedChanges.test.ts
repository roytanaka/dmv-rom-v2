// The Save bar's unsaved-change count (#1074): one per field that differs from its saved value.
import assert from 'node:assert/strict';
import test from 'node:test';
import { countUnsavedChanges } from './unsavedChanges.ts';

const saved = { on: true, days: 3, kinds: [1, 2] };

test('an untouched form has no unsaved changes', () => {
    assert.equal(countUnsavedChanges(saved, { ...saved, kinds: [1, 2] }), 0);
});

test('each changed field counts once', () => {
    assert.equal(countUnsavedChanges(saved, { on: false, days: 3, kinds: [1, 2] }), 1);
    assert.equal(countUnsavedChanges(saved, { on: false, days: 5, kinds: [1, 2] }), 2);
});

test('a list counts as one change, whatever its order', () => {
    assert.equal(countUnsavedChanges(saved, { ...saved, kinds: [2, 1] }), 0);
    assert.equal(countUnsavedChanges(saved, { ...saved, kinds: [1] }), 1);
    assert.equal(countUnsavedChanges(saved, { ...saved, kinds: [1, 2, 3] }), 1);
});

test('a field changed and changed back is not a change', () => {
    assert.equal(countUnsavedChanges(saved, { ...saved, days: 3 }), 0);
});

test('a list of rows compares each row by its values, whatever the order', () => {
    const rows = {
        languages: [
            { language_code: 'en', speaks: true },
            { language_code: 'fr', speaks: false },
        ],
    };

    assert.equal(
        countUnsavedChanges(rows, {
            languages: [
                { speaks: false, language_code: 'fr' },
                { language_code: 'en', speaks: true },
            ],
        }),
        0,
    );
    assert.equal(
        countUnsavedChanges(rows, {
            languages: [
                { language_code: 'en', speaks: true },
                { language_code: 'fr', speaks: true },
            ],
        }),
        1,
    );
});

test('a list with a repeated item differs from one with two different items', () => {
    assert.equal(countUnsavedChanges({ kinds: [1, 1] }, { kinds: [1, 2] }), 1);
    assert.equal(countUnsavedChanges({ kinds: [1, 2] }, { kinds: [1, 1] }), 1);

    const row = { language_code: 'en', speaks: true };
    const other = { language_code: 'fr', speaks: true };
    assert.equal(countUnsavedChanges({ languages: [row, row] }, { languages: [row, other] }), 1);
    assert.equal(countUnsavedChanges({ languages: [row, other] }, { languages: [other, row] }), 0);
});
