/**
 * Unit tests for the "Who can sign up" options in the Shift forms (#1012, ADR-0021 §4).
 *
 * Runs on Node's built-in test runner (`pnpm test:unit`). Chosen groups is offered only while
 * the Group has "Choose who can sign up" on, or on the edit of a Shift that is already Chosen.
 * A pick of Chosen groups with nothing ticked starts from the owning Group.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { seededChosenGroups, shiftAudienceOptions } from './shiftAudience.ts';

test('offers only Group and Open while the setting is off', () => {
    assert.deepEqual(shiftAudienceOptions(false, false), ['group', 'open']);
});

test('offers Chosen groups while the setting is on', () => {
    assert.deepEqual(shiftAudienceOptions(true, false), ['group', 'open', 'chosen']);
});

test('keeps Chosen groups on the edit of a Chosen Shift after the setting goes off', () => {
    assert.deepEqual(shiftAudienceOptions(false, true), ['group', 'open', 'chosen']);
});

test('starts an empty Chosen pick from the owning Group', () => {
    assert.deepEqual(seededChosenGroups('chosen', [], 7), [7]);
});

test('leaves a pick alone once it has Groups, or when the audience is not Chosen', () => {
    assert.deepEqual(seededChosenGroups('chosen', [3], 7), [3]);
    assert.deepEqual(seededChosenGroups('open', [], 7), []);
    assert.deepEqual(seededChosenGroups('chosen', [], null), []);
});
