<?php

namespace App\Support\Authorization;

use App\Enums\AccessTier;
use App\Enums\Category;
use App\Enums\MembershipStatus;
use App\Features\PeopleRecords;
use App\Models\Document;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Member;
use App\Support\RouteSegments;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;

/**
 * Which pages a signed-in Member at access tier None (a Donor or Guest) may open (ADR-0038 §4,
 * amended 2026-12-19, #1117; #1176): what the Legacy app's home pages showed them, and nothing
 * else. The Dashboard, their own Profile, the Calendar, their own Hours and News, plus Help, sign-out and the
 * Persona switch. A route allowlist, so a new page is closed to them until it is listed here.
 *
 * Super-tier is unaffected, as is a support operator in their own session. A Persona the operator
 * switched to is gated like the Member it stands for, which is how a Donor's view is checked.
 *
 * A Donor's Friends Groups (#1209, ADR-0038 §4 amended 2026-12-20): behind PeopleRecords, a
 * Member with Category Donor also opens each Group that takes donors where they hold Donor
 * standing — its Overview, its Documents (a Folder, a download) and its extra-hours entry. Every
 * other Group route stays closed, and a Guest gets none of it.
 *
 * EnsureTierOpensPage enforces it; the navigation (HandleInertiaRequests) and the pages that link
 * onwards ask it too, so they never offer a page the gate refuses.
 */
final class NoneTierPages
{
    /**
     * The route names a tier None Member may open, beyond {@see AlwaysOpenRoutes}. A trailing `*`
     * matches a prefix. The language switch needs none of its own: it links to the same route in
     * French.
     *
     * @var list<string>
     */
    private const OPEN = [
        'home',
        'dashboard',
        'settings.*',
        'calendar',
        'hours',
        'news',
        'news.show',
        'help',
        'help.show',
        // Send feedback sits in the Help menu in every environment, Beta included (ADR-0029,
        // ADR-0035 §8).
        'feedback',
        'feedback.*',
        // They see the Beta banner too, so they can close it (#1243).
        'beta-banner.close',
        // The operator's switch into a Persona; the way back is in AlwaysOpenRoutes.
        'impersonation.start',
    ];

    /**
     * The Group page sections a Donor opens on their Friends Group (#1209).
     *
     * @var list<string>
     */
    public const FRIENDS_GROUP_SECTIONS = ['overview', 'documents', 'hours'];

    /**
     * The Group routes a Donor opens on their Friends Group, beside the sections of
     * `groups.show` (#1209). `documents.download` is bound by Document, not Group.
     *
     * @var list<string>
     */
    private const FRIENDS_GROUP_ROUTES = ['groups.documents.folder', 'documents.download', 'hours.store'];

    /**
     * Whether the page rule applies to this Member at all.
     */
    public static function restricts(Member $member): bool
    {
        return $member->category->accessTier() === AccessTier::None
            && ! $member->isAllDmv()
            && ! $member->isSupportOperator();
    }

    /**
     * Whether a restricted Member may open this route: one of the open names, or their own
     * Member page.
     */
    public static function opens(Member $member, Route $route): bool
    {
        $name = (string) $route->getName();

        if ($name === 'members.show') {
            $subject = $route->parameter('member');

            return (string) ($subject instanceof Member ? $subject->getKey() : $subject) === (string) $member->getKey();
        }

        if ($name === 'groups.show' || in_array($name, self::FRIENDS_GROUP_ROUTES, true)) {
            return self::opensFriendsGroupRoute($member, $route);
        }

        return self::opensName($name);
    }

    /**
     * The Groups that take donors where this Member, a Donor, holds Donor standing, while
     * PeopleRecords is on for them (#1209). Empty for anyone else. Active Groups only.
     *
     * @return Collection<int, Group>
     */
    public static function friendsGroups(Member $member): Collection
    {
        if ($member->category !== Category::Donor || ! PeopleRecords::isOnFor($member)) {
            return collect();
        }

        $member->loadMissing('memberships.group');

        return $member->memberships
            ->filter(fn (GroupMember $membership) => $membership->status === MembershipStatus::Donor
                && $membership->group->takes_donors
                && $membership->group->isActive())
            ->map(fn (GroupMember $membership) => $membership->group)
            ->unique('id')
            ->values();
    }

    /**
     * Whether the page rule gives this Member the Group as their Friends Group (#1209): its
     * Overview, Documents and extra-hours entry, and nothing else of it.
     */
    public static function opensFriendsGroup(Member $member, Group $group): bool
    {
        return self::restricts($member)
            && self::friendsGroups($member)->contains('id', $group->id);
    }

    /**
     * A Group route for a Donor: open on one of their Friends Groups, in one of its open
     * sections. The parameters may arrive bound or raw, as the middleware can run either side
     * of route-model binding.
     */
    private static function opensFriendsGroupRoute(Member $member, Route $route): bool
    {
        $group = $route->getName() === 'documents.download'
            ? self::documentGroup($route->parameter('document'))
            : self::routeGroup($route->parameter('group'));

        if ($group === null || ! self::opensFriendsGroup($member, $group)) {
            return false;
        }

        if ($route->getName() !== 'groups.show') {
            return true;
        }

        $section = $route->parameter('section');
        $section = $section === null ? 'overview' : RouteSegments::canonical((string) $section, app()->getLocale());

        return in_array($section, self::FRIENDS_GROUP_SECTIONS, true);
    }

    private static function routeGroup(mixed $group): ?Group
    {
        return $group instanceof Group ? $group : Group::where('slug', (string) $group)->first();
    }

    private static function documentGroup(mixed $document): ?Group
    {
        $document = $document instanceof Document ? $document : Document::find($document);

        return $document?->group;
    }

    /**
     * Whether this Member may open a route by name: anyone the rule does not restrict, or a
     * restricted Member when the name is open to them. For a link or a menu entry to offer.
     */
    public static function lets(Member $member, string $name): bool
    {
        return ! self::restricts($member) || self::opensName($name);
    }

    /**
     * Whether a route name is one a restricted Member may open.
     */
    public static function opensName(string $name): bool
    {
        foreach ([...self::OPEN, ...AlwaysOpenRoutes::NAMES] as $open) {
            if ($name === $open || (str_ends_with($open, '*') && str_starts_with($name, rtrim($open, '*')))) {
                return true;
            }
        }

        return false;
    }
}
