<?php

namespace App\Support;

use App\Features\FlagStatusPage;
use App\Models\Member;
use Laravel\Pennant\Feature;

/**
 * The Site status row's tabs (#1167, GLOSSARY "Site status", ADR-0027 §4): one place that
 * lists them, in tab order, each with the Gate ability its page authorizes and, for a flagged
 * page, its Feature flag. Three things read it, so they cannot disagree:
 *
 * - the `view-site-status` ability (the rail row), which passes when any tab is visible;
 * - each tab's page, which sends {@see self::tabsFor()} as its `siteStatusTabs` prop;
 * - the bare address, which lands a viewer who can't see Mail on their first visible tab.
 *
 * To add a tab, append one entry to {@see self::TABS}; the gate, the strip and the landing
 * redirect follow.
 */
final class SiteStatus
{
    /**
     * Each tab in render order: its localized `route` name, its copy key, the `gate` its page
     * authorizes, and an optional Feature `flag` class that hides it while off for the viewer.
     *
     * @var list<array{route: string, labelKey: string, gate: string, flag?: class-string}>
     */
    private const TABS = [
        ['route' => 'officer.site-status', 'labelKey' => 'site_status.tab.mail', 'gate' => 'view-mail-status'],
        ['route' => 'officer.site-status.help', 'labelKey' => 'site_status.tab.help', 'gate' => 'view-help-ledger'],
        ['route' => 'officer.site-status.downloads', 'labelKey' => 'site_status.tab.downloads', 'gate' => 'view-document-downloads'],
        ['route' => 'officer.site-status.flags', 'labelKey' => 'site_status.tab.flags', 'gate' => 'view-flag-status', 'flag' => FlagStatusPage::class],
    ];

    /**
     * The tabs this Member may open, in order, as localized hrefs (ADR-0008). A tab the Member
     * can't open is never sent.
     *
     * @return list<array{href: string, labelKey: string}>
     */
    public static function tabsFor(Member $member): array
    {
        return collect(self::TABS)
            ->filter(fn (array $tab) => $member->can($tab['gate']))
            ->reject(fn (array $tab) => isset($tab['flag']) && Feature::for($member)->inactive($tab['flag']))
            ->map(fn (array $tab) => ['href' => route($tab['route'], [], false), 'labelKey' => $tab['labelKey']])
            ->values()
            ->all();
    }

    /** Whether this Member may open at least one tab: the `view-site-status` ability. */
    public static function visibleTo(Member $member): bool
    {
        return self::tabsFor($member) !== [];
    }

    /** The Member's first visible tab's href, or null when they may open none. */
    public static function landingHref(Member $member): ?string
    {
        return self::tabsFor($member)[0]['href'] ?? null;
    }
}
