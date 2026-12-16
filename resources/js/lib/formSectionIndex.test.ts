// The section index's "you are here" rule and its under-three-sections rule (#1073).
import assert from 'node:assert/strict';
import test from 'node:test';
import { currentSectionId, showsSectionIndex } from './formSectionIndex.ts';

const at = (...tops: number[]) => tops.map((top, i) => ({ id: `s${i + 1}`, top }));
const scrolled = { scrollY: 400, atBottom: false, line: 200 };

test('a page with fewer than three sections shows no index', () => {
    assert.equal(showsSectionIndex(0), false);
    assert.equal(showsSectionIndex(2), false);
    assert.equal(showsSectionIndex(3), true);
    assert.equal(showsSectionIndex(7), true);
});

test('before any scroll the first section is current', () => {
    // Even when a later section already sits above the line on a tall screen.
    assert.equal(currentSectionId(at(100, 150, 900), { ...scrolled, scrollY: 0 }), 's1');
});

test('the last section whose top has crossed the line is current', () => {
    assert.equal(currentSectionId(at(-600, -50, 180, 700), scrolled), 's3');
    assert.equal(currentSectionId(at(-600, -50, 260, 700), scrolled), 's2');
});

test('with no section past the line yet, the first is current', () => {
    assert.equal(currentSectionId(at(250, 700), scrolled), 's1');
});

test('at the bottom of the page the last section is current', () => {
    assert.equal(currentSectionId(at(-900, -300, 100, 500), { ...scrolled, atBottom: true }), 's4');
});

test('a page with no sections has none current', () => {
    assert.equal(currentSectionId([], scrolled), null);
});
