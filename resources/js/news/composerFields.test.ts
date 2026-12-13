// The News composer opens blank for a new Post (spec #980): never with the last post's text,
// or with "Also email it" or "Pin it" still ticked.
import assert from 'node:assert/strict';
import test from 'node:test';
import { composerFields } from './composerFields.ts';
import type { PostAudienceOption } from './types';

const allMembers: PostAudienceOption = { key: 'all_members', audience: 'all_members', group_id: null, label: 'All members' };
const docents: PostAudienceOption = { key: 'group:7', audience: 'group', group_id: 7, label: 'Docents' };

test('a new Post opens blank, with nothing ticked', () => {
    assert.deepEqual(composerFields(null, [allMembers, docents]), {
        audience_key: '',
        title: '',
        body: '',
        email: false,
        pinned: false,
    });
});

test('a new Post pre-selects the only Audience', () => {
    assert.equal(composerFields(null, [docents]).audience_key, 'group:7');
});

test('a new Post pre-selects the Audience the opener names', () => {
    assert.equal(composerFields(null, [allMembers, docents], 'group:7').audience_key, 'group:7');
});

test('a named Audience the viewer cannot post to is ignored', () => {
    assert.equal(composerFields(null, [allMembers, docents], 'group:99').audience_key, '');
});

test('an edited Post opens with its title and body only', () => {
    assert.deepEqual(composerFields({ title: 'Tour notes', body: '<p>Read them.</p>' }, [allMembers]), {
        audience_key: '',
        title: 'Tour notes',
        body: '<p>Read them.</p>',
        email: false,
        pinned: false,
    });
});
