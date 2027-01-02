// @phosphor-icons/vue ships no shared icon type — every icon is the same Vue
// component shape, so we alias one representative export as the icon type. The
// type-level import query keeps this purely a type (no runtime icon import).
export type PhosphorIcon = (typeof import('@phosphor-icons/vue'))['PhSquaresFour'];

export interface Auth {
    user: User;
    /**
     * Coarse, app-wide capability map for chrome/nav (ADR-0017). UI hints only —
     * the server enforces every action; a `false` here hides a control, it is
     * never the security boundary. Fine-grained per-resource `can` props are
     * passed per page.
     */
    can: {
        administerMembers: boolean;
    };
}

/**
 * A fixed global top-bar destination (#194). Server-shared: a stable `key`, a chrome
 * `labelKey` resolved client-side, and an `href` already localized to the active
 * locale (ADR-0008) — so it is used verbatim, never re-localized on the client.
 */
export interface ChromeDestination {
    key: string;
    labelKey: string;
    href: string;
    /** Pages this destination owns outside its own path; the top bar lights it there too. */
    within?: string[];
}

/**
 * The top-bar Help menu (ADR-0025 amendment, #675). Always a menu, even with one item:
 * Help for this page (`key: 'page'`, only when a published article maps the route),
 * then Help centre (`key: 'centre'`). Outside production, Send feedback (`key:
 * 'feedback-send'`, opens the dialog, which posts to its href) and See all feedback
 * (`key: 'feedback-list'`) close the menu (#676). Item hrefs arrive localized, like the
 * destinations.
 */
export interface HelpMenu {
    labelKey: string;
    items: ChromeDestination[];
}

/**
 * One Group row on the server-built grouping rail (PRD #209): an as-authored `name`
 * (content — rendered verbatim in both locales, never translated; ADR-0004), a stable
 * slug `groupId`, an `href` already localized server-side (ADR-0008), and any nested
 * subcommittees at full depth. The wire carries no icon — the client supplies the
 * interim placeholder.
 */
export interface RailGroupNode {
    groupId: string;
    name: string;
    href: string;
    children?: RailGroupNode[];
}

/**
 * A container-peer row heading the Other Groups zone (ADR-0020 §C): one of the four
 * organization-scope containers. Unlike a {@link RailGroupNode}, its label is CHROME —
 * a `labelKey` resolved client-side, not a verbatim Group name — because a peer is
 * structural scaffolding, not a member content Group. It keeps a server-localized
 * `href`, an optional `logo` (for the launcher), and its visible child Groups.
 */
