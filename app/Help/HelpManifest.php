<?php

namespace App\Help;

use App\Enums\ArticleStatus;
use App\Enums\FrenchState;
use App\Enums\HelpSection;
use App\Enums\Role;
use Illuminate\Support\Collection;

/**
 * The help manifest (ADR-0025) — one ordered list that is both the reader's index
 * and (with later tickets) the engineer's ledger. Sections appear in the order
 * their articles first appear; within a section the overview article leads, then
 * the task articles in listed order.
 *
 * Resolved from the container, so a test can bind a fixture set of articles the
 * same way the renderer takes a fixture root. Production uses {@see self::catalog()}.
 */
final class HelpManifest
{
    /**
     * The Beta FAQ, linked from the Beta banner (ADR-0035 §6, #1178). The one article a guest
     * can read, so a Member who cannot sign in can still find help (the exception to ADR-0025 §1).
     */
    public const BETA_FAQ = 'beta-faq';

    /**
     * The org reports' badge — the viewOrgReports audience (ADR-0022 §4): the DMV root's Chair,
     * Secretary and Statistician, a Records steward, and the super-tier. A role token names the
     * Role in any Group, so the badge cannot say "of the DMV root"; the article text does.
     */
    private const ORG_REPORTS_AUDIENCE = ['chair', 'secretary', 'statistician', 'records', 'super_tier'];

    /**
     * @param  list<HelpArticle>|null  $articles  A fixture set for tests; null uses the real catalog.
     */
    public function __construct(private readonly ?array $articles = null) {}

    /**
     * Every article, in display order. The overview of a section is listed first so
     * grouping preserves "overview then tasks" without a second sort. This is the ledger's
     * list: it keeps the articles that production hides from readers.
     *
     * @return list<HelpArticle>
     */
    public function all(): array
    {
        return $this->articles ?? self::catalog();
    }

    /** The article for a slug, or null when nothing maps it (a 404 at the seam). */
    public function find(string $slug): ?HelpArticle
    {
        return $this->collect()->firstWhere('slug', $slug);
    }

