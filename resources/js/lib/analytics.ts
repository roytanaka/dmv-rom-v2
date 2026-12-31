/**
 * PostHog analytics (ADR-0045, amended 2026-12-31).
 *
 * PostHog sees page addresses and clicks, and knows each signed-in Member by their Member ID,
 * Category and whether they are an officer or super-tier, so it can count real users, return
 * visits and paths through the app. It never gets a name or email from us, never records
 * sessions, and never captures what is typed into a field (PostHog leaves input values out of
 * clicks by default).
 *
 * The server shares the `analytics` prop only when a PostHog key is set and no support session
 * is running. With no prop, PostHog's script is never imported.
 *
 * This file imports PostHog's types only, so the Node test runner can load it.
 */
import type { PostHog, PostHogConfig } from 'posthog-js';

/** The signed-in Member as PostHog knows them: an ID and coarse access facts, never a name. */
export type AnalyticsMember = { id: number; category: string; officer: boolean; super_tier: boolean };

/** The shared `analytics` prop: present only when analytics is on for this page. */
export type AnalyticsProp = { key: string; host: string; route: string | null; member: AnalyticsMember | null };

/** The slice of an Inertia page the tracker reads: its address and the shared props. */
export type TrackedPage = { url: string; props: object };

type TrackedProps = { analytics?: AnalyticsProp | null; locale?: string };

/** The one event the app sends by hand; everything else is PostHog's own capture. */
export const PAGE_VIEW = '$pageview';

/** The SDK settings: clicks, page leaves and heatmaps on; session recording off. */
export function posthogConfig(host: string): Partial<PostHogConfig> {
    return {
        api_host: host,
        // Page views are sent by hand after each Inertia visit, with the route name.
        capture_pageview: false,
        capture_pageleave: true,
        autocapture: true,
        capture_heatmaps: true,
        capture_dead_clicks: true,
        rageclick: true,
        disable_session_recording: true,
        disable_surveys: true,
        // Sentry has the crash reports.
        capture_exceptions: false,
        person_profiles: 'identified_only',
    };
}

/**
 * The identity keys PostHog keeps in its main store. A tab opened under the first, anonymous
 * version (v0.7.1, `persistence: 'sessionStorage'`) still holds them in sessionStorage, which
 * PostHog now reads as its per-session store and adds to every event, so the stale anonymous ID
 * would override the Member ID on every event after `identify`.
 */
export const STALE_SESSION_KEYS: readonly string[] = ['distinct_id', '$device_id', '$user_state'];

/** Drop identity keys left in PostHog's per-session store by the anonymous version. */
export function dropStaleSessionIdentity(posthog: Pick<PostHog, 'unregister_for_session'>): void {
    for (const name of STALE_SESSION_KEYS) {
        posthog.unregister_for_session(name);
    }
}

/** The slice of PostHog the tracker calls. */
export type PageViewClient = Pick<PostHog, 'capture' | 'identify' | 'register' | 'reset' | 'get_distinct_id'>;

/**
 * Sends one page view per Inertia visit, and keeps PostHog's idea of who is signed in in step
 * with the page. `load` imports and starts PostHog; it runs only on the first page that carries
 * the `analytics` prop, so with no key PostHog is never imported. Returns the handler for
 * Inertia's `navigate` event.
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

        const route = analytics.route ?? 'unknown';
        const locale = props.locale ?? 'en';
        const member = analytics.member;

        client
            .then((posthog) => {
                syncIdentity(posthog, member);
                // Every later click on this page carries the route and language too.
                posthog.register({ route, locale });
                posthog.capture(PAGE_VIEW, { route, locale });
            })
            .catch(() => {
                // Analytics never breaks the page: a blocked or failed load sends nothing.
            });
    };
}

/**
 * Identify the signed-in Member by their Member ID, with their Category and access as person
 * properties. After sign-out (a page with no Member following one with a Member), start a fresh
 * anonymous ID so the next person on a shared computer is not counted as the last.
 */
function syncIdentity(posthog: PageViewClient, member: AnalyticsMember | null): void {
    if (member) {
        posthog.identify(String(member.id), { category: member.category, officer: member.officer, super_tier: member.super_tier });

        return;
    }

    if (isMemberId(posthog.get_distinct_id())) {
        posthog.reset();
    }
}

/** A Member ID distinct ID is all digits; PostHog's own anonymous IDs are UUIDs. */
function isMemberId(distinctId: string | undefined): boolean {
    return distinctId !== undefined && /^\d+$/.test(distinctId);
}
