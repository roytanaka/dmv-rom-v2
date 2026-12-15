/**
 * Unit tests for My Calendar's small pure helpers (spec #898). Run with `pnpm test:unit`.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { formatDayHeading, monthParam, signUpDetails } from './myCalendar.ts';

test('signUpDetails names the shift kind and the Tour', () => {
    assert.deepEqual(signUpDetails('Front desk', 'Dinosaurs'), ['Front desk', 'Dinosaurs']);
});

test('signUpDetails names a Tour that shares the shift kind name once', () => {
    assert.deepEqual(signUpDetails('Museum Highlights', 'Museum Highlights'), ['Museum Highlights']);
});

test('signUpDetails leaves out a missing shift kind or Tour', () => {
    assert.deepEqual(signUpDetails(null, 'Dinosaurs'), ['Dinosaurs']);
    assert.deepEqual(signUpDetails('Front desk', null), ['Front desk']);
    assert.deepEqual(signUpDetails(null, null), []);
});

test('monthParam spells a month as YYYYMM', () => {
    assert.equal(monthParam(2026, 9), '202609');
    assert.equal(monthParam(2031, 12), '203112');
});

test('formatDayHeading spells a calendar date as the Agenda day heading', () => {
    assert.equal(formatDayHeading('2026-09-01', 'en'), 'Tuesday, September 1');
    assert.equal(formatDayHeading('2026-09-01', 'fr'), 'mardi 1 septembre');
});
