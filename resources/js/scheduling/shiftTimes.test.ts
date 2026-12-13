/**
 * Unit tests for the Shift dialog's date and times (#1003).
 *
 * Runs on Node's built-in test runner (`pnpm test:unit`). The New shift dialog asks for one
 * date and two times; these check the default date, the end-after-start rule, and the
 * `starts_at` / `ends_at` pair the dialog sends.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { defaultShiftDate, endsAfterStart, splitShiftInstants, toShiftInstants } from './shiftTimes.ts';

test('defaults the date to today when today is inside the Schedule', () => {
    assert.equal(defaultShiftDate('2026-08-14', '2026-08-01', '2026-08-31'), '2026-08-14');
    assert.equal(defaultShiftDate('2026-08-01', '2026-08-01', '2026-08-31'), '2026-08-01');
    assert.equal(defaultShiftDate('2026-08-31', '2026-08-01', '2026-08-31'), '2026-08-31');
});

test('defaults the date to the Schedule’s first day when today is outside it', () => {
    assert.equal(defaultShiftDate('2026-07-20', '2026-08-01', '2026-08-31'), '2026-08-01');
    assert.equal(defaultShiftDate('2026-09-02', '2026-08-01', '2026-08-31'), '2026-08-01');
});

test('accepts an end time after the start time', () => {
    assert.equal(endsAfterStart('09:00', '12:30'), true);
    assert.equal(endsAfterStart('09:55', '10:00'), true);
});

test('refuses an end time at or before the start time', () => {
    assert.equal(endsAfterStart('10:00', '10:00'), false);
    assert.equal(endsAfterStart('21:30', '10:30'), false);
});

test('does not judge the times until both are picked', () => {
    assert.equal(endsAfterStart('', '10:00'), true);
    assert.equal(endsAfterStart('10:00', ''), true);
});

test('builds the starts_at / ends_at pair from one date and two times', () => {
    assert.deepEqual(toShiftInstants({ date: '2026-08-10', starts_time: '10:00', ends_time: '13:15' }), {
        starts_at: '2026-08-10T10:00',
        ends_at: '2026-08-10T13:15',
    });
});

test('splits a Shift’s wall-clock instants back into a date and two times', () => {
    assert.deepEqual(splitShiftInstants('2026-08-10T10:00', '2026-08-10T13:15'), {
        date: '2026-08-10',
        starts_time: '10:00',
        ends_time: '13:15',
    });
});
