/**
 * Unit tests for the remembered Agenda / Calendar choice (#360, #1047). Run with
 * `pnpm test:unit`. The stored value is browser state anyone can edit, so only the two known
 * views are read back; anything else leaves the page on the Agenda.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { readView } from './viewPreference.ts';

test('readView reads back either saved view', () => {
    assert.equal(readView('agenda'), 'agenda');
    assert.equal(readView('calendar'), 'calendar');
});

test('readView ignores nothing saved or a value it does not know', () => {
    assert.equal(readView(null), null);
    assert.equal(readView('grid'), null);
    assert.equal(readView(''), null);
});
