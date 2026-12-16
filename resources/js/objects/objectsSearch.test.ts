/**
 * Unit tests for the Objects tab search (#1059, ADR-0039 §3).
 *
 * Runs on Node's built-in test runner (`node --test resources/js/objects/objectsSearch.test.ts`,
 * or `pnpm test:unit`). Prior art: `resources/js/tours/toursSearch.test.ts`.
 *
 * One box filters the Object list by name, case-insensitive, keeping the A to Z order.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { searchObjects } from './objectsSearch.ts';

const objects = [
    { id: 1, name: 'Amber with insect' },
    { id: 2, name: 'Meteorite fragment' },
    { id: 3, name: 'Shark tooth' },
];

test('an empty or blank query keeps every Object', () => {
    assert.deepEqual(
        searchObjects(objects, '  ').map((object) => object.id),
        [1, 2, 3],
    );
});

test('a query keeps the Objects whose name contains it, any case, in order', () => {
    assert.deepEqual(
        searchObjects(objects, ' TE ').map((object) => object.id),
        [2],
    );
    assert.deepEqual(
        searchObjects(objects, 'h').map((object) => object.id),
        [1, 3],
    );
});

test('a query nothing matches keeps none', () => {
    assert.deepEqual(searchObjects(objects, 'trilobite'), []);
});
