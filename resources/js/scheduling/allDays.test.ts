/**
 * Unit tests for the All days checkbox in the Bulk create and Bulk assign dialogs (#1002).
 *
 * Runs on Node's built-in test runner (`node --test resources/js/scheduling/allDays.test.ts`,
 * or `pnpm test:unit`). The checkbox is the usual "select all": ticking it picks every
 * weekday, unticking it clears them, and it reads ticked / unticked / indeterminate from
 * the days chosen.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { allDaysState, toggleAllDays } from './allDays.ts';

test('ticking All days picks all seven day numbers', () => {
    assert.deepEqual(toggleAllDays(true), [0, 1, 2, 3, 4, 5, 6]);
});

test('unticking All days clears every day', () => {
    assert.deepEqual(toggleAllDays(false), []);
});

test('no days chosen reads unticked', () => {
    assert.deepEqual(allDaysState([]), { checked: false, indeterminate: false });
});

test('all seven chosen reads ticked, in any order', () => {
    assert.deepEqual(allDaysState([6, 5, 4, 3, 2, 1, 0]), { checked: true, indeterminate: false });
});

test('ticking All days and then unticking one day reads indeterminate', () => {
    const days = toggleAllDays(true).filter((day) => day !== 3);
    assert.deepEqual(days, [0, 1, 2, 4, 5, 6]);
    assert.deepEqual(allDaysState(days), { checked: false, indeterminate: true });
});

test('ticking the last missing day reads ticked again', () => {
    assert.deepEqual(allDaysState([0, 1, 2, 4, 5, 6, 3]), { checked: true, indeterminate: false });
});