export interface RailPeerNode {
    labelKey: string;
    href: string;
    logo?: string | null;
    children?: RailGroupNode[];
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

// One Site status tab the viewer may open (#1167): the `siteStatusTabs` prop every Site status
// page receives from App\Support\SiteStatus, in tab order, hrefs already localized.
export interface SiteStatusTab {
    href: string;
    labelKey: string;
}

// The Help topics list beside a Help article (#619): one published section, its
// overview row (null when none is published), and its task articles grouped by
// Required role. Titles and hrefs are resolved at the request locale on the server.
export interface HelpTopicLink {
    title: string;
    href: string;
    current: boolean;
}

export interface HelpTopic {
    key: string;
    label: string;
    current: boolean;
    overview: HelpTopicLink | null;
    groups: {
        requires: string[];
        articles: (HelpTopicLink & { slug: string })[];
    }[];
}

export interface NavItem {
    title: string;
    href: string;
    icon?: PhosphorIcon;
    isActive?: boolean;
}

export interface SharedData {
    name: string;
    quote: { message: string; author: string };
    auth: Auth;
    /** Active locale, resolved server-side from the URL (ADR-0008). */
    locale: string;
    /**
     * The organization's wall-clock timezone (an IANA name, e.g. `America/Toronto`).
     * Datetimes arrive as UTC instants and are formatted in *this* zone, never the
     * browser's, so a meeting reads at the same o'clock for every viewer.
     */
    timezone: string;
    /**
     * The deployed version (#673): the short commit id and the deploy instant (UTC).
     * Null in local development, where the footer shows "dev".
     */
    appVersion: { version: string; deployedAt: string } | null;
    /**
     * Per-locale URI-segment translation table (non-default locales only), used by
     * `useLocalizedHref` to keep English-canonical nav hrefs in the active locale
     * (ADR-0008). Keyed locale → { englishSegment: localisedSegment }.
     */
    routeSegments: Record<string, Record<string, string>>;
    /**
     * Top-bar language switcher: the active locale plus one option per supported
     * locale. Each option's `url` is the current page's twin in that locale, or
     * null when there is no twin (the active locale, or a page with no twin) —
     * those render disabled (ADR-0008 / #110).
     */
    localeSwitcher: {
        current: string;
        options: Array<{ code: string; label: string; url: string | null }>;
    };
    /**
     * Fixed global top-bar navigation (#194, ADR-0013 amendment): the cross-domain
     * destinations rendered identically on every page, distinct from a Group's
     * section set and the rail. `href` is localized server-side to the active locale
     * (ADR-0008); `labelKey` is resolved client-side via the i18n bridge. `help` is
     * the right-cluster Help menu.
     */
    chromeNav: {
        destinations: ChromeDestination[];
        help: HelpMenu;
    };
    /**
     * The grouping rail (PRD #209), built and pruned server-side per signed-in
     * Member. The wire format carries plain Group rows (no icon — the client supplies
     * the interim placeholder); hrefs are localized server-side (ADR-0008), so the
     * client renders them verbatim. Zones absent from a Member's rail are omitted. My
     * Groups is flat; Other Groups carries the four organization-scope container peers
     * (ADR-0020 §C), each exploding one level to its visible Groups. Officer Tools (#212)
     * is the org-wide administration cluster: each item per-item gated by a real authority
     * server-side, the cluster omitted whole when none survive. Its labels are i18n keys
     * resolved client-side; its icons are fixed client config keyed by item `key`.
     */
    rail: {
        myGroups?: {
            labelKey: string;
            items: RailGroupNode[];
        };
        otherGroups?: {
            labelKey: string;
            items: RailPeerNode[];
        };
        officer?: {
            labelKey: string;
            items: Array<{ key: string; labelKey: string; href: string }>;
        };
    };
    /** The account menu's Renew link (#939, ADR-0038 §9): null unless the Member must act on the
     *  Renewal; else why, and the link text's translation key. */
    renewal: { eligibility: 'renew' | 'provisional_to_active' | 'loa'; labelKey: string } | null;
    /** Dev/QA role-switcher prop (ADR-0009). Null in production and for ordinary Members.
     *  Persona catalogue, grouping, and authority checks are entirely server-computed. */
    impersonation: {
        personas: Array<{
            key: string;
            label: string;
            personas: Array<{ email: string; name: string; descriptor: string }>;
        }>;
        active: { as: { name: string; descriptor: string }; operator: string } | null;
    } | null;
    /** Persisted sidebar open state, seeded from the `sidebar:state` cookie. */
    sidebarOpen: boolean;
    /** Feedback follows with the account's email (Beta, #861): the forms ask for no email. */
    feedbackUsesAccountIdentity: boolean;
    /** Names of the Feature flags on for the signed-in Member (ADR-0042 §10); empty for a guest. A hint only. */
    flags: string[];
    /** The Beta mail switch is on: composer and Invitation email is written but never sent, and no Notice is queued (ADR-0043 §7, #1281). */
    composerEmailHeld: boolean;
    /** PostHog analytics (ADR-0045): null with no PostHog key or during a support session, else the key, host, this page's route name and the signed-in Member (null for a guest). */
    analytics: import('@/lib/analytics').AnalyticsProp | null;
    /** The Beta banner (ADR-0035 §6): null with the Beta mail switch off or once the Member closes it, else the Beta FAQ's link in this page's language. */
    betaBanner: { faqHref: string } | null;
    /** The Flash Message pop-up (ADR-0043 §5): the Member's live, unhidden messages on the first page of a visit, else empty. */
    flashMessages: Array<{ id: number; to: string; from: string; body: string }>;
    /**
     * Flashed one-shot output that survives a redirect (#362 / #363, PRD #352). A bulk
     * Shift or Sign-up run is N single writes plus a report; the controller flashes it and
     * this prop carries it into the next page's props so the Scheduler reads it as output,
     * not an error. Each report is null when no run flashed it (the common case).
     */
    flash: {
        shiftsBulk: BulkReport | null;
        assignmentsBulk: BulkReport | null;
        // The address a Tester just followed a Feedback item with (#857), shown once.
        feedbackFollowing: string | null;
        // The month just submitted on the Hours tab, and whether the entry changed anything (#435).
        hoursEntry: { year_month: string; recorded: boolean } | null;
    };
    ziggy: {
        location: string;
        url: string;
        port: null | number;
        defaults: Record<string, unknown>;
        routes: Record<string, string>;
    };
    [key: string]: unknown;
}

export interface User {
    id: number;
    first_name: string;
    last_name: string;
    email: string;
    // Self-service contact record (#232) — all optional. Shared on the signed-in
    // member (auth.user), so present for self-editing on Settings → Profile.
    phone: string | null;
    alternate_phone: string | null;
    business_phone: string | null;
    address_street: string | null;
    address_city: string | null;
    address_province: string | null;
    address_postal_code: string | null;
    address_country: string | null;
    // Public URL of the uploaded profile photo (#233), or null when none is set.
    // Appended server-side (Member::photoUrl) so the avatar renders from a ready URL.
    photo_url: string | null;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
}

export type BreadcrumbItemType = BreadcrumbItem;

export interface RosterMember {
    id: number;
    first_name: string;
    last_name: string;
    photo: string | null;
    // DMV-wide standing (the Member's Category), from MemberResource; separate from
    // `group_standing`. A roster manager sees it marked when not Active (#877).
    standing: string;
    group_roles: string[];
    group_standing: string;
    // Free-text Position in this Group (#1004), shown beside the roles.
    position: string | null;
    email?: string;
    phone?: string | null;
    // Officer roster CRUD targeting (#192) — the membership id, its leave window, and
    // whether it may be hard-removed (no dependent records). Inert for a non-officer, and
    // null on the root DMV Group, whose roster is the Directory with no rows to target.
    membership_id: number | null;
    loa_start: string | null;
    loa_end: string | null;
    can_hard_remove: boolean;
    // Donations (#1212, ADR-0038 §16), present only for a viewer who keeps the Group's Donations:
    // the newest date for the Last donation column and the list, newest first, for the dialog.
    last_donation?: string | null;
    donations?: RosterDonation[];
    // The Edit donor dialog's fields (#1210), or null when the viewer may not edit this Donor.
    donor_fields: DonorFields | null;
    // The Edit donor fields shown read-only: email and membership number once the Donor has signed in.
    donor_locked?: (keyof DonorFields)[];
    // Remove a Donor's case for the confirmation (#1211): the person goes too, only the membership
    // goes, or null when the row's hard-remove is no Remove a Donor.
    donor_removal?: 'person' | 'membership' | null;
}

export interface RosterDonation {
    id: number;
    date: string;
    amount: string | null;
}

// A Donor's identity fields, as Add donor sets them and Edit donor changes them (#1210).
export interface DonorFields {
    first_name: string;
    last_name: string;
    email: string | null;
    phone: string | null;
    alternate_phone: string | null;
    business_phone: string | null;
    membership_number: string | null;
}

// The same fields as a form holds them: blank, never null (the server stores blank as null).
export type DonorForm = Record<keyof DonorFields, string>;

// One person the Add donor search found (#1210); `on_roster` flags someone already in the Group.
export interface DonorMatch {
    id: number;
    first_name: string;
    last_name: string;
    on_roster: boolean;
}

// The Roster tab's officer-CRUD scaffolding (#192) — withheld (empty) from a
// non-officer. Candidates are the add-member search source (id + name only).
export interface RosterCandidate {
    id: number;
    first_name: string;
    last_name: string;
}

export interface RosterMeta {
    candidates: RosterCandidate[];
    assignableRoles: string[];
    showingPast: boolean;
}

export interface MeetingLink {
    kind: string;
    url: string;
}

/**
 * A meeting Participant entry (ADR-0044 §2): a whole Group, a Group's Executive (labelled
 * "Group name · Executive") or one Member. `id` is the Group's id, or the Member's for `member`.
 */
export interface MeetingParticipant {
    type: 'group' | 'executive' | 'member';
    id: number;
    label: string;
}

/**
 * One meeting file (#1195, ADR-0044 §4): the agenda, the minutes or a named report. `filename` is
 * null for a report imported as a web address. Opening goes through `href` (policy-checked).
 */
export interface MeetingFile {
    id: number;
    kind: 'agenda' | 'minutes' | 'report';
    name: string | null;
    filename: string | null;
    href: string;
    /** A report that is a web address: `href` checks access, then redirects out of the app. */
    is_link: boolean;
}

export interface Meeting {
    id: number;
    title: string;
    /** A UTC instant; format it in `SharedData['timezone']`, never the browser's. */
    held_at: string;
    /** Which block this meeting heads under — resolved server-side against one clock. */
    is_upcoming: boolean;
    location: string | null;
    is_published: boolean;
    // The papers. Behind the `meetings` flag (ADR-0044 §3) they are absent unless `can.viewFiles`.
    description?: string | null;
    video_url?: string | null;
    links?: MeetingLink[];
    /** Behind the `meetings` flag, with the papers: the meeting's files (#1195). */
    files?: MeetingFile[];
    /** Behind the `meetings` flag: the owning Group. */
    group?: { name: string; slug: string };
    /** Behind the `meetings` flag: the Participant entries, sent to managers only. */
    participants?: MeetingParticipant[];
    // UI hints from the MeetingPolicy — drive the per-meeting officer affordances;
    // the server enforces every mutation regardless (#193). The last three ride behind the
    // `meetings` flag (#1193).
    can: { update: boolean; delete: boolean; publish?: boolean; unpublish?: boolean; copy?: boolean; viewFiles?: boolean };
}

// The Group Documents tab payload (#712, ADR-0030). One row of the Document library: a
// Document the viewer may read. `title` and `filename` are content, shown as written.
export interface LibraryDocument {
    id: number;
    /** A stored file, or a link to a web address (#716). */
    kind: 'file' | 'link';
    /** The Folder it sits in, or null at the library root (#714). */
    folderId: number | null;
    /** Its Document category in that Folder, or null for Other (#724). */
    categoryId: number | null;
    /** A link's web address, for a manager's edit form and the viewer's link card (#781); null for a file. Opening goes through `href`. */
    url: string | null;
    title: string | null;
    /** Content, shown as written (#713). */
    description: string | null;
    filename: string | null;
    /** Lower-case extension of the original filename, or null. */
    extension: string | null;
    /** The stored file's MIME type, for its file-type icon (#777); null for a link. */
    mimeType: string | null;
    sizeBytes: number | null;
    /** A UTC instant. */
    updatedAt: string;
    /** The uploader's name, sent to managers only. */
    uploader: string | null;
    /** When the uploader put it up, a UTC instant; sent to managers only (story 51). */
    uploadedAt: string | null;
    /** The gated download URL, localized. An image loads inline from it (#779). */
    href: string;
    /** The same route as an attachment, for the image viewer's Download button (#779); null for a link. */
    downloadHref: string | null;
}

// A Folder of the Document library (#714, ADR-0030 §3). `name` is content, shown as written.
export interface LibraryFolder {
    id: number;
    name: string;
    /** The Folder's page, localized. */
    href: string;
    /** Its Document category in its parent Folder, or null for Other (#724). */
    categoryId: number | null;
    /** Who reads it: its top-level Folder's setting (#715, ADR-0030 §5). */
    visibility: FolderVisibility;
}

/** `group`: members of the owning Group; `members`: every signed-in Member (ADR-0030 §5). */
export type FolderVisibility = 'group' | 'members';

// One move destination, sent to managers only (#714): every Folder of the Group in tree order.
export interface FolderDestination {
    id: number;
    parentId: number | null;
    /** 1 for a top-level Folder. */
    depth: number;
    /** Folder names from the top level down to this one. */
    path: string[];
    /** Its Document categories, sorted by name: a move into it picks one (#728). */
    categories: LibraryCategory[];
}

// A Document category (#724, ADR-0030 §4): a heading in one Folder's (or the root's) list.
// `name` is content, shown as written.
export interface LibraryCategory {
    id: number;
    name: string;
}

// One section of the open Folder (#724): a Document category's items, or Other (`category`
// null). Folders then Documents, each sorted by name.
export interface LibrarySection {
    category: LibraryCategory | null;
    folders: LibraryFolder[];
    documents: LibraryDocument[];
    folderCount: number;
    documentCount: number;
}

export interface GroupLibrary {
    /** The open Folder, or null at the library root (#714). */
    folder: LibraryFolder | null;
    /** The Folders above the open one, top-level first (#714). */
    breadcrumb: LibraryFolder[];
    /** The open Folder's own Document categories, sorted by name (#724). */
    categories: LibraryCategory[];
    /**
     * The active Category filter (#725): the `?category=` id as asked, or null for all. It may
     * name no entry of `categories` (another Folder's, or hidden), and then `sections` is empty.
     */
    category: number | null;
    /** The open Folder's child Folders and Documents, one section per Document category, then Other (#724). */
    sections: LibrarySection[];
    /** The open Folder's readable child Folders and Documents, across every section, for its header (#726). */
    folderCount: number;
    documentCount: number;
    /** Every Folder as a move destination; managers only (#714). */
    destinations: FolderDestination[];
    /** The library root's Document categories, for a move to the top level; managers only (#728). */
    rootCategories: LibraryCategory[];
    /** How deep Folders may go (DocumentFolder::MAX_DEPTH). */
    maxDepth: number;
}

// The Group Hours tab payload (#408, ADR-0022 §2). The viewer's own records for this
// Group and the two-month entry state — never another Member's hours (§4).
export interface HoursRecordRow {
    /** The YYYYMM bucket — the form value and the row key. */
    year_month: string;
    /** The first of the month as an ISO date, for formatting a localized month name. */
    month: string;
    scheduled_hours: number;
    extra_hours: number;
    total_hours: number;
    /** Visitors served outside a shift (ADR-0023 §6). Outside `total_hours`. */
    extra_interactions: number;
    /** A UTC instant; format it in `SharedData['timezone']`. Null before first write. */
    updated_at: string | null;
}

export interface HoursMonth {
    /** The YYYYMM bucket entry writes against. */
    year_month: string;
    /** The first of the month as an ISO date, for the localized month label. */
    month: string;
    /** The extra hours already on file for this month — the additive base. */
    extra_hours: number;
    /** The extra interactions already on file — the additive base for the visitor count. */
    extra_interactions: number;
    /** When the month's row was last touched; null when nothing is recorded yet. */
    updated_at: string | null;
}

export interface GroupHours {
    records: HoursRecordRow[];
    months: HoursMonth[];
}

// One Member's hours matrix (#409, #1149, ADR-0022 §8) — My Hours for the viewer, the Member
// record for the Member on file: their hours across every Group they have hours in, broken out by
// month across a fiscal year.
// The `scheduled`/`extra`/`total` split holds on every cell and on the year-to-date total.
export interface MemberHoursTotals {
    scheduled_hours: number;
    extra_hours: number;
    total_hours: number;
}

// One month cell in a Group's twelve-month row. `scheduled_hours` reads zero until
// recalculation ships — honest, not broken (ADR-0022 §8).
export interface MemberHoursCell extends MemberHoursTotals {
    /** The YYYYMM bucket — the row key. */
    year_month: string;
}

export interface MemberHoursGroupRow {
    id: number;
    /** The Group name, as-authored content — never a translation key. */
    name: string;
    /** Twelve cells in April-to-March order, aligned to the page's `months`. */
    months: MemberHoursCell[];
    /** The sum of the twelve months — the renewal-question figure. */
    ytd: MemberHoursTotals;
}

// A fiscal-year month column header. `month` is a first-of-month ISO date, formatted in
// UTC into a localized month name so it never slides a day into the month before.
export interface MemberHoursMonthColumn {
    year_month: string;
    month: string;
}

export interface MemberHours {
    /** The fiscal year in view, named for the year it ends in (ADR-0022 §8). */
    fiscalYear: number;
    /** The fiscal years the Member may pick, newest first. */
    fiscalYears: number[];
    months: MemberHoursMonthColumn[];
    groups: MemberHoursGroupRow[];
}

// My Hours' own Donations (#1213, ADR-0038 §16): one entry per Group that takes donors where the
// Member has any, Donations newest first. Absent while PeopleRecords is off.
export interface OwnDonationsGroup {
    id: number;
    name: string;
    donations: { date: string; amount: string | null }[];
}

// The Group identity every Group hours report carries. `has_bookings` adds the Tour Summary and
// Tour Detail links to the report nav (#800).
export interface HoursReportGroup {
    id: number;
    name: string;
    slug: string;
    has_bookings: boolean;
}

// The Group fiscal-year report payload (#411, ADR-0022 §5). A Member × twelve-month matrix
// with a year-to-date column, plus the Group's own hours next to its hours including every
// descendant. Reports are officer-only (§4), so this payload never reaches an ordinary peer.
export interface GroupHoursReportMember {
    id: number;
    /** The Member's name, as-authored — never a translation key. */
    name: string;
    /** Twelve cells in April-to-March order, aligned to the page's `months`. */
    months: MemberHoursCell[];
    ytd: MemberHoursTotals;
}

// One of the two side-by-side rollups: the Group's own hours, or its hours including every
// descendant. Twelve total-hour buckets aligned to `months`, and their sum.
export interface GroupHoursReportRollup {
    months: number[];
    ytd: number;
}

export interface GroupHoursReport {
    group: HoursReportGroup;
    /** The fiscal year in view, named for the year it ends in (ADR-0022 §8). */
    fiscalYear: number;
    /** The fiscal years the viewer may pick, newest first. */
    fiscalYears: number[];
    months: MemberHoursMonthColumn[];
    members: GroupHoursReportMember[];
    totals: { own: GroupHoursReportRollup; subtree: GroupHoursReportRollup };
}

// The month picker payload (#412, ADR-0022 §8). One month's entries across the whole Group,
// a row per Member — what a Statistician opens to find which month moved. Officer-only (§4).
export interface GroupHoursMonthRow extends MemberHoursTotals {
    id: number;
    /** The Member's name, as-authored — never a translation key. */
    name: string;
}

export interface GroupHoursMonth {
    group: HoursReportGroup;
    /** The month in view — a YYYYMM bucket and its first-of-month ISO date. */
    month: MemberHoursMonthColumn;
    /** The months the Group has records in plus the current one, newest first. */
    months: MemberHoursMonthColumn[];
    members: GroupHoursMonthRow[];
}

// Tour Summary and Tour Detail (#800, ADR-0032 §12). Tours count docent-tours (one per Sign-up);
// Earned is a two-decimal string (the correction wins). Officer-only, behind viewReports.
export interface TourFigures {
    tours: number;
    visitors: number;
    earned: string;
}

export interface TourReportRow extends TourFigures {
    id: number;
    /** The booking type's or Tour's name, as-authored. */
    name: string;
}

export interface TourReportDetailType {
    id: number;
    name: string;
    tours: TourReportRow[];
    total: TourFigures;
}

export interface TourReport {
    group: HoursReportGroup;
    /** A month (`year_month` set) or a fiscal year to date. */
    period: { kind: 'month' | 'year'; fiscal_year: number; year_month: string | null; month: string | null };
    /** The months the Group has Bookings in plus the current one, newest first. */
    months: MemberHoursMonthColumn[];
    fiscalYears: number[];
    types: TourReportRow[];
    detail: TourReportDetailType[];
    group_tours: TourFigures;
    scheduled: { tours: number; visitors: number };
    exhibition_revenue: string;
    grand_total: TourFigures;
    /** The month's entered figure (null when none) and whether the viewer may enter it. */
    exhibition: { can_enter: boolean; amount: string | null };
}

// Member History payload (#412, ADR-0022 §8). One Member's hours in this Group over time —
// the only place one Member's record is legible to an officer. Officer-only (§4).
export interface GroupHoursMemberRow extends MemberHoursTotals {
    /** The YYYYMM bucket. */
    year_month: string;
    /** The first-of-month ISO date, for a localized month name. */
    month: string;
}

export interface GroupHoursMemberHistory {
    group: HoursReportGroup;
    /** The Members with hours in this Group, for the picker dropdown. */
    members: { id: number; name: string }[];
    /** The Member in view, or null when none is picked yet. */
    member: { id: number; name: string } | null;
    /** The picked Member's records over time, newest month first. */
    rows: GroupHoursMemberRow[];
}

// The two Member × twelve-month summaries (#412, ADR-0022 §8), kept apart: Member Extra Hours
// (rows carrying no Meeting) and Member Meeting Hours (rows carrying one). Each cell is a
// single hours figure — what people told us they did, or what they showed up to. Officer-only.
export interface GroupHoursSummaryCell {
    /** The YYYYMM bucket — the cell key. */
    year_month: string;
    hours: number;
}

export interface GroupHoursSummaryRow {
    id: number;
    /** The Member's name, as-authored — never a translation key. */
    name: string;
    /** Twelve cells in April-to-March order, aligned to the page's `months`. */
    months: GroupHoursSummaryCell[];
    ytd: number;
}

export interface GroupHoursSummary {
    group: HoursReportGroup;
    /** The fiscal year in view, named for the year it ends in (ADR-0022 §8). */
    fiscalYear: number;
    /** The fiscal years the viewer may pick, newest first. */
    fiscalYears: number[];
    months: MemberHoursMonthColumn[];
    members: GroupHoursSummaryRow[];
}

// The six DMV-wide fiscal-year reports (#413, ADR-0022 §8) — org-wide, gated to the DMV
// officers, Records, or super-tier. Group and Member names render as-authored; chrome is
// translated. Each report is its own addressable page so the CSV export (#414) can be a sibling.

// Summary Committee Statistics — scheduled hours by committee, then org-wide rows.
export interface DmvScheduledRow {
    id: number;
    /** The committee name, as-authored content — never a translation key. */
    name: string;
    /** Twelve scheduled-hours buckets in April-to-March order, aligned to `months`. */
    months: number[];
    ytd: number;
}

// One org-wide row (meeting hours, extra hours, or the grand total): twelve buckets and a sum.
export interface DmvOrgRow {
    months: number[];
    ytd: number;
}

export interface DmvCommitteeSummary {
    fiscalYear: number;
    fiscalYears: number[];
    months: MemberHoursMonthColumn[];
    /** Committees that run scheduling, each with their subtree scheduled hours. */
    scheduled: DmvScheduledRow[];
    orgRows: { meetings: DmvOrgRow; extra: DmvOrgRow; total: DmvOrgRow };
}

// Detailed Committee Statistics — each committee broken into shifts, meetings, extra, and the
// fourth grain, visitor interactions (#452, ADR-0023 §6). Interactions sit beside the hours and
// stay outside `total`, which is hours alone.
export interface DmvDetailedCell {
    year_month: string;
    shifts: number;
    meetings: number;
    extra: number;
    total: number;
    interactions: number;
}

export interface DmvDetailedYtd {
    shifts: number;
    meetings: number;
    extra: number;
    total: number;
    interactions: number;
}

export interface DmvCommitteeRow {
    id: number;
    /** The committee name, as-authored — never a translation key. */
    name: string;
    has_scheduling: boolean;
    months: DmvDetailedCell[];
    ytd: DmvDetailedYtd;
}

export interface DmvCommitteeDetailed {
    fiscalYear: number;
    fiscalYears: number[];
    months: MemberHoursMonthColumn[];
    committees: DmvCommitteeRow[];
    /** The DMV total row — the root's whole subtree, so the org total is complete. */
    org: DmvCommitteeRow;
}

// Active Members Ranked Hours — active and provisional Members by total, most first.
export interface DmvRankedRow {
    id: number;
    /** The Member name, as-authored — never a translation key. */
    name: string;
    scheduled_hours: number;
    extra_hours: number;
    total_hours: number;
}

export interface DmvRankedHours {
    fiscalYear: number;
    fiscalYears: number[];
    ranked: DmvRankedRow[];
    /** Active/provisional Members with no hours rows at all this fiscal year. */
    noHours: { id: number; name: string }[];
}

// The three zero-hours reports, one shared page — the variant names which list it is.
export interface DmvZeroHours {
    variant: 'hours' | 'shift' | 'extra';
    fiscalYear: number;
    fiscalYears: number[];
    members: { id: number; name: string }[];
}

// Wayfinders activity (#1152) — for one month, each Member beside each Visitor Wayfinders
// Schedule they held a Sign-up on. `value` is the `?month=YYYY-MM` query value; `month` is the
// first-of-month ISO date the page spells. Names render as-authored.
export interface DmvWayfindersMonth {
    value: string;
    month: string;
}

export interface DmvWayfindersActivity {
    month: DmvWayfindersMonth;
    months: DmvWayfindersMonth[];
    rows: { member: string; schedule: string }[];
}

// Summary Visitor Interactions (#451, ADR-0023 §6) — the department's headline visitor number,
// Groups × twelve months over a fiscal year. Unlike the six reports above it is open to any
// signed-in Member; `canViewOrgReports` tells the page whether the viewer may also reach the
// officer report nav. Group names render as-authored; chrome is translated.
export interface DmvVisitorInteractionCell {
    /** The YYYYMM bucket — the cell key. */
    year_month: string;
    /** Sign-up counts plus extra interactions, rolled up over the Group's whole subtree. */
    interactions: number;
}

export interface DmvVisitorInteractionRow {
    id: number;
    /** The Group name, as-authored content — never a translation key. */
    name: string;
    /** Whether this Group's figures are knowingly incomplete, pending a booking audience. */
    incomplete: boolean;
    /** Twelve cells in April-to-March order, aligned to `months`. */
    months: DmvVisitorInteractionCell[];
    ytd: number;
}

export interface DmvVisitorSummary {
    fiscalYear: number;
    fiscalYears: number[];
    months: MemberHoursMonthColumn[];
    groups: DmvVisitorInteractionRow[];
    /** The DMV root's figure over the whole tree (#1254); null when no Group has figures. */
    total: DmvVisitorInteractionRow | null;
    /** Whether the viewer may reach the officer-gated org report nav (they are a DMV officer). */
    canViewOrgReports: boolean;
}

// A Schedule row in the Scheduling tab's list (#353, ADR-0021 §1). A date-only range.
export interface ScheduleListItem {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
    state: string;
    // A month's group-tour Schedule (#795, ADR-0032 §4), which holds Bookings only.
    is_group_tour: boolean;
    url: string;
    can: ScheduleAbilities;
}

// One Object in a Group's handling collection (#586, ADR-0026 §3) — id and name, the shape a
// seat lists. An Unavailable or Archived Object keeps its name on old seats, so the seat list
// carries the name regardless of status.
export interface ObjectOption {
    id: number;
    name: string;
}

// An Object's status (#1058, ADR-0039 §3a): Available can be picked; Unavailable is listed but
// not pickable; Archived is off the list, restorable by an officer.
export type ObjectStatus = 'available' | 'unavailable' | 'archived';

// One Object the write / take / place pickers list (#1058, ADR-0039 §7): Available and
// Unavailable ones, A to Z. An Unavailable one shows disabled.
export interface ObjectPickerOption extends ObjectOption {
    status: ObjectStatus;
}

// One Object on the Objects tab's list (#1059, ADR-0039 §3): Available and Unavailable, A to Z,
// with the officer's optional comment (as authored, ADR-0004).
export interface ObjectsTabObject extends ObjectPickerOption {
    comment: string | null;
}

// The Objects tab's payload (#1059), resolved only on that tab and past its members-only gate.
export interface ObjectsTab {
    list: ObjectsTabObject[];
    // The Object `?object=<id>` selects (#1060), or null.
    selected: ObjectDetail | null;
    // For a manager (#1061): the Archived Objects A to Z, and the Group's Folders by full path
    // for the Folder pickers. Null for a Member.
    archived: ObjectOption[] | null;
    folders: { id: number; path: string }[] | null;
    // UI hint only; the Object writes re-check the gate.
    can: { manage: boolean };
}

// One Object already held at the time a picker would reserve it for (#1061, ADR-0039 §7), with
// the start of the Shift holding it (a UTC instant).
export interface HeldObject {
    id: number;
    startsAt: string;
}

// One future Sign-up carrying the selected Object (#1060). `startsAt` is a UTC instant; format it
// in `SharedData['timezone']`. `kind` is the Shift kind's name, as authored, or null.
export interface ObjectComingUp {
    id: number;
    startsAt: string;
    member: string;
    kind: string | null;
}

// The selected Object's detail (#1060, ADR-0039 §3). `folder.href` is null for a reader who may not
// open the Folder. `lastUsed` is a UTC instant. `comingUp` is null while the Group runs no scheduling.
export interface ObjectDetail {
    id: number;
    name: string;
    status: ObjectStatus;
    comment: string | null;
    folder: { id: number; name: string; href: string | null } | null;
    pastYear: number;
    lastUsed: string | null;
    comingUp: ObjectComingUp[] | null;
}

// One row of the Objects tab's Favourites view (#1062, ADR-0039 §8), with the viewer's state:
// `mine` (their own: Change and Remove, no Like), `liked` (their like is counted) and `canRemove`
// (the poster, or a Scheduler or Chair). The note is Member-authored content (ADR-0004).
export interface FavouriteRow {
    id: number;
    objectId: number;
    object: string;
    why: string;
    poster: string;
    likes: number;
    mine: boolean;
    liked: boolean;
    canRemove: boolean;
}

// The Favourites view's payload (#1062): which view the tab shows (`?view=favourites`) and every
// Favourite in the Group, sorted by Object, Archived Objects left out.
export interface ObjectsFavourites {
    view: 'objects' | 'favourites';
    list: FavouriteRow[];
}

// One seated Member on a Shift (#357, ADR-0017 §6) — name only, routed through
// MemberResource so contact PII stays gated. Visible to every reader who can read the
// Schedule, non-members included: a Schedule is a roster of who is on the floor.
export interface ShiftSignUp {
    id: number;
    first_name: string;
    last_name: string;
    photo: string | null;
    // The Objects this seat reserves (#586, ADR-0026 §3) — listed under the Member on the card,
    // visible to every reader, with its status so an owner's edit can show a kept Archived one.
    // Absent on a Group with no Objects.
    objects?: ObjectPickerOption[];
    // The Tour this seat gives (#790, ADR-0033 §2), named on the card for every reader. Null on a
    // seat that records none.
    tour: string | null;
    // The seat's Tour id (#791), the change-Tour picker's current value, and whether the viewer
    // may change it: a schedule admin on every seat, the seat-holder on their own until the start.
    // UI hints; SignUpPolicy::changeTour re-checks.
    tour_id: number | null;
    can_change_tour: boolean;
    // Officer removal (#359) — the seat's own Sign-up id, the remove target. Present only
    // for a schedule admin (a plain reader never learns another seat's id).
    signup_id?: number;
    // Whether the viewer may change this seat's entry in the Post-shift report (#450, #653,
    // ADR-0023 §5): true on every seat for a schedule admin (no time bound), and on the viewer's
    // own seat once its sign-out window opens. Sent with the numbers, to report readers only.
    can_record?: boolean;
    // The seat's recorded numbers, for the Post-shift report (#652) — sent to every Member
    // holding a seat on the Shift and to a schedule admin, where the Group collects a count.
    // Null for a seat with nothing filed yet, distinct from a recorded zero. Absent for a
    // plain reader.
    visitor_count?: number | null;
    extra_interaction_count?: number | null;
    visitors_france_europe?: number | null;
    visitors_quebec?: number | null;
    visitors_toronto?: number | null;
    visitors_rest_of_canada?: number | null;
    visitors_other_countries?: number | null;
    // Who last saved the seat's numbers and when (#654), sent with the numbers. Null for a seat
    // nobody has saved yet. `at` is ISO 8601; the card shows it on the org wall clock.
    last_edited?: { name: string; at: string } | null;
    // The seat's comment (#655). Sent only to its author and a schedule admin; absent for a
    // co-volunteer and a plain reader. Null when the author left none.
    comment?: string | null;
}

// A Tour a Member may give on a Shift (#790, ADR-0033 §6) — an option in the take dialog's
// Tour picker. The name is officer-authored content, never translated.
export interface TourOption {
    id: number;
    name: string;
}

// A placeable Member in the officer-assignment picker (#359, ADR-0017 §6) — the Group's
// roster narrowed to Members who clear both sign-up floors, routed through MemberResource
// (name tier, contact suppressed). Withheld (empty) from a non-admin.
export interface PlacementCandidate {
    id: number;
    first_name: string;
    last_name: string;
    photo: string | null;
    standing: string;
}

// GDR's five visitor origins (#448, ADR-0023 §3) — where a seat's visitors came from, summing to
// the visitor count. GDR alone collects them; the Post-shift report's five origin boxes write this
// shape, and the read prop below carries it back to each reader of the report.
export interface VisitorProvenance {
    visitors_france_europe: number | null;
    visitors_quebec: number | null;
    visitors_toronto: number | null;
    visitors_rest_of_canada: number | null;
    visitors_other_countries: number | null;
}

// A Shift on an opened Schedule — one slot the Agenda reads (#355, #357, ADR-0021 §2).
// `starts_at` / `ends_at` cross the wire as UTC instants and are read on the org wall
// clock (grouped by day client-side). `kind` is the ShiftKind name where the Group uses
// kinds, null for Reception's shape. `taken` is the filled-seat count and `capacity` the
// slot's integer size; `signups` are the seated Members. `signup_id` is the viewer's own
// seat (null if none) for a one-click drop, and `can.signUp` is the SignUpPolicy verdict
// folded with a free seat — the button shows only when a Sign-up would take.
export interface ShiftAgendaItem {
    id: number;
    starts_at: string;
    ends_at: string;
    capacity: number;
    taken: number;
    kind: string | null;
    // How a take settles its Tour (#790, #803, ADR-0033 §2): `fill` when the viewer may give at
    // most one of the kind's Tours (the server fills it in), `pick` when they may give several (the
    // take dialog asks), null on a kind with none.
    // `tours` are the ones the viewer may give, in the Group's order — the picker's options.
    tour_choice: 'fill' | 'pick' | null;
    tours: TourOption[];
    // Every active Tour of the kind (#791, ADR-0033 §6), for a schedule admin only: the placement
    // and change-Tour pickers, which need no qualification. Empty for anyone else.
    tours_offered: TourOption[];
    // Whether the Shift's start has passed (#554, ADR-0021 §Sign-up). Once set, the card hides
    // the Member's take and drop — self-service closes at the start; the Post-shift report stays. The
    // SignUpPolicy enforces the same bound on every write, so this is a hint, not the rule.
    has_started: boolean;
    // The Shift's own authored fields the edit form round-trips (#356 front end): its
    // `audience` (the discovery filter) and the id of its chosen kind (null for a kind-less
    // Shift), so the form pre-selects both rather than guessing from the display name.
    audience: string;
    // A Chosen Shift's Groups (#1012), for a schedule admin only; empty for anyone else.
    audience_groups: { id: number; name: string }[];
    shift_kind_id: number | null;
    // The Booking this Shift staffs (#795, ADR-0032 §5), null on every other Shift.
    booking: ShiftBooking | null;
    signups: ShiftSignUp[];
    signup_id: number | null;
    // `signUp` is the self-service verdict; `assign` is the officer verdict — the
    // schedule-admin gate plus a free seat (capacity binds the Scheduler too, #359).
    // `update` / `delete` are the Shift authoring hints (#356 front end): `update` is the
    // schedule-admin gate, `delete` folds in the zero-Sign-ups rule. `readReport` says the
    // Post-shift report renders (#652): a seat-holder or schedule admin, on a Group that
    // collects a count. `record` says the viewer's own seat may show the record form: they hold
    // a seat and its sign-out window has opened, five minutes before the end (#445, #652).
    // All false on a foreign Shift, which carries no authoring affordances. `manageSelfServe`
    // is the derived-ownership verdict (#585, ADR-0026 §1): true when the viewer owns this
    // self-serve Shift (self-serve group, capacity 1, their own single seat, not yet started),
    // driving the author's own Edit and Delete controls; false on a foreign Shift.
    can: {
        signUp: boolean;
        assign: boolean;
        // The seat-holder's way out (#798, ADR-0032 §8): Drop on an ordinary Shift, Substitute on
        // a Booking's, each only before the start.
        drop: boolean;
        substitute: boolean;
        update: boolean;
        delete: boolean;
        readReport: boolean;
        record: boolean;
        manageSelfServe: boolean;
    };
}

// A Booking on the Schedule (#795, ADR-0032 §5), filtered by the server to what the viewer may
// read. Everyone who can read the Schedule gets the Tour. `details` (the client half) goes to the
// Group's Members, null for anyone else; `officer` (order number and date) to the Booker,
// Statistician, Chair and super-tier, null for anyone else. Client, leader, comments and the type
// name are content, never translated.
export interface ShiftBooking {
    id: number;
    tour: string;
    tour_id: number;
    details: {
        client: string;
        visitors: number;
        type: string;
        booking_type_id: number;
        leader: string | null;
        comments: string | null;
    } | null;
    officer: {
        order_number: string | null;
        order_date: string | null;
        // Earned (#797, ADR-0032 §7): the correction while set, else worked out on read. Decimal
        // strings with two places. `can_correct_earned` is the Statistician / Chair / super-tier.
        earned: string;
        earned_is_corrected: boolean;
        earned_correction: string | null;
        can_correct_earned: boolean;
    } | null;
    // The change form's values (#796), for a Booker, Statistician, Chair or super-tier; null for
    // anyone else, and the Edit control does not render.
    edit: BookingEditValues | null;
    // Whether the viewer may delete the Booking with its Shift and Sign-ups (#796).
    can_delete: boolean;
    // The Send Request and Send Confirmation buttons (#799): a Booker, Chair or super-tier.
    can_send_mails: boolean;
}

// A Booking's change-form values (#796): the date and times on the org wall clock.
export interface BookingEditValues {
    date: string;
    starts_time: string;
    ends_time: string;
    docents_needed: number;
    tour_id: number;
    booking_type_id: number;
    booking_type: string;
    client: string;
    visitors: number;
    leader: string | null;
    order_number: string | null;
    order_date: string | null;
    comments: string | null;
}

// The Booking form's pickers (#795): the Group's active Tours and booking types, in order.
export interface BookingOptions {
    tours: TourOption[];
    types: TourOption[];
}

// A foreign open Shift (#361, ADR-0021 §Sign-up) — another Group's `open` Shift a reader
// discovers on this Schedule. It is an ordinary Shift plus the one thing attribution needs:
// the owning Group's name. It never carries authoring affordances (`can.assign` is always
// false and its seats never carry a `signup_id`), and it is kept out of the own `shifts`
// list — never interleaved, always banded by owning Group.
export interface ForeignShiftItem extends ShiftAgendaItem {
    group_name: string;
}

// A Schedule opened directly — its read detail: name, range, state, as-authored
// description, its own Shifts as a flat, start-ordered list (the Agenda groups them by day
// on the org wall clock), and the foreign open Shifts other Groups advertise in its range.
export interface ScheduleDetail {
    id: number;
    name: string;
    starts_on: string;
    ends_on: string;
    // Today on the app clock, and the day both views open at (#697): today for a current
    // Schedule that began earlier, else the first day.
    today: string;
    opens_on: string;
    state: string;
    description: string | null;
    // A month's group-tour Schedule (#795, ADR-0032 §4): its Shifts come from Bookings, so the
    // Shift authoring controls do not render on it.
    is_group_tour: boolean;
    // The Schedule authoring hints, plus `emailSignups` (#513, ADR-0024 §6.4): whether the
    // viewer — a Chair or Scheduler of the Group — may email the Schedule's Sign-ups. One flag
    // per opened Schedule; the Shift cards read it to gate their Email button (never per Shift).
    // `createSelfServe` (#585, ADR-0026 §1) is the Member verdict: whether this viewer may write
    // their own Shift here (self-serve group, published schedule, both sign-up floors cleared),
    // gating the "Write my shift" button.
    can: ScheduleAbilities & { emailSignups: boolean; createSelfServe: boolean };
    shifts: ShiftAgendaItem[];
    foreign: ForeignShiftItem[];
}

// UI hints from the SchedulePolicy — drive the per-Schedule authoring affordances; the
// server enforces every mutation regardless (#354). `publish` / `unpublish` are the two
// `state` transitions, only one applicable at a time by the Schedule's current state.
export interface ScheduleAbilities {
    update: boolean;
    publish: boolean;
    unpublish: boolean;
    delete: boolean;
}

// What the Shift forms offer for a `chosen` audience (#1012).
export interface AudienceChoices {
    owner_id: number | null;
    groups: { id: number; name: string }[];
    lists: { id: number; name: string; group_ids: number[] }[];
}

// The Scheduling tab's payload: the viewer's visible Schedules, and the one (if any)
// that opens directly. Exactly one of `schedules` / `open` is populated at a time.
export interface Scheduling {
    // Current and upcoming Schedules, soonest first — or, on the officer-only past view
    // (`showing_past`, ADR-0037 §4), the Past Schedules, newest end date first.
    schedules: ScheduleListItem[];
    showing_past: boolean;
    open: ScheduleDetail | null;
    // The officer-assignment picker's roster (#359) — placeable Members for the opened
    // Schedule, present only for a schedule admin. Empty for a plain reader and on the list.
    roster: PlacementCandidate[];
    // The Group's kind vocabulary for the Shift authoring form's kind picker (#356 front
    // end) — id and name of each active ShiftKind. Present only for a schedule admin on an
    // opened Schedule; empty for a plain reader and on the list.
    shift_kinds: ShiftKind[];
    // What the Shift forms offer for a `chosen` audience (#1012): the pickable Groups and the
    // saved group lists. Null unless the Group has "Choose who can sign up" on and the viewer
    // authors Shifts; the forms then offer only Group and Open.
    audience_choices: AudienceChoices | null;
    // The Group's listed Objects for the write / take / place pickers (#586, #1058, ADR-0039 §7) —
    // Available and Unavailable, A to Z, with their status. Present on the opened Schedule for
    // every reader; the picker itself renders only when the list is non-empty and only on the
    // flows that reserve Objects. Empty on a Group with no Objects and on the list view.
    objects: ObjectPickerOption[];
    // The Booking form's pickers (#795), for a viewer who may add a group tour; null for everyone
    // else, and the "Add group tour" control does not render.
    booking_options: BookingOptions | null;
    // The change form's pickers (#796), for a viewer who may change the Group's group tours (a
    // Booker, Statistician, Chair or super-tier); null for everyone else.
    booking_change_options: BookingOptions | null;
    // The viewer's own outstanding-shifts panel (#449, ADR-0023 §5) — "my Sign-ups on this
    // Group": upcoming Shifts, plus any past Shift inside the 28-day window still owed a number.
    // It is date-ranged, so it crosses Schedules, and rides on the tab whether a Schedule is
    // opened or not. Empty means no panel — a viewer who owes nothing and holds no upcoming seat,
    // and a Group that collects no count, both get an empty list. Each entry is a ShiftAgendaItem
    // the ShiftCard reads, so filing a number from here uses the same seam as the Agenda.
    mine: ShiftAgendaItem[];
}

// One option in the Shift form's kind picker (#356 front end, ADR-0021 §3) — a Group's
// ShiftKind by id and as-authored name. Names are officer-authored content, never
// translated (ADR-0004).
export interface ShiftKind {
    id: number;
    name: string;
}

// A bulk run's report (#362 / #363 front end, PRD #352) — flashed by the controller and
// carried to the page in `SharedData['flash']`. A run is N single writes plus this report:
// the count written or removed (exactly one of `created` / `deleted` / `changed` / `removed`, by
// action) and every row it skipped. Each skip carries its own translated `reason` lang key
// and the identifier the row was skipped on — a `date` and start `time` for a bulk-create
// row outside the range, and a `shift_id` plus its `date` and `time` for a bulk-delete
// match that could not be removed.
export interface BulkReport {
    created?: number;
    deleted?: number;
    changed?: number;
    removed?: number;
    skipped: BulkSkip[];
}

export interface BulkSkip {
    date?: string;
    time?: string;
    shift_id?: number;
    reason: string;
}
