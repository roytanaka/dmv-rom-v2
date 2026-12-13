/**
 * Unit tests for the Shift card's "N needed" count (#969).
 *
 * Runs on Node's built-in test runner (`pnpm test:unit`). `ShiftCard.vue` shows the count
 * only beside Sign up; this checks the number it shows.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { seatsNeeded } from './seatsNeeded.ts';

test('counts the free seats', () => {
    assert.equal(seatsNeeded({ taken: 3, capacity: 5 }), 2);
    assert.equal(seatsNeeded({ taken: 4, capacity: 5 }), 1);
    assert.equal(seatsNeeded({ taken: 0, capacity: 5 }), 5);
});

test('reports nothing when no seat is left', () => {
    assert.equal(seatsNeeded({ taken: 5, capacity: 5 }), null);
    assert.equal(seatsNeeded({ taken: 6, capacity: 5 }), null);
});
