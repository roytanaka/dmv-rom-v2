/**
 * Unit tests for the external link rule (#1244): a link leaves the app when it is a web
 * address on another host than the current page's.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { isExternalHref } from './externalLink.ts';

const HOST = 'beta.dmv-rom.ca';

test('a web address on another host is external', () => {
    assert.equal(isExternalHref('https://www.rom.on.ca/en/visit', HOST), true);
    assert.equal(isExternalHref('http://zoom.us/j/123', HOST), true);
    assert.equal(isExternalHref('//www.rom.on.ca/en', HOST), true);
});

test('the main site is external from Beta, and internal after Cutover', () => {
    assert.equal(isExternalHref('https://dmv-rom.ca/news', HOST), true);
    assert.equal(isExternalHref('https://dmv-rom.ca/news', 'dmv-rom.ca'), false);
});

test('a full address on the same host is internal, whatever its scheme or case', () => {
    assert.equal(isExternalHref('https://beta.dmv-rom.ca/groups/docents', HOST), false);
    assert.equal(isExternalHref('http://beta.dmv-rom.ca/groups/docents', HOST), false);
    assert.equal(isExternalHref('HTTPS://Beta.DMV-ROM.ca/', HOST), false);
});

test('another port is another host', () => {
    assert.equal(isExternalHref('http://localhost:5173/x', 'localhost:5173'), false);
    assert.equal(isExternalHref('http://localhost:8080/x', 'localhost'), true);
});

test('relative addresses, anchors, mailto and tel are not external', () => {
    for (const href of ['/groups/docents', 'groups/docents', '?page=2', '#upcoming', 'mailto:office@example.test', 'tel:+14165550100']) {
        assert.equal(isExternalHref(href, HOST), false, href);
    }
});

test('an empty or broken address is not external', () => {
    for (const href of ['', '   ', null, undefined, 'http://', 'https://exa mple.test']) {
        assert.equal(isExternalHref(href, HOST), false, String(href));
    }
});
