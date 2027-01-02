<?php

namespace App\Http\Middleware;

use App\Enums\Kind;
use App\Enums\ListingVisibility;
use App\Enums\MembershipStatus;
use App\Features\Communications;
use App\Features\PeopleRecords;
use App\Help\HelpManifest;
use App\Http\Controllers\ImpersonationController;
use App\Models\Applicant;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\HoursRecord;
use App\Models\Member;
use App\Personas\Persona;
use App\Personas\PersonaCatalogue;
use App\Personas\PersonaDrift;
use App\Support\AppVersion;
use App\Support\Authorization\GatedEntry;
use App\Support\Authorization\NoneTierPages;
use App\Support\BetaBanner;
use App\Support\Communications\FlashMessagePopup;
use App\Support\FeedbackIdentity;
use App\Support\Flags\Flags;
use App\Support\Mail\BetaMailSwitch;
use App\Support\RouteSegments;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Inertia\Middleware;
use Laravel\Pennant\Feature;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Routes whose language-switch twin keeps the query string: Reset password's email (#1284).
     */
    private const TWIN_KEEPS_QUERY = ['password.reset'];

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        return array_merge(parent::share($request), [
            'name' => config('app.name'),
            'quote' => ['message' => trim($message), 'author' => trim($author)],
            // Active locale, resolved from the URL by mcamara's localize middleware
            // (ADR-0008). Surfaced so the laravel-vue-i18n bridge boots in the right
            // locale on first paint (the prop is in the initial Inertia payload).
            'locale' => app()->getLocale(),
            // The organization's wall-clock timezone. Datetimes cross the wire as
            // UTC instants; the client formats every one of them in *this* zone, so
            // a meeting reads at the same o'clock for every viewer regardless of
            // where their device thinks it is.
            'timezone' => config('app.org_timezone'),
            // The deployed version for the footer (#673): the short commit id and the
            // deploy instant (UTC). Null in local development, where the footer shows "dev".
            'appVersion' => AppVersion::current(),
            // Per-locale URI-segment translation table, for localising the static
            // nav hrefs (the fixture authors them English-canonical) so in-app
            // navigation stays in the active locale instead of reverting to English
            // (ADR-0008). Keyed by non-default locale → { englishSegment: localised }.
            'routeSegments' => RouteSegments::table(),
            // Top-bar language switcher (ADR-0013): the active locale plus every
            // supported locale's twin URL for the current page. Each option's url
            // is the page's twin in that locale, or null when no twin is
            // registered — the option renders disabled rather than offering a link
            // that 404s (ADR-0008 / #110).
            'localeSwitcher' => $this->localeSwitcher($request),
            // Fixed global top-bar navigation (#194, ADR-0013 amendment): the
            // cross-domain destinations, distinct from a Group's section set and
            // the rail. Hrefs are localized server-side (ADR-0008); gating is
            // resolved here, never echoed from the client.
            'chromeNav' => $this->chromeNav($request),
            // Grouping rail (PRD #209): the per-Member Group/officer navigation,
            // built and pruned server-side and shared as a single prop — all three
            // zones (My Groups, Other Groups, Officer Tools). Hrefs are localized
            // server-side, gating resolves here — the client renders only what it is given.
            'rail' => $this->rail($request),
            // Dev/QA role-switcher (PRD #220, ADR-0009 dev half): the data the
            // floating impersonation toolbar renders from — the grouped Persona
            // picker and the active-impersonation state. Null in production and
            // whenever the visibility rule fails, so an ordinary Member (and every
            // production request) ships nothing. Built server-side like chromeNav /
            // rail; the toolbar computes no persona list, grouping, or authority.
            'impersonation' => $this->impersonation($request),
            // The account menu's Renew link (#939, ADR-0038 §9): null unless the signed-in Member
            // must act on the Renewal; else why, and the link's text key.
            'renewal' => $this->renewal($request),
            'auth' => [
                'user' => $request->user(),
                // Coarse, app-wide capability map for chrome/nav (ADR-0017 §9).
                // UI hint only — every action is enforced server-side; hiding a
                // control is never the lock. Fine-grained per-resource `can` props
                // are computed by the relevant policy on each page.
                'can' => [
                    'administerMembers' => (bool) $request->user()?->can('administer-members'),
                ],
            ],
            // Persisted sidebar state. The cookie is written client-side by the
            // shadcn SidebarProvider (raw, hence excepted from encryption in
            // bootstrap/app.php); seeding it here lets the rail render expanded
            // or collapsed on first paint without a flash. Defaults to open.
            'sidebarOpen' => $request->cookie('sidebar:state') !== 'false',
            // Whether the Feedback forms follow with the account's email (Beta, #861, ADR-0029
            // §15): when true, "Email me updates" is a checkbox alone, with no email field.
            'feedbackUsesAccountIdentity' => FeedbackIdentity::usesAccountIdentity(),
            // The names of the Feature flags on for the signed-in Member (ADR-0042 §10), so Vue
            // can hide a flagged nav item or button. Empty for a guest. A hint only: a flagged
            // route answers 404 on its own, and a flag never grants authorization.
            'flags' => Flags::activeFor($request->user()),
            // Email is held on Beta (ADR-0043 §7, #1281): while the mail switch is on, the composer
            // and Invitation sheets say so before a send, and the Booking mail buttons and Email
            // results say nothing was sent after one.
            'composerEmailHeld' => BetaMailSwitch::on(),
            // PostHog analytics (ADR-0045, #1271): the PostHog key and host, the route name the
            // page view carries, and the signed-in Member's ID and access. Null when no key is set
            // or a Support-operator is impersonating; then the browser loads no PostHog script.
            'analytics' => $this->analytics($request),
            // The Beta banner (ADR-0035 §6, #1178): on every page, the sign-in pages too, while
            // the Beta mail switch is on, so Beta has one switch. A signed-in Member can
            // close it until their next sign-in (#1243). Null hides it; else the Beta FAQ's link in
            // the page's language, readable by a guest.
            'betaBanner' => BetaMailSwitch::on() && ! BetaBanner::isClosed($request)
                ? ['faqHref' => $this->localizedPath('routes.help.show', ['article' => HelpManifest::BETA_FAQ])]
                : null,
            // The Flash Message pop-up (ADR-0043 §5): the Member's live, unhidden messages on the
            // first page of a visit, then empty. A closure, so only a rendered page uses up the
            // visit, not a redirect.
            'flashMessages' => fn () => FlashMessagePopup::take($request),
            // Flashed one-shot output that must survive a redirect into the next page's
            // props (#362 / #363, PRD #352). A bulk Shift or Sign-up run is N single writes
            // plus a report: the controller flashes `shiftsBulk` / `assignmentsBulk` — how
            // many were written or removed, and every skipped row with its reason — and this
            // seam carries that report across the `back()` redirect so the Scheduler reads it
            // as output, not an error. Null when no run flashed it (the common case).
            'flash' => [
                'shiftsBulk' => $request->session()->get('shiftsBulk'),
                'assignmentsBulk' => $request->session()->get('assignmentsBulk'),
                // The address a Tester just followed a Feedback item with (#857, ADR-0029 §15),
                // shown once as "Updates go to <address>" so they can spot a typo. Only the
                // sender's own next page carries it.
                'feedbackFollowing' => $request->session()->get('feedbackFollowing'),
                // Whether the extra-hours entry just submitted was recorded or changed nothing,
                // and for which month (#435).
                'hoursEntry' => $request->session()->get('hoursEntry'),
            ],
        ]);
    }

    /**
     * The fixed global top-bar nav model (#194): the primary cross-domain
     * destinations plus the Help menu, shared on every page. Each destination's
     * href is localized to the active locale (ADR-0008); declared gating is resolved
     * here against the signed-in member, so the client never echoes authority back.
     *
     * @return array{destinations: list<array{key: string, labelKey: string, href: string, within?: list<string>}>, help: array{labelKey: string, items: list<array{key: string, labelKey: string, href: string}>}}
     */
    private function chromeNav(Request $request): array
    {
        // Primary destinations, in render order (My Hours · My Calendar · News · Invitations ·
        // Directory), each pointing at its live route. My Hours also owns Summary Visitor
        // Interactions, which Members reach from it but which lives under Officer Tools ›
        // Reports (#1150), so the top bar still lights My Hours there.
        $primary = [
            ['key' => 'hours', 'route' => 'hours', 'labelKey' => 'nav.personal.hours', 'within' => ['hours.visitor-summary']],
            ['key' => 'calendar', 'route' => 'calendar', 'labelKey' => 'nav.personal.calendar'],
            ['key' => 'news', 'route' => 'news', 'labelKey' => 'nav.personal.news'],
            ['key' => 'invitations', 'route' => 'invitations', 'labelKey' => 'nav.personal.invitations'],
            ['key' => 'directory', 'route' => 'directory', 'labelKey' => 'nav.personal.directory'],
        ];

        return [
            'destinations' => collect($primary)
                ->filter(fn (array $spec) => $this->destinationVisible($request, $spec))
                ->map(fn (array $spec) => $this->destination($spec))
                ->values()
                ->all(),
            'help' => $this->helpMenu($request),
        ];
    }

    /**
     * The top-bar Help menu (ADR-0025 amendment, #675). It is always a menu, even with
     * one item. The middleware resolves the current route name against the help
     * manifest: a published article adds Help for this page, first; an unmapped page, or
     * one mapped only by a draft, gets no page item. Help centre is always there. Hrefs
     * are localized (ADR-0008) so switching language on the article stays on it.
     *
     * Send feedback and See all feedback close the menu (#676, ADR-0029 §12), in every
     * environment, Beta included (#1186, ADR-0035 §8). Both carry the Feedback page href:
     * Send feedback opens the dialog, which posts there.
     *
     * @return array{labelKey: string, items: list<array{key: string, labelKey: string, href: string}>}
     */
    private function helpMenu(Request $request): array
    {
        $routeName = $request->route()?->getName();
        $article = $routeName === null
            ? null
            : app(HelpManifest::class)->publishedForRoute($routeName);

        $items = [];

        if ($article !== null) {
            $items[] = [
                'key' => 'page',
                'labelKey' => 'nav.help_menu.page',
                'href' => $this->localizedPath('routes.help.show', ['article' => $article->slug]),
            ];
        }

        $items[] = ['key' => 'centre', 'labelKey' => 'nav.help_menu.centre', 'href' => $this->localizedPath('routes.help')];

        $feedback = $this->localizedPath('routes.feedback');
        $items[] = ['key' => 'feedback-send', 'labelKey' => 'nav.help_menu.feedback_send', 'href' => $feedback];
        $items[] = ['key' => 'feedback-list', 'labelKey' => 'nav.help_menu.feedback_list', 'href' => $feedback];

        return ['labelKey' => 'nav.help', 'items' => $items];
    }

    /**
     * @return array{eligibility: string, labelKey: string}|null
     */
    private function renewal(Request $request): ?array
    {
        $eligibility = $request->user()?->renewalEligibility();

        if ($eligibility === null || ! $eligibility->eligible()) {
            return null;
        }

        return ['eligibility' => $eligibility->value, 'labelKey' => $eligibility->labelKey()];
    }

    /**
     * The grouping rail (PRD #209), built per signed-in Member and server-pruned —
     * the client receives only the nodes it may see. Ships all three zones: My Groups,
     * Other Groups, and Officer Tools (each per-item gated by a real authority). A zone is
     * omitted whole when nothing in it survives for the Member. Guests get an empty rail.
     *
     * @return array{myGroups?: array{labelKey: string, items: list<array<string, mixed>>}, otherGroups?: array{labelKey: string, items: list<array<string, mixed>>}, officer?: array{labelKey: string, items: list<array{key: string, labelKey: string, href: string}>}}
     */
    private function rail(Request $request): array
    {
        $member = $request->user();

        if ($member === null) {
            return [];
        }

        // A tier None Member opens no Officer Tool and no Group page (#1176), except a Donor's
        // Friends Groups (#1209): those alone, under My Groups, with no children.
        if (NoneTierPages::restricts($member)) {
            $friendsGroups = NoneTierPages::friendsGroups($member);

            return $friendsGroups->isEmpty() ? [] : ['myGroups' => [
                'labelKey' => 'nav.rail.my_groups',
                'items' => $this->sortNodes($friendsGroups)
                    ->map(fn (Group $group) => $this->nodeAttributes($group))
                    ->values()
                    ->all(),
            ]];
        }

        $rail = [];

        if ($myGroups = $this->myGroups($member)) {
            $rail['myGroups'] = $myGroups;
        }

        if ($otherGroups = $this->otherGroups($member)) {
            $rail['otherGroups'] = $otherGroups;
        }

        if ($officer = $this->officer($member)) {
            $rail['officer'] = $officer;
        }

        return $rail;
    }

    /**
     * The analytics prop (ADR-0045, amended 2026-12-31): null unless a PostHog key is set, and
     * null during a support session, so a Support-operator's clicks never land on a Member. The
     * page view carries the route name (the same in both languages). A signed-in Member is
     * identified by their Member ID with their Category and whether they hold an officer role or
     * super-tier, never their name or email.
     *
     * @return array{key: string, host: string, route: string|null, member: array{id: int, category: string, officer: bool, super_tier: bool}|null}|null
     */
    private function analytics(Request $request): ?array
    {
        $key = config('services.posthog.key');

        if (blank($key) || $request->session()->has(ImpersonationController::OPERATOR_KEY)) {
            return null;
        }

        $member = $request->user();

        return [
            'key' => $key,
            'host' => config('services.posthog.host'),
            'route' => $request->route()?->getName(),
            'member' => $member ? [
                'id' => $member->id,
                'category' => $member->category->value,
                'officer' => $member->memberships()->whereHas('roles')->exists(),
                'super_tier' => $member->isAllDmv(),
            ] : null,
        ];
    }

    /**
     * The dev/QA role-switcher prop (PRD #220, ADR-0009 dev half). Null in production
     * and whenever the visibility rule fails; otherwise it carries the grouped Persona
     * picker and the active-impersonation state, both computed here so the toolbar is
     * pure presentation.
     *
     * Visibility keys off support-operator access or the active impersonation session:
     * `non-prod AND (support operator OR an active impersonation session)`. So an idle
     * operator sees the picker, and — crucially — an impersonated no-authority Persona
     * still sees the loud active bar (with its way back), even though it holds no
     * access of its own. A super-tier executive is not an operator, so the President
     * does not see the switcher — operating it is a maintainer power, not org authority.
     *
     * @return array{personas: list<array{key: string, label: string, personas: list<array{email: string, name: string, descriptor: string}>}>, active: array{as: array{name: string, descriptor: string}, operator: string}|null}|null
     */
    private function impersonation(Request $request): ?array
    {
        if (app()->environment('production')) {
            return null;
        }

        $member = $request->user();
        $operatorId = $request->session()->get(ImpersonationController::OPERATOR_KEY);
        $active = $operatorId !== null;

        if ($member === null || (! $member->isSupportOperator() && ! $active)) {
            return null;
        }

        // Labels read live state (PersonaDrift): a tester may have resigned the Chair since
        // the last reseed, and the picker should say so rather than still call him Chair.
        $descriptors = PersonaDrift::descriptors(PersonaCatalogue::all());

        return [
            'personas' => $this->personaGroups($descriptors),
            'active' => $active ? $this->activeImpersonation($member, $operatorId, $descriptors) : null,
        ];
    }

    /**
     * The Persona picker, grouped by function (Operator / Super-tier / Officers /
     * Stewards / Roles / Standings / Members / Negative) in catalogue order — the single source of truth,
     * so the list and the seeded data can never drift. Each row carries the realistic
     * name, the `{role · group}` descriptor, and the email the toolbar posts to start.
     *
     * @param  array<string, string>  $descriptors  each Persona's descriptor with any drift, by email
     * @return list<array{key: string, label: string, personas: list<array{email: string, name: string, descriptor: string}>}>
     */
    private function personaGroups(array $descriptors): array
    {
        return collect(PersonaCatalogue::all())
            ->groupBy(fn (Persona $persona) => $persona->group->value)
            ->map(fn (Collection $personas, string $key) => [
                'key' => $key,
                'label' => $personas->first()->group->label(),
                'personas' => $personas->map(fn (Persona $persona) => [
                    'email' => $persona->email,
                    'name' => $persona->name(),
                    'descriptor' => $descriptors[$persona->email] ?? $persona->descriptor,
                ])->values()->all(),
            ])
            ->values()
            ->all();
    }

    /**
     * The active-impersonation state: who is being impersonated (name + descriptor,
     * resolved from the catalogue by the current Member's email) and the operator to
     * return to. Drives the loud "⚠ IMPERSONATING {persona} · as {operator}" bar.
     *
     * @param  array<string, string>  $descriptors  each Persona's descriptor with any drift, by email
     * @return array{as: array{name: string, descriptor: string}, operator: string}
     */
    private function activeImpersonation(Member $member, int $operatorId, array $descriptors): array
    {
        $persona = collect(PersonaCatalogue::all())
            ->first(fn (Persona $candidate) => $candidate->email === $member->email);

        $operator = Member::find($operatorId);

        return [
            'as' => [
                'name' => $persona?->name() ?? "{$member->first_name} {$member->last_name}",
                'descriptor' => $persona ? ($descriptors[$persona->email] ?? $persona->descriptor) : '',
            ],
            'operator' => $operator ? "{$operator->first_name} {$operator->last_name}" : '',
        ];
    }

    /**
     * The Officer Tools zone (#212): the org-wide administration cluster, each item
     * gated by a real authority resolved server-side. "Officer Tools" denotes org-wide
     * administration and is deliberately distinct from a Group's officers (Chair /
     * Secretary / Treasurer). The cluster — heading included — is emitted only when at
     * least one item survives for this Member, so an ordinary Member never sees it.
     *
     * Members maps to an existing Gate ability (Records / member-admin stewardship), and
     * Reports to the org reports' viewOrgReports (#1150, ADR-0022 §4).
     * Communications (ADR-0043 §1) to an org-wide sender through `enter-communications`, and
     * only while the `communications` Feature flag is on for the Member (`flag`). Flash Messages
     * live inside Communications, so they have no row. Super-tier passes the abilities too via
     * the Gate::before short-circuit, so it sees them all.
     *
     * Site status closes the cluster (#1167, ADR-0027 §4): one row for the super-tier's site
     * checks, gated on `view-site-status`, which passes while any of its tabs is visible.
     *
     * @return array{labelKey: string, items: list<array{key: string, labelKey: string, href: string}>}|null
     */
    private function officer(Member $member): ?array
    {
        // Each item, in render order, with the Gate ability that gates it (`gate`) and, for a
        // flagged screen, its Feature flag (`flag`). Each `route` resolves per locale.
        $items = [
            ['key' => 'members', 'route' => 'officer.members', 'labelKey' => 'nav.officer.members', 'gate' => 'administer-members'],
            // Emergency information (#1208, ADR-0038 §4): Security's one officer page, and member
            // administration's view of what the desk sees. Flagged behind PeopleRecords.
            ['key' => 'emergency', 'route' => 'officer.members.emergency', 'labelKey' => 'nav.officer.emergency_information', 'gate' => 'viewEmergencyInformation', 'arguments' => [Member::class], 'flag' => PeopleRecords::class],
            // Applicants (#928, ADR-0038 §8): for the holder and any active Chair. Member
            // administration (and the super-tier) reach it as the Members item's seventh list, so
            // the item stays off their rail (`unless`).
            ['key' => 'applicants', 'route' => 'officer.members.list.applicants', 'labelKey' => 'nav.officer.applicants', 'gate' => 'viewAny', 'arguments' => [Applicant::class], 'unless' => 'administer-members'],
            ['key' => 'communications', 'route' => 'officer.communications', 'labelKey' => 'nav.officer.communications', 'gate' => 'enter-communications', 'flag' => Communications::class],
            // Reports (#1150): the org reports' audience (ADR-0022 §4). It opens Summary Committee Statistics.
            ['key' => 'reports', 'route' => 'officer.reports', 'labelKey' => 'nav.officer.reports', 'gate' => 'viewOrgReports', 'arguments' => [HoursRecord::class]],
            ['key' => 'settings', 'route' => 'officer.settings', 'labelKey' => 'nav.officer.dmv_settings', 'gate' => 'enter-dmv-settings'],
            // Site status (#1167): one row for the super-tier's site checks, open while any of its
            // tabs is (App\Support\SiteStatus). It opens on the Mail tab.
            ['key' => 'site-status', 'route' => 'officer.site-status', 'labelKey' => 'nav.officer.site_status', 'gate' => 'view-site-status'],
        ];

        $visible = collect($items)
            ->filter(fn (array $spec) => GatedEntry::visibleTo($member, $spec))
            ->reject(fn (array $spec) => isset($spec['unless']) && $member->can($spec['unless']))
            ->map(fn (array $spec) => $this->destination($spec))
            ->values();

        if ($visible->isEmpty()) {
            return null;
        }

        return [
            'labelKey' => 'nav.rail.officer',
            'items' => $visible->all(),
        ];
    }

    /**
     * The My Groups zone (ADR-0020 §B, §F): the Groups this Member belongs to with Full
     * or on-leave (LOA) standing, nested one level, led by the org's root DMV node. Departed
     * standings (Resigned, Deceased, and every other non-participating status) never
     * contribute. Returns null when nothing survives — no belonged Group and no DMV node —
     * so the whole section (heading included) is omitted from the prop.
     *
     * **Nesting (§F).** Each belonged Group whose parent the Member does *not* also belong to
     * heads a top-level row; a belonged Group whose parent *is* belonged nests beneath that
     * parent instead (so it appears once, not twice). Beneath each top-level Group the Member
     * sees the children it is entitled to: the Group's `Group`-visibility children (the Member
     * is a parent-member), its `Public` children, and any `Private` child it belongs to. This
     * is where ADR-0019's *"`Group` = shown to parent-Group members in the rail"* lands — the
     * own-Groups prune (#278) removes the parent from Other Groups, taking its whole subtree
     * with it, so those children surface here instead. `Public` children are re-homed here for
     * the same reason: pruned out of Other Groups along with their belonged parent, they would
     * otherwise be visible to every Member *except* the parent's own — the inversion the
     * partition (ADR-0020 §A) exists to prevent.
     *
     * **The DMV node (§B).** The root DMV Group leads My Groups for every active Member, with
     * membership derived from `Category` (the {@see Category::grantsDirectoryListing()} standing
     * the Directory already resolves), not a stored row. It is the sole leaf exception to
     * nesting — it does not explode into the org tree — and is absent from Other Groups (the
     * builder drops roots there).
     *
     * @return array{labelKey: string, items: list<array<string, mixed>>}|null
     */
    private function myGroups(Member $member): ?array
    {
        $member->loadMissing('memberships.group');

        $belonged = $member->memberships
            ->filter(fn (GroupMember $membership) => $membership->status->countsAsBelonging())
            ->map(fn (GroupMember $membership) => $membership->group)
            // The org root appears as a leaf via dmvNode(). Root membership is never stored
            // (ADR-0036 §9) — the seeder writes no root rows and the roster endpoint refuses
            // one — so this only guards the role-bearing fixture row a root Chair can hold.
            ->reject(fn (Group $group) => $group->slug === Group::ROOT_SLUG)
            // An inactive Group leaves the rail (ADR-0036 §2, PRD #836 story 41): archived, or
            // time-boxed and past its end. Unarchiving or new dates bring it back.
            ->reject(fn (Group $group) => ! $group->isActive())
            ->unique('id')
            ->values();

        $belongedIds = $belonged->pluck('id')->all();

        // The active children the nesting draws from, indexed by parent — one query, no N+1.
        $childrenByParent = Group::active()
            ->whereNotNull('parent_id')
            ->get()
            ->groupBy('parent_id');

        // Top level = belonged Groups whose parent is not itself belonged; the rest nest
        // beneath their belonged parent so each belonged Group appears exactly once.
        $topLevel = $belonged->reject(
            fn (Group $group) => in_array($group->parent_id, $belongedIds, true),
        );

        $items = $this->sortNodes($topLevel)
            ->map(fn (Group $group) => $this->myGroupNode($member, $group, $childrenByParent))
            ->all();

        if ($dmv = $this->dmvNode($member)) {
            array_unshift($items, $dmv);
        }

        if (empty($items)) {
            return null;
        }

        return [
            'labelKey' => 'nav.rail.my_groups',
            'items' => $items,
        ];
    }

    /**
     * A top-level My Groups row: the belonged Group with its one level of entitled children
     * (ADR-0020 §F). Entitlement is the *same* {@see pruneListingVisibility()} rule Other Groups
     * applies, reused verbatim rather than restated: `Public` children nest, `Group` children
     * nest (the Member is a parent-member — the row's Group is belonged by construction), and
     * a `Private` child nests only when the Member belongs to it. Super-tier sees them all.
     * Nesting stops at one level.
     *
     * @param  Collection<int, Collection<int, Group>>  $childrenByParent
     * @return array<string, mixed>
     */
    private function myGroupNode(Member $member, Group $group, Collection $childrenByParent): array
    {
        $node = $this->nodeAttributes($group);

        $children = $this->sortNodes(
            $this->pruneListingVisibility($member, $childrenByParent->get($group->id) ?? collect())
        )
            ->map(fn (Group $child) => $this->nodeAttributes($child))
            // Re-index after the filter: gaps in the keys would serialize `children` as a
            // JSON object, not an array, and the client rail expects an array.
            ->values()
            ->all();

        if (! empty($children)) {
            $node['children'] = $children;
        }

        return $node;
    }

    /**
     * The root DMV org node for My Groups (ADR-0020 §B), or null. Present for every Member whose
     * `Category` grants a Directory listing — active standing, derived from the Member, never a
     * membership row — provided the root Group exists. A leaf: it reaches the org-wide Directory
     * and meetings but never explodes into the org tree.
     *
     * @return array{groupId: string, name: string, href: string, logo: string|null}|null
     */
    private function dmvNode(Member $member): ?array
    {
        if (! $member->category->grantsDirectoryListing()) {
            return null;
        }

        $root = Group::active()->where('slug', Group::ROOT_SLUG)->first();

        return $root ? $this->nodeAttributes($root) : null;
    }

    /**
     * The Other Groups zone (ADR-0020 §C): the browse view of the org, reshaped into the
     * four organization-scope container peers — Governance & Operations, Programs, Special
     * Projects, Friends — each an expandable node that explodes one level to its
     * members-facing Groups. Visible to every signed-in Member and collapsed by default in
     * the client; returns null when no visible container survives, so the section is
     * omitted whole.
     *
     * The reshape (ADR-0020, reversing ADR-0018's "Option C") drops the org root node and
     * surfaces its children as the top-level peers: it neither folds Governance &
     * Operations into a "DMV" root nor promotes the programs to the top level. Depth is
     * flag-driven, never positional (§D): the builder emits the full pruned tree — a peer
     * bottoms out at one level only because its working groups are `listing_visibility=Group`
     * and already pruned for outsiders ({@see pruneListingVisibility()}); a deliberately
     * `Public` working group will surface under its parent.
     *
     * Sourced from {@see Group::scopeActive()} — archived and stale (lapsed-window) Groups
     * never appear — nested by parent_id at full depth, then pruned on `listing_visibility`
     * and finally on own-membership ({@see pruneOwnGroups()}) so My Groups and Other Groups
     * form a true partition (ADR-0020 §A, §E). The tree is loaded in one query and assembled
     * in PHP (no N+1).
     *
     * @return array{labelKey: string, items: list<array<string, mixed>>}|null
     */
    private function otherGroups(Member $member): ?array
    {
        $visible = $this->pruneListingVisibility($member, Group::active()->get());

        // Roots are identified from the listing-pruned set, BEFORE the own-Groups prune. The
        // root is dropped as a node regardless (only its children become the container peers),
        // but a Member with a stored root-DMV membership row would otherwise have the root
        // pruned out from under the traversal — orphaning every peer and hiding Other Groups
        // whole. Root-DMV membership is derived from `Category`, never stored (ADR-0020 §B,
        // ADR-0036 §9; myGroups() derives the DMV node the same way), so the only such row is
        // a role-bearing fixture row (a root Chair) — the builder still must not depend on the
        // root surviving the own-Groups prune. The prune still shapes the browsable subtree below.
        $roots = $visible->whereNull('parent_id');
        $browse = $this->pruneOwnGroups($member, $visible);
        $byParent = $browse->groupBy(fn (Group $group) => $group->parent_id);

        // The org root(s) are dropped; their children become the container peers.
        $items = $this->sortNodes($roots)
            ->flatMap(fn (Group $root) => $this->childrenOf($root, $byParent))
            ->map(fn (Group $peer) => $this->peerNode($peer, $byParent))
            ->all();

        if (empty($items)) {
            return null;
        }

        return [
            'labelKey' => 'nav.rail.other_groups',
            'items' => $items,
        ];
    }

    /**
     * Prune the active Group set on `listing_visibility` for the viewing Member (#271,
     * ADR-0019), composing beneath the active-tree prune — a Group already excluded
     * stays excluded. The rule, per node:
     *
     * - **Public** — kept for everyone (today's org-open behaviour);
     * - **Group** — kept only for members of the node's parent Group;
     * - **Private** — kept only for the node's own members.
     *
     * Super-tier sees everything, everywhere, so it short-circuits before any filter.
     * "Member of" resolves from current participation
     * ({@see MembershipStatus::countsAsBelonging()}) — the same standing rule My Groups
     * applies. Pruning the flat set before the tree is rebuilt from its roots drops any
     * visible node orphaned by a pruned ancestor, so a hidden branch takes its whole
     * subtree with it.
     *
     * @param  Collection<int, Group>  $active
     * @return Collection<int, Group>
     */
    private function pruneListingVisibility(Member $member, Collection $active): Collection
    {
        if ($member->isAllDmv()) {
            return $active;
        }

        $memberGroupIds = $this->participatingGroupIds($member);

        return $active->filter(fn (Group $group) => match ($group->listing_visibility) {
            ListingVisibility::Public => true,
            ListingVisibility::Group => in_array($group->parent_id, $memberGroupIds, true),
            ListingVisibility::Private => in_array($group->id, $memberGroupIds, true),
        })->values();
    }

    /**
     * The own-Groups prune (ADR-0020 §A, §E): with listing-visibility pruning done, drop
     * from the browse set every Group the Member belongs to, so My Groups and Other Groups
     * become a true partition — every visible Group lands in exactly one zone. Membership
     * resolves from current participation ({@see MembershipStatus::countsAsBelonging()}),
     * the same standing rule My Groups and {@see pruneListingVisibility()} apply.
     *
     * Removing a belonged Group from the flat set before the tree is rebuilt takes its whole
     * subtree out of Other Groups with it; ADR-0020 §F re-homes those children under the
     * parent in My Groups. Container peers carry no roster, so no membership ever names one —
     * they always survive. This prune applies to super-tier too: it is a PARTITION concern
     * (a belonged Group already sits in My Groups, so it must not also appear in Other Groups),
     * distinct from the visibility concern that {@see pruneListingVisibility()} short-circuits.
     * Super-tier oversight of Groups it does NOT belong to is unaffected — those all survive
     * the visibility prune and remain browsable; only its own belonged Groups move to My Groups.
     *
     * @param  Collection<int, Group>  $active
     * @return Collection<int, Group>
     */
    private function pruneOwnGroups(Member $member, Collection $active): Collection
    {
        $memberGroupIds = $this->participatingGroupIds($member);

        return $active
            ->reject(fn (Group $group) => in_array($group->id, $memberGroupIds, true))
            ->values();
    }

    /**
     * The ids of the Groups this Member currently participates in — any present standing
     * or LOA ({@see MembershipStatus::countsAsBelonging()}). The departed standings
     * (Inactive, Resigned, Deceased) contribute nothing, mirroring {@see myGroups()}.
     *
     * @return list<int>
     */
    private function participatingGroupIds(Member $member): array
    {
        $member->loadMissing('memberships');

        return $member->memberships
            ->filter(fn (GroupMember $membership) => $membership->status->countsAsBelonging())
            ->pluck('group_id')
            ->all();
    }

    /**
     * A container-peer rail node (ADR-0020 §C): one of the organization-scope containers
     * that head Other Groups. Its label is CHROME — a translation key ({@see peerLabelKey}),
     * not the Group name — because a peer is structural scaffolding, not a member content
     * Group; the Groups nested beneath it render their names verbatim as usual. It keeps
     * its logo key for the launcher and carries its visible children (which explode one
     * level via {@see railNode}).
     *
     * A {@see Kind::Container} peer is emitted WITHOUT an `href` (PRD #289): it has no page,
     * so it is a breadcrumb-only grouping — the rail renders it as a label + chevron, never a
     * link. A peer that is a real Group (Special Projects) keeps its localized href and
     * navigates normally. Container-ness is read from the stored `Kind`, never guessed from
     * a slug list.
     *
     * @param  Collection<int, Collection<int, Group>>  $byParent
     * @return array<string, mixed>
     */
    private function peerNode(Group $group, Collection $byParent): array
    {
        $node = [
            'labelKey' => $this->peerLabelKey($group),
            'logo' => $group->logo_key?->value,
        ];

        if ($group->kind !== Kind::Container) {
            $node['href'] = $this->groupHref($group);
        }

        if ($children = $this->builtChildren($group, $byParent)) {
            $node['children'] = $children;
        }

        return $node;
    }

    /**
     * The chrome label key for a container peer, derived from its slug so the keys stay
     * single-sourced with the seed: `governance-operations` → `nav.rail.peers.governance_operations`.
     */
    private function peerLabelKey(Group $group): string
    {
        return 'nav.rail.peers.'.str_replace('-', '_', $group->slug);
    }

    /**
     * Build a rail node for a Group and, recursively, its active subcommittees at full
     * depth. The `children` key is present only when the Group has visible children.
     *
     * @param  Collection<int, Collection<int, Group>>  $byParent
     * @return array<string, mixed>
     */
    private function railNode(Group $group, Collection $byParent): array
    {
        $node = $this->nodeAttributes($group);

        if ($children = $this->builtChildren($group, $byParent)) {
            $node['children'] = $children;
        }

        return $node;
    }

    /**
     * The built rail nodes for a Group's direct children, in display order.
     *
     * @param  Collection<int, Collection<int, Group>>  $byParent
     * @return list<array<string, mixed>>
     */
    private function builtChildren(Group $group, Collection $byParent): array
    {
        return $this->childrenOf($group, $byParent)
            ->map(fn (Group $child) => $this->railNode($child, $byParent))
            ->all();
    }

    /**
     * A Group's direct children, sorted into display order.
     *
     * @param  Collection<int, Collection<int, Group>>  $byParent
     * @return Collection<int, Group>
     */
    private function childrenOf(Group $group, Collection $byParent): Collection
    {
        return $this->sortNodes($byParent->get($group->id) ?? collect());
    }

    /**
     * Sibling order on the rail: the curated `display_order`, then name as a stable
     * tiebreak.
     *
     * @param  Collection<int, Group>  $groups
     * @return Collection<int, Group>
     */
    private function sortNodes(Collection $groups): Collection
    {
        return $groups->sortBy([
            ['display_order', 'asc'],
            ['name', 'asc'],
        ])->values();
    }

    /**
     * The shared, as-authored shape of one Group rail row: a stable slug id, the Group
     * name verbatim (content — never translated, ADR-0004), its locale-localized path,
     * and its logo key (identity, PRD #253). The logo rides on every rail row so the
     * launcher and rail can't disagree, but only the launcher grid reads it — a null
     * key resolves to the generic fallback mark client-side.
     *
     * @return array{groupId: string, name: string, href: string, logo: string|null}
     */
    private function nodeAttributes(Group $group): array
    {
        return [
            'groupId' => $group->slug,
            'name' => $group->name,
            'href' => $this->groupHref($group),
            'logo' => $group->logo_key?->value,
        ];
    }

    /**
     * The active locale's localized path for a Group's page (ADR-0008): `/groups/{slug}`
     * in English, its `/fr/groupes/{slug}` twin under French. Path-only, mirroring
     * {@see destination()}, so Inertia navigates client-side and the active-state match
     * against the current URL is exact.
     */
    private function groupHref(Group $group): string
    {
        return $this->localizedPath('routes.groups.show', ['group' => $group->slug]);
    }

    /**
     * Resolve one global destination to its shareable shape: a stable key, its chrome
     * label key (translated client-side via the i18n bridge), and the active locale's
     * localized path for the destination's route (ADR-0008). A spec's `within` route names,
     * pages the destination owns outside its own path, resolve the same way.
     *
     * @param  array{key: string, labelKey: string, route: string, within?: list<string>}  $spec
     * @return array{key: string, labelKey: string, href: string, within?: list<string>}
     */
    private function destination(array $spec): array
    {
        $destination = [
            'key' => $spec['key'],
            'labelKey' => $spec['labelKey'],
            'href' => $this->localizedPath("routes.{$spec['route']}"),
        ];

        if (isset($spec['within'])) {
            $destination['within'] = array_map(fn (string $route): string => $this->localizedPath("routes.{$route}"), $spec['within']);
        }

        return $destination;
    }

    /**
     * The active locale's localized path for a route lang key (ADR-0008), host stripped
     * so Inertia navigates client-side and the active-state match against the (path-only)
     * current URL is exact.
     *
     * @param  array<string, string>  $params
     */
    private function localizedPath(string $routeKey, array $params = []): string
    {
        $url = LaravelLocalization::getURLFromRouteNameTranslated(app()->getLocale(), $routeKey, $params);

        return parse_url($url, PHP_URL_PATH) ?: $url;
    }

    /**
     * Whether a global destination is visible to the current member. A destination
     * may declare a `gate` ability; it is shown only when the member passes — the
     * gating resolves server-side, never from client-supplied flags. Destinations
     * with no `gate` are always shown.
     *
     * A tier None Member sees only the destinations their page gate opens (#1176).
     *
     * @param  array{route: string, gate?: string}  $spec
     */
    private function destinationVisible(Request $request, array $spec): bool
    {
        $member = $request->user();

        if ($member !== null && ! NoneTierPages::lets($member, $spec['route'])) {
            return false;
        }

        return ! isset($spec['gate']) || (bool) $member?->can($spec['gate']);
    }

    /**
     * Resolve the top-bar language switcher: the active locale and one option per
     * supported locale, each carrying the current page's twin URL in that locale.
     *
     * A locale's url is null when the current page has no registered twin in it —
     * the active locale (no self-link needed) and any locale outside the page's
     * localized route group (design-system and the other unlocalized pages). The component renders
     * those disabled so we never offer a link that 404s (ADR-0008 / #110).
     *
     * @return array{current: string, options: list<array{code: string, label: string, url: string|null}>}
     */
    private function localeSwitcher(Request $request): array
    {
        $current = app()->getLocale();
        $routeName = $request->route()?->getName();

        $options = collect(LaravelLocalization::getSupportedLocales())
            ->map(fn (array $props, string $code) => [
                'code' => $code,
                'label' => $this->localeLabel($code, $props),
                'url' => $code === $current ? null : $this->twinUrl($request, $routeName, $code),
            ])
            ->values()
            ->all();

        return ['current' => $current, 'options' => $options];
    }

    /**
     * The current page's twin URL in the given locale, or null when no twin is
     * registered (the route has no segment translation for that locale).
     */
    private function twinUrl(Request $request, ?string $routeName, string $locale): ?string
    {
        if ($routeName === null || ! Lang::has("routes.{$routeName}", $locale)) {
            return null;
        }

        // Build via route name + params rather than the raw URL string.
        // getLocalizedURL(url) must reverse-match the path to a route before
        // applying the segment table — a step that fails FR→EN on the dynamic
        // group route and leaves /groupes untranslated (#121, ADR-0008).
        $url = LaravelLocalization::getURLFromRouteNameTranslated(
            $locale,
            "routes.{$routeName}",
            $request->route()->parameters(),
        );

        // The Reset password page carries the email in its query string; its twin keeps it, or
        // the form in the other language would open with no email (#1284).
        if ($url !== false && in_array($routeName, self::TWIN_KEEPS_QUERY, true) && $request->getQueryString() !== null) {
            $url .= '?'.$request->getQueryString();
        }

        return $url ?: null;
    }

    /**
     * The switcher label for a locale — its autonym (the language named in itself:
     * English, Français), falling back to the configured native name.
     *
     * @param  array{native?: string}  $props
     */
    private function localeLabel(string $code, array $props): string
    {
        return [
            'en' => 'English',
            'fr' => 'Français',
        ][$code] ?? Str::ucfirst($props['native'] ?? $code);
    }
}
