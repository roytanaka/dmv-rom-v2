/**
 * Unit tests for mounting the app after translations load (#996).
 *
 * Runs on Node's built-in test runner (`node --test resources/js/lib/mountOnce.test.ts`, or
 * `pnpm test:unit`).
 *
 * laravel-vue-i18n calls `onLoad` each time it sets a language: at boot and on every locale
 * switch. The app mounts on the first call only.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import { mountOnce } from './mountOnce.ts';

test('nothing mounts before the first load', () => {
    let mounts = 0;
    mountOnce(() => mounts++);

    assert.equal(mounts, 0);
});

test('the first load mounts the app', () => {
    let mounts = 0;
    const onLoad = mountOnce(() => mounts++);

    onLoad();

    assert.equal(mounts, 1);
});

test('a later load, such as a locale switch, does not mount again', () => {
    let mounts = 0;
    const onLoad = mountOnce(() => mounts++);

    onLoad();
    onLoad();
    onLoad();

    assert.equal(mounts, 1);
});
