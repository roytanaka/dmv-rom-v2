/**
 * Unit tests for anonymous page-view analytics (ADR-0045, #1271).
 *
 * Runs on Node's built-in test runner (`node --test resources/js/lib/analytics.test.ts`, or
 * `pnpm test:unit`). The `before_send` allowlist is the last lock before PostHog's servers, so
 * these tests feed it the full event PostHog builds for a Member's page and check what is left.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import type { CaptureResult } from 'posthog-js';
import { createPageViewTracker, keepAllowlisted, posthogConfig, type AnalyticsProp, type PageViewClient } from './analytics.ts';

/** A page view as PostHog builds it on a Member's page, before `before_send`. */
function memberPageView(): CaptureResult {
    return {
        uuid: '0193a1b2-0000-7000-8000-000000000001',
        event: '$pageview',
        timestamp: new Date('2027-02-01T15:00:00Z'),
        properties: {
            token: 'phc_test',
            distinct_id: '0193a1b2-aaaa-7000-8000-00000000000a',
            $session_id: '0193a1b2-bbbb-7000-8000-00000000000b',
            $process_person_profile: false,
            $lib: 'web',
            $lib_version: '1.467.13',
            $device_type: 'Mobile',
            route: 'members.show',
            locale: 'fr',
            $title: 'Jeanne Tremblay | ROM DMV',
            $current_url: 'https://beta.dmv-rom.ca/fr/benevoles/1246?q=tremblay',
            $host: 'beta.dmv-rom.ca',
            $pathname: '/fr/benevoles/1246',
            $referrer: 'https://beta.dmv-rom.ca/fr/benevoles?q=tremblay',
            $referring_domain: 'beta.dmv-rom.ca',
            $initial_referrer: 'https://mail.google.com/',
            $screen_height: 844,
            $browser: 'Safari',
            $os: 'iOS',
            member_id: 1246,
            email: 'jeanne@example.com',
        },
        $set: { $current_url: 'https://beta.dmv-rom.ca/fr/benevoles/1246' },
        $set_once: { $initial_referrer: 'https://mail.google.com/' },
    };
}

test('a page view keeps only the allowed properties', () => {
    const sent = keepAllowlisted(memberPageView());

    assert.ok(sent);
    assert.deepEqual(sent.properties, {
        token: 'phc_test',
        distinct_id: '0193a1b2-aaaa-7000-8000-00000000000a',
        $session_id: '0193a1b2-bbbb-7000-8000-00000000000b',
        $process_person_profile: false,
        $lib: 'web',
        $lib_version: '1.467.13',
        $device_type: 'Mobile',
        route: 'members.show',
        locale: 'fr',
    });
});

test('no name, title, ID, address, path, query string or referrer survives', () => {
    const json = JSON.stringify(keepAllowlisted(memberPageView()));

    for (const leak of ['Jeanne', 'Tremblay', '1246', 'benevoles', 'q=', 'dmv-rom.ca', 'mail.google', 'jeanne@']) {
        assert.ok(!json.includes(leak), `"${leak}" left the browser`);
    }
});

test('person properties are dropped', () => {
    const sent = keepAllowlisted(memberPageView());

    assert.ok(sent);
    assert.equal(sent.$set, undefined);
    assert.equal(sent.$set_once, undefined);
    assert.equal(sent.uuid, '0193a1b2-0000-7000-8000-000000000001');
    assert.equal(sent.event, '$pageview');
});

test('every event but a page view is dropped', () => {
    for (const event of ['$autocapture', '$pageleave', '$identify', '$exception', '$web_vitals', '$snapshot', 'custom']) {
        assert.equal(keepAllowlisted({ ...memberPageView(), event }), null, event);
    }

    assert.equal(keepAllowlisted(null), null);
});

test('the SDK captures nothing on its own and records no sessions', () => {
    const config = posthogConfig('https://eu.i.posthog.com');

    assert.equal(config.api_host, 'https://eu.i.posthog.com');
    assert.equal(config.autocapture, false);
    assert.equal(config.capture_pageview, false);
    assert.equal(config.capture_pageleave, false);
    assert.equal(config.disable_session_recording, true);
    assert.equal(config.disable_external_dependency_loading, true);
    assert.equal(config.advanced_disable_flags, true);
    assert.equal(config.before_send, keepAllowlisted);
});

const analytics: AnalyticsProp = { key: 'phc_test', host: 'https://eu.i.posthog.com', route: 'members.show' };

/** A tracker over a fake PostHog that records what it would send and how often it loaded. */
function fakeTracker() {
    const sent: Array<{ event: string; properties: unknown }> = [];
    let loads = 0;
    const client = { capture: (event: string, properties?: unknown) => void sent.push({ event, properties }) } as PageViewClient;
    const track = createPageViewTracker(async () => {
        loads++;
        return client;
    });

    return { track, sent, loads: () => loads };
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

test('with no analytics prop, PostHog is never loaded and nothing is sent', async () => {
    const { track, sent, loads } = fakeTracker();

    track({ url: '/members/1246', props: { analytics: null, locale: 'en' } });
    track({ url: '/dashboard', props: { locale: 'en' } });
    await settle();

    assert.equal(loads(), 0);
    assert.deepEqual(sent, []);
});

test('each visit sends one page view with the route name and locale, in both languages', async () => {
    const { track, sent, loads } = fakeTracker();

    track({ url: '/members/1246', props: { analytics, locale: 'en' } });
    track({ url: '/fr/benevoles/1246', props: { analytics, locale: 'fr' } });
    track({ url: '/fr/tableau-de-bord', props: { analytics: { ...analytics, route: 'dashboard' }, locale: 'fr' } });
    await settle();

    assert.equal(loads(), 1);
    assert.deepEqual(sent, [
        { event: '$pageview', properties: { route: 'members.show', locale: 'en' } },
        { event: '$pageview', properties: { route: 'members.show', locale: 'fr' } },
        { event: '$pageview', properties: { route: 'dashboard', locale: 'fr' } },
    ]);
});

test('a reload of the same page sends no second page view', async () => {
    const { track, sent } = fakeTracker();

    track({ url: '/members?q=tremblay', props: { analytics, locale: 'en' } });
    track({ url: '/members?q=tremblay', props: { analytics, locale: 'en' } });
    await settle();

    assert.equal(sent.length, 1);
});

test('a support session sends nothing, and page views resume after it', async () => {
    const { track, sent } = fakeTracker();

    track({ url: '/dashboard', props: { analytics: { ...analytics, route: 'dashboard' }, locale: 'en' } });
    track({ url: '/members/1246', props: { analytics: null, locale: 'en' } });
    track({ url: '/groups', props: { analytics: { ...analytics, route: 'groups.index' }, locale: 'en' } });
    await settle();

    assert.deepEqual(
        sent.map((s) => (s.properties as { route: string }).route),
        ['dashboard', 'groups.index'],
    );
});
