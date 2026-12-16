/**
 * Unit tests for the Objects tab's view addresses (#1062, ADR-0039 §3).
 *
 * Runs on Node's built-in test runner (`node --test resources/js/objects/objectsView.test.ts`,
 * or `pnpm test:unit`).
 *
 * The view and the selected Object live in the tab's own address (`?view=favourites`,
 * `?object=12`), so the switch and the Object links keep the page's (possibly French) path.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { favouritesViewHref, objectHref, objectsViewHref } from './objectsView.ts';

test('the Favourites view adds view=favourites to the current path', () => {
    assert.equal(favouritesViewHref('/groups/gi/objects'), '/groups/gi/objects?view=favourites');
    assert.equal(favouritesViewHref('/fr/groupes/gi/objets?object=4'), '/fr/groupes/gi/objets?view=favourites');
});

test('the Objects view drops the view and keeps the selected Object', () => {
    assert.equal(objectsViewHref('/groups/gi/objects?view=favourites'), '/groups/gi/objects');
    assert.equal(objectsViewHref('/groups/gi/objects?object=4'), '/groups/gi/objects?object=4');
});

test('an Object link opens it on the Objects view', () => {
    assert.equal(objectHref('/fr/groupes/gi/objets?view=favourites', 12), '/fr/groupes/gi/objets?object=12');
});
