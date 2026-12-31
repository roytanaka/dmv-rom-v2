/**
 * Unit tests for PostHog analytics (ADR-0045, amended 2026-12-31).
 *
 * Runs on Node's built-in test runner (`node --test resources/js/lib/analytics.test.ts`, or
 * `pnpm test:unit`). A fake PostHog records what the tracker asks of it.
 */
import assert from 'node:assert/strict';
import test from 'node:test';
import {
    createPageViewTracker,
    dropStaleSessionIdentity,
    posthogConfig,
    type AnalyticsMember,
    type AnalyticsProp,
    type PageViewClient,
} from './analytics.ts';

test('the SDK captures clicks and page leaves, and records no sessions', () => {
    const config = posthogConfig('https://eu.i.posthog.com');

    assert.equal(config.api_host, 'https://eu.i.posthog.com');
    assert.equal(config.autocapture, true);
    assert.equal(config.capture_pageleave, true);
    assert.equal(config.capture_pageview, false);
    assert.equal(config.disable_session_recording, true);
    assert.equal(config.person_profiles, 'identified_only');
});

const margaret: AnalyticsMember = { id: 1246, category: 'active', officer: true, super_tier: false };
const signedIn: AnalyticsProp = { key: 'phc_test', host: 'https://eu.i.posthog.com', route: 'members.show', member: margaret };
const guest: AnalyticsProp = { ...signedIn, route: 'login', member: null };

type Call = [string, ...unknown[]];

/** A tracker over a fake PostHog that records every call and how often it loaded. */
function fakeTracker() {
    const calls: Call[] = [];
    let distinctId = '0193a1b2-aaaa-7000-8000-00000000000a';
    let loads = 0;
    const client: PageViewClient = {
        capture: ((event: string, properties?: unknown) => void calls.push(['capture', event, properties])) as PageViewClient['capture'],
        identify: ((id: string, properties?: unknown) => {
            distinctId = id;
            calls.push(['identify', id, properties]);
        }) as PageViewClient['identify'],
        register: ((properties: unknown) => void calls.push(['register', properties])) as PageViewClient['register'],
        reset: (() => {
            distinctId = 'fresh-uuid';
            calls.push(['reset']);
        }) as PageViewClient['reset'],
        get_distinct_id: () => distinctId,
    };
    const track = createPageViewTracker(async () => {
        loads++;
        return client;
    });

    return { track, calls, loads: () => loads, pageViews: () => calls.filter((c) => c[0] === 'capture').map((c) => c[2]) };
}

const settle = () => new Promise((resolve) => setTimeout(resolve, 0));

test('with no analytics prop, PostHog is never loaded and nothing is sent', async () => {
    const { track, calls, loads } = fakeTracker();

    track({ url: '/members/1246', props: { analytics: null, locale: 'en' } });
    track({ url: '/dashboard', props: { locale: 'en' } });
    await settle();

    assert.equal(loads(), 0);
    assert.deepEqual(calls, []);
});

test('each visit sends one page view with the route name and locale, in both languages', async () => {
    const { track, pageViews, loads } = fakeTracker();

    track({ url: '/members/1246', props: { analytics: signedIn, locale: 'en' } });
    track({ url: '/fr/benevoles/1246', props: { analytics: signedIn, locale: 'fr' } });
    track({ url: '/fr/tableau-de-bord', props: { analytics: { ...signedIn, route: 'dashboard' }, locale: 'fr' } });
    await settle();

    assert.equal(loads(), 1);
    assert.deepEqual(pageViews(), [
        { route: 'members.show', locale: 'en' },
        { route: 'members.show', locale: 'fr' },
        { route: 'dashboard', locale: 'fr' },
    ]);
});

test('the route and locale ride on later clicks too', async () => {
    const { track, calls } = fakeTracker();

    track({ url: '/fr/tableau-de-bord', props: { analytics: { ...signedIn, route: 'dashboard' }, locale: 'fr' } });
    await settle();

    assert.deepEqual(
        calls.find((c) => c[0] === 'register'),
        ['register', { route: 'dashboard', locale: 'fr' }],
    );
});

test('a signed-in Member is identified by Member ID with Category and access, never a name', async () => {
    const { track, calls } = fakeTracker();

    track({ url: '/dashboard', props: { analytics: signedIn, locale: 'en' } });
    await settle();

    assert.deepEqual(
        calls.find((c) => c[0] === 'identify'),
        ['identify', '1246', { category: 'active', officer: true, super_tier: false }],
    );
});

test('a guest stays anonymous', async () => {
    const { track, calls } = fakeTracker();

    track({ url: '/login', props: { analytics: guest, locale: 'en' } });
    await settle();

    assert.equal(
        calls.some((c) => c[0] === 'identify' || c[0] === 'reset'),
        false,
    );
});

test('signing out starts a fresh anonymous ID, once', async () => {
    const { track, calls } = fakeTracker();

    track({ url: '/dashboard', props: { analytics: signedIn, locale: 'en' } });
    track({ url: '/login', props: { analytics: guest, locale: 'en' } });
    track({ url: '/forgot-password', props: { analytics: { ...guest, route: 'password.request' }, locale: 'en' } });
    await settle();

    assert.equal(calls.filter((c) => c[0] === 'reset').length, 1);
});

test('a reload of the same page sends no second page view', async () => {
    const { track, pageViews } = fakeTracker();

    track({ url: '/members?q=tremblay', props: { analytics: signedIn, locale: 'en' } });
    track({ url: '/members?q=tremblay', props: { analytics: signedIn, locale: 'en' } });
    await settle();

    assert.equal(pageViews().length, 1);
});

test('a support session sends nothing, and page views resume after it', async () => {
    const { track, pageViews } = fakeTracker();

    track({ url: '/dashboard', props: { analytics: { ...signedIn, route: 'dashboard' }, locale: 'en' } });
    track({ url: '/members/1246', props: { analytics: null, locale: 'en' } });
    track({ url: '/groups', props: { analytics: { ...signedIn, route: 'groups.index' }, locale: 'en' } });
    await settle();

    assert.deepEqual(
        pageViews().map((p) => (p as { route: string }).route),
        ['dashboard', 'groups.index'],
    );
});

test("a tab from the anonymous version loses its old ID from PostHog's per-session store", () => {
    const dropped: string[] = [];

    dropStaleSessionIdentity({ unregister_for_session: (name: string) => void dropped.push(name) });

    assert.deepEqual(dropped, ['distinct_id', '$device_id', '$user_state']);
});
