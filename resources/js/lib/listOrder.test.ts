// Reordering a save-as-you-go list whose retired items are folded away (#1077): a move swaps an
// item with its nearest active neighbour, and retired items keep their places.
import assert from 'node:assert/strict';
import test from 'node:test';
import { moveAmongActive } from './listOrder.ts';

const items = [
    { id: 1, active: true },
    { id: 2, active: false },
    { id: 3, active: true },
    { id: 4, active: true },
];

test('moving down swaps with the next active item, past a retired one', () => {
    assert.deepEqual(moveAmongActive(items, 1, 1), [3, 2, 1, 4]);
});

test('moving up swaps with the previous active item', () => {
    assert.deepEqual(moveAmongActive(items, 4, -1), [1, 2, 4, 3]);
});

test('the first active item cannot move up, nor the last move down', () => {
    assert.equal(moveAmongActive(items, 1, -1), null);
    assert.equal(moveAmongActive(items, 4, 1), null);
});
