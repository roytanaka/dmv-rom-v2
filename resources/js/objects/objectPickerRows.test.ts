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
import { objectPickerChips, objectPickerRows } from './objectPickerRows.ts';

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

// --- The chosen Objects as chips (spec #1057): an owner's edit keeps what the seat carries ---

test('a chip comes from the options, A to Z, whatever order they were picked in', () => {
    assert.deepEqual(
        objectPickerChips(options, [], [3, 1]).map((chip) => [chip.id, chip.name, chip.status]),
        [
            [1, 'Amber with insect', 'available'],
            [3, 'Owl skull', 'available'],
        ],
    );
});

test('an Archived Object the seat keeps still shows as a chip, with its status', () => {
    const kept = [{ id: 9, name: 'Mammoth tooth', status: 'archived' as const }];

    assert.deepEqual(
        objectPickerChips(options, kept, [9, 2]).map((chip) => [chip.id, chip.name, chip.status]),
        [
            [2, 'Drum', 'unavailable'],
            [9, 'Mammoth tooth', 'archived'],
        ],
    );
});

test('a kept Object the owner removed is no chip, and an unknown id is dropped', () => {
    const kept = [{ id: 9, name: 'Mammoth tooth', status: 'archived' as const }];

    assert.deepEqual(objectPickerChips(options, kept, [42]), []);
});
