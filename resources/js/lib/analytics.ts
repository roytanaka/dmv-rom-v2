/**
 * Anonymous page-view analytics (ADR-0045, #1271).
 *
 * PostHog Cloud is outside Canada, so nothing that identifies a Member may leave the browser
 * (ADR-0002). Three locks keep it that way:
 *
 * 1. The server shares the `analytics` prop only when a PostHog key is set and no support
 *    session is running. With no prop, PostHog's script is never imported.
 * 2. The SDK is set up to capture nothing on its own: no autocapture, no automatic page views,
 *    no session recording, no flags request, no external scripts.
 * 3. `keepAllowlisted`, PostHog's `before_send` hook, drops every event but a page view and every
 *    property not on `ALLOWED_PROPERTIES`. The page title, address, path, query string and
 *    referrer never leave the browser.
 *
 * This file imports PostHog's types only, so the Node test runner can load it.
 */
import type { CaptureResult, PostHog, PostHogConfig } from 'posthog-js';

/** The shared `analytics` prop: present only when analytics is on for this page. */
export type AnalyticsProp = { key: string; host: string; route: string | null };

/** The slice of an Inertia page the tracker reads: its address and the shared props. */
export type TrackedPage = { url: string; props: object };

type TrackedProps = { analytics?: AnalyticsProp | null; locale?: string };

/** The one event that may leave the browser. */
export const PAGE_VIEW = '$pageview';

/**
 * The only properties a page view may carry. PostHog needs the first four to accept and group
 * the event: the project key, a random ID it made up for this browser tab, the tab's visit, and
 * the marker that keeps the event anonymous (no person profile). `$lib` and `$lib_version` say
 * which SDK sent it. `$device_type` is PostHog's Desktop / Mobile / Tablet, read from the
 * browser. The last two are ours.
 */
export const ALLOWED_PROPERTIES: readonly string[] = [
    'token',
    'distinct_id',
    '$session_id',
    '$process_person_profile',
    '$lib',
    '$lib_version',
    '$device_type',
    'route',
    'locale',
];

/**
 * PostHog's `before_send` hook: keep a page view with only the allowed properties, and drop
 * every other event. Person properties (`$set`, `$set_once`) are dropped with the rest.
 */
export function keepAllowlisted(event: CaptureResult | null): CaptureResult | null {
    if (event === null || event.event !== PAGE_VIEW) {
        return null;
    }

    const properties: Record<string, unknown> = {};

    for (const name of ALLOWED_PROPERTIES) {
        if (name in event.properties) {
            properties[name] = event.properties[name];
        }
    }

    return { uuid: event.uuid, event: event.event, properties, timestamp: event.timestamp };
}

/** The SDK settings: page views sent by hand, nothing captured or loaded on its own. */
export function posthogConfig(host: string): Partial<PostHogConfig> {
    return {
        api_host: host,
        autocapture: false,
        capture_pageview: false,
        capture_pageleave: false,
        capture_dead_clicks: false,
        capture_heatmaps: false,
        capture_exceptions: false,
        capture_performance: false,
        rageclick: false,
        disable_session_recording: true,
        disable_surveys: true,
        disable_product_tours: true,
        disable_conversations: true,
        disable_web_experiments: true,
        disable_external_dependency_loading: true,
        advanced_disable_flags: true,
        save_referrer: false,
        store_google: false,
        // Anonymous events only: no person profiles, since nothing ever calls identify.
        person_profiles: 'identified_only',
        // The random ID lasts for the browser tab, so a visit hangs together across pages but
        // is not followed from one day to the next. No cookie is set.
        persistence: 'sessionStorage',
        before_send: keepAllowlisted,
    };
}

/** The slice of PostHog the tracker calls. */
export type PageViewClient = Pick<PostHog, 'capture'>;

/**
 * Sends one page view per Inertia visit. `load` imports and starts PostHog; it runs only on the
 * first page that carries the `analytics` prop, so with no key PostHog is never imported.
 * Returns the handler for Inertia's `navigate` event.
 */
export function createPageViewTracker(load: (analytics: AnalyticsProp) => Promise<PageViewClient>): (page: TrackedPage) => void {
    let client: Promise<PageViewClient> | null = null;
    let lastUrl: string | null = null;

    return (page) => {
        const props = page.props as TrackedProps;
        const analytics = props.analytics;

        if (!analytics) {
            return;
        }

        // A reload of the same page (a partial reload, a form sent back with errors) is not a
        // new visit.
        if (page.url === lastUrl) {
            return;
        }

        lastUrl = page.url;
        client ??= load(analytics);

        const properties = { route: analytics.route ?? 'unknown', locale: props.locale ?? 'en' };

        client
            .then((posthog) => posthog.capture(PAGE_VIEW, properties))
            .catch(() => {
                // Analytics never breaks the page: a blocked or failed load sends nothing.
            });
    };
}
