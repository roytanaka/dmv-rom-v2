/**
 * Unit tests for the Object picker's disabled states (#1061, ADR-0039 §7).
 *
 * Runs on Node's built-in test runner (`node --test resources/js/objects/objectPickerRows.test.ts`,
 * or `pnpm test:unit`). Prior art: `resources/js/objects/objectsSearch.test.ts`.
 *
 * An Unavailable Object is disabled with "Unavailable"; an Object another Sign-up holds at the
 * chosen time is disabled with "Taken at" and the holding Shift's start. Unavailable wins.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { objectPickerRows } from './objectPickerRows.ts';

const options = [
    { id: 1, name: 'Amber with insect', status: 'available' as const },
    { id: 2, name: 'Drum', status: 'unavailable' as const },
    { id: 3, name: 'Owl skull', status: 'available' as const },
];

test('with nothing held, only an Unavailable Object is disabled', () => {
    assert.deepEqual(
        objectPickerRows(options, []).map((row) => [row.id, row.disabled, row.reason, row.takenAt]),
        [
            [1, false, null, null],
            [2, true, 'unavailable', null],
            [3, false, null, null],
        ],
    );
});

test('a held Object is disabled as taken, with the holding start', () => {
    const rows = objectPickerRows(options, [{ id: 3, startsAt: '2026-06-16T14:00:00+00:00' }]);

    assert.deepEqual(
        rows.map((row) => [row.id, row.disabled, row.reason, row.takenAt]),
        [
            [1, false, null, null],
            [2, true, 'unavailable', null],
            [3, true, 'taken', '2026-06-16T14:00:00+00:00'],
        ],
    );
});

test('an Unavailable Object that is also held reads Unavailable', () => {
    const rows = objectPickerRows(options, [{ id: 2, startsAt: '2026-06-16T14:00:00+00:00' }]);

    assert.deepEqual([rows[1].reason, rows[1].takenAt], ['unavailable', null]);
});

test('keeps the order and the names', () => {
    assert.deepEqual(
        objectPickerRows(options, []).map((row) => row.name),
        ['Amber with insect', 'Drum', 'Owl skull'],
    );
});