    /**
     * The sections that have at least one article, in display order.
     *
     * @return list<HelpSection>
     */
    public function sections(): array
    {
        return $this->collect()
            ->map(fn (HelpArticle $article) => $article->section)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The articles in a section, in display order (overview first).
     *
     * @return list<HelpArticle>
     */
    public function articlesIn(HelpSection $section): array
    {
        return $this->collect()
            ->filter(fn (HelpArticle $article) => $article->section === $section)
            ->values()
            ->all();
    }

    /**
     * The sections that have at least one published article — the index's grouping,
     * so a section of only drafts never shows an empty heading.
     *
     * @return list<HelpSection>
     */
    public function publishedSections(): array
    {
        return $this->collectPublished()
            ->map(fn (HelpArticle $article) => $article->section)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The published articles in a section, in display order — the index omits drafts.
     *
     * @return list<HelpArticle>
     */
    public function publishedIn(HelpSection $section): array
    {
        return $this->collectPublished()
            ->filter(fn (HelpArticle $article) => $article->section === $section)
            ->values()
            ->all();
    }

    /**
     * The published articles either side of a slug in display order, across section
     * boundaries — the article page's Previous and Next (#620). Drafts are never
     * neighbours, and a draft (or unknown slug) has none: [null, null].
     *
     * @return array{0: ?HelpArticle, 1: ?HelpArticle}
     */
    public function publishedNeighbours(string $slug): array
    {
        $published = $this->collectPublished()->values();

        $index = $published->search(fn (HelpArticle $article) => $article->slug === $slug);

        if ($index === false) {
            return [null, null];
        }

        return [$published->get($index - 1), $published->get($index + 1)];
    }

    /**
     * The Help topics tree for the article page (#619): each published section with its
     * published overview (null when it has none published) and its published task
     * articles grouped by Required role. Drafts never appear.
     *
     * @return list<array{section: HelpSection, overview: HelpArticle|null, groups: list<array{requires: list<string>, articles: list<HelpArticle>}>}>
     */
    public function topics(): array
    {
        return array_map(fn (HelpSection $section) => [
            'section' => $section,
            'overview' => collect($this->publishedIn($section))->firstWhere('isOverview', true),
            'groups' => $this->publishedTasksByRole($section),
        ], $this->publishedSections());
    }

    /**
     * A section's published task articles grouped by Required role: the articles that
     * need no role first, then each distinct role set in order of first appearance.
     * Within a group, articles keep display order.
     *
     * @return list<array{requires: list<string>, articles: list<HelpArticle>}>
     */
    public function publishedTasksByRole(HelpSection $section): array
    {
        return collect($this->publishedIn($section))
            ->reject(fn (HelpArticle $article) => $article->isOverview)
            ->groupBy(fn (HelpArticle $article) => implode(',', $article->requires))
            ->sortBy(fn (Collection $articles) => $articles->first()->requires === [] ? 0 : 1)
            ->map(fn (Collection $articles) => [
                'requires' => $articles->first()->requires,
                'articles' => $articles->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * The published article a route name maps to, or null. Drives Help for this page
     * in the top-bar Help menu (ADR-0025): a match yields the article, anything else no item. Drafts never
     * match, so a route mapped only by a draft resolves to null. When several
     * published articles map one page, a section overview wins over a task article
     * (a Group page opens the Groups overview, not "Record extra hours"); among
     * equals, catalogue order decides.
     */
    public function publishedForRoute(string $routeName): ?HelpArticle
    {
        return $this->collectPublished()
            ->filter(fn (HelpArticle $article) => in_array($routeName, $article->mappedRoutes(), true))
            ->sortByDesc(fn (HelpArticle $article) => $article->isOverview)
            ->first();
    }

    /** The slug of a section's overview article — the section crumb's destination. */
    public function overviewSlug(HelpSection $section): ?string
    {
        return $this->collect()
            ->first(fn (HelpArticle $article) => $article->section === $section && $article->isOverview)
            ?->slug;
    }

    /**
     * The role tokens a manifest entry may list in `requires`: every {@see Role}
     * value, plus the tiers that are not Group Roles — `super_tier`,
     * `support_operator`, and `records` (member-administration authority, held by
     * membership in the Records Group, not a standalone Role). The badge and its
     * lang labels draw from this set; the integrity test rejects anything outside it.
     *
     * @return list<string>
     */
    public static function requirableRoles(): array
    {
        return [
            ...array_map(fn (Role $role) => $role->value, Role::cases()),
            'super_tier',
            'support_operator',
            'records',
        ];
    }

    /**
     * Route names the ledger's gap list never counts as a page without an article
     * (ADR-0025 §9). Four kinds of localized GET route are not task pages a Volunteer
     * is walked through:
     *  - the Coming Soon stubs, pages that are not built yet, and routes that only redirect;
     *  - the CSV export twins, each the download sibling of a report page an article covers;
     *  - the auth GET routes, sign-in chrome no article documents;
     *  - the help centre's own pages, the index and article reader themselves.
     * POST-only write seams never reach the gap list at all — it lists GET routes only.
     * The ledger's integrity test keeps this list honest: every name here is a real route.
     *
     * @return list<string>
     */
    public static function ledgerRouteExclusions(): array
    {
        return [
            // Coming Soon stubs (routes/web.php) — pages that do not exist yet.
            'renew',
            // Redirects — Officer Tools › Reports opens Summary Committee Statistics (#1150).
            'officer.reports',
            // CSV export twins — each rides behind a report page an article covers.
            'groups.hours.report.csv',
            'groups.hours.month.csv',
            'groups.hours.member.csv',
            'groups.hours.extra.csv',
            'groups.hours.meetings.csv',
            'groups.hours.tour-summary.csv',
            'groups.hours.tour-detail.csv',
            'hours.committee-summary.csv',
            'hours.committee-detailed.csv',
            'hours.visitor-summary.csv',
            'hours.ranked.csv',
            'hours.zero-hours.csv',
            'hours.zero-shift-hours.csv',
            'hours.zero-extra-hours.csv',
            'hours.wayfinders-activity.csv',
            // Auth GET routes — sign-in chrome, not task pages.
            'login', 'password.request', 'password.reset',
            // The help centre's own pages — the index and the article reader.
            'help', 'help.show',
            // Tester feedback — a staging tool with no help article (ADR-0029 §14).
            'feedback',
            // Site status tabs with no help article (#1167): the Help ledger itself and Flags.
            'officer.site-status.help',
            'officer.site-status.flags',
        ];
    }

    /**
     * The real catalogue. An article lands draft and flips to published once its
     * screenshots are on disk (ADR-0025); the two Getting started articles shipped first.
     *
     * @return list<HelpArticle>
     */
    private static function catalog(): array
    {
        return [
            new HelpArticle('getting-started', HelpSection::GettingStarted, isOverview: true, status: ArticleStatus::Published, route: 'dashboard'),
            new HelpArticle('change-your-language', HelpSection::GettingStarted, status: ArticleStatus::Published),
            // The First sign-in and Set password (#1177, ADR-0035 §7).
            new HelpArticle('set-your-password', HelpSection::GettingStarted, status: ArticleStatus::Draft, route: 'set-password'),
            // The Beta FAQ (#1178): linked from the Beta banner, and the one article a guest can read.
            new HelpArticle(self::BETA_FAQ, HelpSection::GettingStarted, fr: FrenchState::MachineTranslated),

            // Volunteer basics (#524) — the everyday pages, one section per app area.
            new HelpArticle('dashboard', HelpSection::Dashboard, isOverview: true, status: ArticleStatus::Published, route: 'dashboard'),

            new HelpArticle('my-hours', HelpSection::MyHours, isOverview: true, status: ArticleStatus::Published, route: 'hours'),
            new HelpArticle('record-extra-hours', HelpSection::MyHours, status: ArticleStatus::Published, route: 'groups.show'),
            new HelpArticle('read-your-hours', HelpSection::MyHours, status: ArticleStatus::Published, route: 'hours'),

            // My Calendar (#1049, spec #898): one Member's Sign-ups and accepted Invitations across every Group.
            new HelpArticle('my-calendar', HelpSection::MyCalendar, isOverview: true, status: ArticleStatus::Published, route: 'calendar'),

            new HelpArticle('directory', HelpSection::Directory, isOverview: true, status: ArticleStatus::Published, route: 'directory'),
            new HelpArticle('find-a-member', HelpSection::Directory, status: ArticleStatus::Published, route: 'directory'),
            new HelpArticle('what-you-can-see-about-a-member', HelpSection::Directory, status: ArticleStatus::Published, route: 'members.show'),
            new HelpArticle('member-lists-and-the-member-record', HelpSection::Directory, requires: ['records'], status: ArticleStatus::Published, route: 'officer.members', routes: ['officer.members.record']),
            // Saved queries (#923, ADR-0038 §7): member administration's named filters.
            new HelpArticle('saved-queries', HelpSection::Directory, requires: ['records'], status: ArticleStatus::Published, route: 'officer.members.queries', routes: ['officer.members.queries.create', 'officer.members.queries.edit', 'officer.members.queries.run']),
            new HelpArticle('remove-personal-data', HelpSection::Directory, requires: ['records'], status: ArticleStatus::Published, route: 'officer.members.remove-personal-data'),
            // Add member (#1215, #1216, ADR-0038 §5): the Current list's Add member, for member administration.
            new HelpArticle('add-a-member', HelpSection::Directory, requires: ['records'], status: ArticleStatus::Draft, fr: FrenchState::MachineTranslated, route: 'officer.members'),
            // Emergency information (#1208, #1216, ADR-0038 §4): Category Security and member
            // administration. No role token names Category Security, so the article carries no badge.
            new HelpArticle('emergency-information', HelpSection::Directory, status: ArticleStatus::Draft, fr: FrenchState::MachineTranslated, route: 'officer.members.emergency'),
            // Running the renewal (#937, spec #915, ADR-0038 §9): Renewal settings and the paid-through year.
            new HelpArticle('running-the-renewal', HelpSection::Directory, requires: ['records'], status: ArticleStatus::Published, route: 'officer.members.renewal'),
            // Running intake (#931, spec #914, ADR-0038 §8): the Membership Group's Applicants. No role
            // token names the `applicants` holder, so the article carries no badge.
            new HelpArticle('running-intake', HelpSection::Directory, status: ArticleStatus::Published, route: 'officer.members.list.applicants', routes: ['officer.members.applicants.show']),

            new HelpArticle('news', HelpSection::News, isOverview: true, status: ArticleStatus::Published, route: 'news'),
            new HelpArticle('read-news', HelpSection::News, status: ArticleStatus::Published, route: 'news'),
            new HelpArticle('post-a-news-item', HelpSection::News, status: ArticleStatus::Published, route: 'news'),

            // Invitations (#910, spec #901, ADR-0034). Replying is for every Member; the Host's
            // tasks need Full access, which is a Category, not a role token, so they carry no badge.
            new HelpArticle('invitations', HelpSection::Invitations, isOverview: true, status: ArticleStatus::Published, route: 'invitations'),
            new HelpArticle('reply-to-an-invitation', HelpSection::Invitations, status: ArticleStatus::Published, route: 'invitations', routes: ['invitations.show']),
            new HelpArticle('create-an-invitation', HelpSection::Invitations, status: ArticleStatus::Published, route: 'invitations.hosting', routes: ['invitations.create', 'invitations.edit']),
            new HelpArticle('pick-your-guests', HelpSection::Invitations, status: ArticleStatus::Published, route: 'invitations.guests'),
            new HelpArticle('send-an-invitation', HelpSection::Invitations, status: ArticleStatus::Published, route: 'invitations.hosting'),
            new HelpArticle('track-the-replies', HelpSection::Invitations, status: ArticleStatus::Published, route: 'invitations.replies'),
            new HelpArticle('set-a-reply-for-a-guest', HelpSection::Invitations, status: ArticleStatus::Published, route: 'invitations.replies'),
            new HelpArticle('email-accepted-guests', HelpSection::Invitations, status: ArticleStatus::Published, route: 'invitations.replies'),

            // Groups and Scheduling for members (#525) — what an ordinary Member of a Group does.
            new HelpArticle('groups', HelpSection::Groups, isOverview: true, route: 'groups.show'),
            new HelpArticle('find-your-group', HelpSection::Groups),
            new HelpArticle('group-page-tabs', HelpSection::Groups, route: 'groups.show'),
            // Meetings for every Member (#1201, ADR-0044): who sees a meeting and who opens its files.
            new HelpArticle('meetings-you-take-part-in', HelpSection::Groups, status: ArticleStatus::Published, route: 'groups.show'),
            // Groups, officer part (#526) — roster and meetings, run by a Group's officers.
            new HelpArticle('manage-your-groups-roster', HelpSection::Groups, requires: ['secretary', 'chair'], status: ArticleStatus::Published, route: 'groups.show'),
            // Add donor, Remove a Donor and Donations (#1210-#1212, #1216, ADR-0038 §16) on a Friends
            // Group's roster. The Treasurer keeps Donations too, so the badge reads Secretary, Chair or Treasurer.
            new HelpArticle('add-donors-and-record-donations', HelpSection::Groups, requires: ['secretary', 'chair', 'treasurer'], status: ArticleStatus::Draft, fr: FrenchState::MachineTranslated, route: 'groups.show'),
            new HelpArticle('record-a-meeting', HelpSection::Groups, requires: ['secretary', 'chair'], status: ArticleStatus::Published, route: 'groups.show'),
            new HelpArticle('edit-your-groups-about-us-and-banner', HelpSection::Groups, requires: ['secretary', 'chair'], status: ArticleStatus::Published, route: 'groups.show'),
            // Group Settings tab (#608, ADR-0027) — the officers-only tab that holds a Group's settings.
            // The tab's sections belong to a schedule admin or, for Group tours, a Booker (#1078), so the
            // badge reads Scheduler, Booker or Chair.
            new HelpArticle('group-settings', HelpSection::Groups, requires: ['scheduler', 'booker', 'chair'], status: ArticleStatus::Published, route: 'groups.show'),
            // Tours and qualifications (#788, spec #786, ADR-0033) — the Vetting officer's Tour list
            // and kind mapping on the Settings tab, and the by-Tour and by-Member qualification
            // screens (#789), the Tours tab every Member of the Group reads (#792), signing up for a
            // Tour (#790), and placing on and changing a Tour (#791). Mixed audience, so no `requires`
            // badge: every Member reads the Tours tab and sign-up sections.
            new HelpArticle('tours-and-qualifications', HelpSection::Groups, status: ArticleStatus::Draft, route: 'groups.show', routes: ['groups.tours.show', 'groups.tours.member']),
            // Objects tab (#1064, spec #1057, ADR-0039 §3, §8) — every Member reads the list, the
            // detail and the Favourites; the Scheduler or Chair adds Objects and sets their status.
            new HelpArticle('objects-and-favourites', HelpSection::Groups, status: ArticleStatus::Published, route: 'groups.show'),
            new HelpArticle('look-after-your-groups-objects', HelpSection::Groups, requires: ['scheduler', 'chair'], status: ArticleStatus::Published, route: 'groups.show'),
            // Booking types (#794, spec #787, ADR-0032 §6) — the Booker's Group tours card on the
            // Settings tab: the booking types and the group-tour settings.
            new HelpArticle('manage-your-groups-booking-types', HelpSection::Groups, requires: ['booker', 'chair'], status: ArticleStatus::Draft, route: 'groups.show'),
            // Document library (#719, spec #290, ADR-0030) — reading a Group's library, then the
            // Librarian's work on it. Both map the Folder page; the tab itself rides on groups.show.
            new HelpArticle('find-a-document-in-a-groups-library', HelpSection::Groups, status: ArticleStatus::Published, route: 'groups.documents.folder'),
            new HelpArticle('run-your-groups-document-library', HelpSection::Groups, requires: ['librarian', 'chair'], status: ArticleStatus::Published, route: 'groups.documents.folder'),
            new HelpArticle('check-who-opened-a-document', HelpSection::Groups, requires: ['super_tier'], status: ArticleStatus::Published, route: 'officer.site-status.downloads'),
            // DMV Settings › Groups (#845, ADR-0036 §2-§5): the tree, create, the structure form, archive.
            new HelpArticle('administer-groups', HelpSection::Groups, requires: ['super_tier'], status: ArticleStatus::Draft, route: 'officer.settings', routes: ['officer.settings.group']),
            // DMV Settings › Stewardships (#846, ADR-0036 §7).
            new HelpArticle('assign-a-stewardship', HelpSection::Groups, requires: ['super_tier'], status: ArticleStatus::Draft, route: 'officer.settings.stewardships'),
            // Sub-groups for parent officers (#889, PRD #881, ADR-0036 §11): a Group's Secretary or
            // Chair works in a scoped DMV Settings, reached from the Settings tab's Manage sub-groups card.
            new HelpArticle('manage-your-groups-sub-groups', HelpSection::Groups, requires: ['secretary', 'chair'], status: ArticleStatus::Draft, route: 'officer.settings', routes: ['officer.settings.group', 'groups.show']),

            new HelpArticle('scheduling', HelpSection::Scheduling, isOverview: true, route: 'groups.scheduling.show'),
            new HelpArticle('sign-up-for-a-shift', HelpSection::Scheduling, route: 'groups.scheduling.show'),
            new HelpArticle('cancel-a-sign-up', HelpSection::Scheduling, route: 'groups.scheduling.show'),
            // Group tours (#795, spec #787, ADR-0032 §1, §4, §5) — a Booker adds a Booking, and every
            // reader finds it on the month's group-tour Schedule.
            new HelpArticle('add-a-group-tour', HelpSection::Scheduling, requires: ['booker', 'chair'], status: ArticleStatus::Draft, route: 'groups.scheduling.show'),
            // Changing, moving and deleting a group tour (#796, ADR-0032 §1, §3, §4).
            new HelpArticle('change-or-delete-a-group-tour', HelpSection::Scheduling, requires: ['booker', 'statistician', 'chair'], status: ArticleStatus::Draft, route: 'groups.scheduling.show'),
            // Signing up for a group tour and handing the seat to a substitute (#798, ADR-0032 §8).
            // Any Member of a Group that runs bookings.
            new HelpArticle('sign-up-for-a-group-tour', HelpSection::Scheduling, status: ArticleStatus::Draft, route: 'groups.scheduling.show'),
            // Group tour emails (#799, ADR-0032 §9) — the Request and Confirmation, sent again from a
            // group tour, and the Group's copy address.
            new HelpArticle('send-group-tour-emails', HelpSection::Scheduling, requires: ['booker', 'chair'], status: ArticleStatus::Draft, route: 'groups.scheduling.show'),
            // Earned and the Statistician's correction (#797, ADR-0032 §7).
            new HelpArticle('correct-earned-on-a-group-tour', HelpSection::Scheduling, requires: ['statistician', 'chair'], status: ArticleStatus::Draft, route: 'groups.scheduling.show'),
            new HelpArticle('record-your-visitor-count', HelpSection::Scheduling, status: ArticleStatus::Published, route: 'groups.scheduling.show'),
            new HelpArticle('shifts-you-owe-a-number-for', HelpSection::Scheduling, status: ArticleStatus::Published, route: 'groups.scheduling.show'),
            new HelpArticle('reminders', HelpSection::Scheduling),
            // Self-serve Shifts for members (#590, ADR-0026 §1–§6) — a member of a self-serve
            // Group writes their own Shift. No role: any Member of such a Group.
            new HelpArticle('write-your-own-shift', HelpSection::Scheduling, status: ArticleStatus::Published, route: 'groups.scheduling.show'),
            // Scheduling, officer part (#526) — the schedule-admin tasks a Scheduler or Chair does. The
            // Reminders, Empty-desk, Shift kinds and Objects cards sit on the Group Settings tab
            // (ADR-0027 §2), so their articles map to the Group page, not the Scheduling tab.
            new HelpArticle('create-a-schedule-and-shifts', HelpSection::Scheduling, requires: ['scheduler', 'chair'], status: ArticleStatus::Published, route: 'groups.scheduling.show'),
            new HelpArticle('add-or-remove-many-shifts', HelpSection::Scheduling, requires: ['scheduler', 'chair'], status: ArticleStatus::Published, route: 'groups.scheduling.show'),
            new HelpArticle('assign-a-member-to-a-shift', HelpSection::Scheduling, requires: ['scheduler', 'chair'], status: ArticleStatus::Published, route: 'groups.scheduling.show'),
            new HelpArticle('correct-a-visitor-count', HelpSection::Scheduling, requires: ['scheduler', 'chair'], status: ArticleStatus::Published, route: 'groups.scheduling.show'),
            new HelpArticle('set-reminders-and-the-empty-desk-alert', HelpSection::Scheduling, requires: ['scheduler', 'chair'], status: ArticleStatus::Published, route: 'groups.show'),
            new HelpArticle('manage-your-groups-shift-kinds', HelpSection::Scheduling, requires: ['scheduler', 'chair'], status: ArticleStatus::Published, route: 'groups.show'),
            // Offer a Shift to chosen Groups or a saved group list (#1012, ADR-0021 §4).
            new HelpArticle('offer-a-shift-to-chosen-groups', HelpSection::Scheduling, requires: ['scheduler', 'chair'], status: ArticleStatus::Published, route: 'groups.scheduling.show'),
            // Self-serve maintenance for schedule admins (#590, ADR-0026 §3, §4, §8) — the Objects
            // handling collection and the off-site kind that widens their hold.
            new HelpArticle('objects-and-off-site-stations', HelpSection::Scheduling, requires: ['scheduler', 'chair'], status: ArticleStatus::Published, route: 'groups.show'),

            // Hours and reports (#526) — the officer reports and the entry that feeds them.
            new HelpArticle('hours-and-reports', HelpSection::HoursAndReports, isOverview: true, status: ArticleStatus::Published, route: 'groups.hours.report'),
            new HelpArticle('run-your-groups-hours-report', HelpSection::HoursAndReports, requires: ['statistician', 'chair'], status: ArticleStatus::Published, route: 'groups.hours.report', routes: ['groups.hours.month', 'groups.hours.member', 'groups.hours.extra', 'groups.hours.meetings']),
            // Tour Summary and Tour Detail (#800, ADR-0032 §12), with the exhibition revenue entry.
            new HelpArticle('run-the-tour-reports', HelpSection::HoursAndReports, requires: ['statistician', 'chair'], status: ArticleStatus::Draft, route: 'groups.hours.tour-summary', routes: ['groups.hours.tour-detail']),
            new HelpArticle('export-a-report-as-csv', HelpSection::HoursAndReports, status: ArticleStatus::Published, route: 'groups.hours.report'),
            new HelpArticle('enter-and-correct-hours', HelpSection::HoursAndReports, status: ArticleStatus::Published, route: 'groups.show'),
            new HelpArticle('the-org-wide-reports', HelpSection::HoursAndReports, requires: self::ORG_REPORTS_AUDIENCE, status: ArticleStatus::Published, route: 'hours.committee-summary', routes: ['hours.committee-detailed', 'hours.visitor-summary', 'hours.ranked', 'hours.zero-hours', 'hours.zero-shift-hours', 'hours.zero-extra-hours']),
            new HelpArticle('read-wayfinders-activity', HelpSection::HoursAndReports, requires: self::ORG_REPORTS_AUDIENCE, status: ArticleStatus::Published, route: 'hours.wayfinders-activity'),

            // Emailing and support (#527, ADR-0024) — the composer, its Audiences, and the Mail
            // status ledger; then the dev Role-switcher, its own small section.
            new HelpArticle('emailing', HelpSection::Emailing, isOverview: true, status: ArticleStatus::Published),
            new HelpArticle('send-a-direct-message', HelpSection::Emailing, status: ArticleStatus::Published, route: 'members.show'),
            new HelpArticle('send-a-broadcast', HelpSection::Emailing, status: ArticleStatus::Published, route: 'groups.show'),
            new HelpArticle('pick-an-audience', HelpSection::Emailing, status: ArticleStatus::Published, route: 'groups.show'),
            new HelpArticle('attach-a-file', HelpSection::Emailing, status: ArticleStatus::Published, route: 'groups.show'),
            new HelpArticle('queued-for-n-members', HelpSection::Emailing, status: ArticleStatus::Published),
            new HelpArticle('set-the-no-email-flag', HelpSection::Emailing, requires: ['records'], status: ArticleStatus::Published, route: 'members.show'),
            new HelpArticle('read-the-mail-status-page', HelpSection::Emailing, requires: ['super_tier'], status: ArticleStatus::Published, route: 'officer.site-status'),
            // Communications and Flash Messages (#1163, spec #1158, ADR-0043). Mixed audience: an org-wide
            // sender uses the page, and every Member reads the pop-up. No role token names the org-wide
            // sender, so the article carries no badge.
            new HelpArticle('communications-and-flash-messages', HelpSection::Emailing, status: ArticleStatus::Published, route: 'officer.communications'),

            new HelpArticle('settings', HelpSection::Settings, isOverview: true, status: ArticleStatus::Published, route: 'settings.profile'),
            new HelpArticle('update-your-profile', HelpSection::Settings, status: ArticleStatus::Published, route: 'settings.profile'),
            new HelpArticle('change-your-password', HelpSection::Settings, status: ArticleStatus::Published, route: 'settings.password'),
            new HelpArticle('record-your-skills', HelpSection::Settings, status: ArticleStatus::Published, route: 'settings.skills'),
            // The Member's yearly Renewal (#941, ADR-0038 §9): its four steps and the state in My Profile.
            new HelpArticle('renewing-your-membership', HelpSection::Settings, status: ArticleStatus::Published, route: 'renew', routes: ['renew.form', 'renew.skills', 'renew.payment', 'renew.contact']),

            // Support (#527, ADR-0009) — the non-production dev Role-switcher, an operator tool.
            // The Role-switcher is off in production, so its articles are hidden there (#1267).
            new HelpArticle('support', HelpSection::Support, isOverview: true, requires: ['support_operator'], status: ArticleStatus::Published, hiddenInProduction: true),
            new HelpArticle('use-the-role-switcher', HelpSection::Support, requires: ['support_operator'], status: ArticleStatus::Published, hiddenInProduction: true),
            new HelpArticle('return-to-yourself', HelpSection::Support, requires: ['support_operator'], status: ArticleStatus::Published, hiddenInProduction: true),
        ];
    }

    /**
     * The articles that exist for readers here, in display order: every reader method starts
     * from this list. Production leaves out the articles about tools that are off there (#1267).
     *
     * @return Collection<int, HelpArticle>
     */
    private function collect(): Collection
    {
        return collect($this->all())
            ->reject(fn (HelpArticle $article) => $article->hiddenInProduction && app()->isProduction())
            ->values();
    }

    /** @return Collection<int, HelpArticle> Published articles only, in display order; keys are not reindexed. */
    private function collectPublished(): Collection
    {
        return $this->collect()->filter(fn (HelpArticle $article) => $article->status === ArticleStatus::Published);
    }
}
