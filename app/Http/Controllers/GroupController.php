<?php

namespace App\Http\Controllers;

use App\Enums\Category;
use App\Enums\Kind;
use App\Enums\ListingVisibility;
use App\Enums\MembershipStatus;
use App\Enums\ParticipantType;
use App\Enums\Role;
use App\Enums\ScheduleState;
use App\Enums\ShiftAudience;
use App\Features\Meetings;
use App\Http\Requests\UpdateGroupRequest;
use App\Http\Resources\MemberResource;
use App\Models\Booking;
use App\Models\BookingType;
use App\Models\Document;
use App\Models\DocumentFolder;
use App\Models\Group;
use App\Models\GroupList;
use App\Models\GroupMember;
use App\Models\GroupMemberRole;
use App\Models\HandlingObject;
use App\Models\HoursRecord;
use App\Models\Meeting;
use App\Models\MeetingFile;
use App\Models\MeetingLink;
use App\Models\MeetingParticipant;
use App\Models\Member;
use App\Models\Post;
use App\Models\Schedule;
use App\Models\Shift;
use App\Models\ShiftKind;
use App\Models\SignUp;
use App\Models\Tour;
use App\Support\Audiences\AudienceContext;
use App\Support\Audiences\AudienceResolver;
use App\Support\Authorization\NoneTierPages;
use App\Support\Bookings\BookingPayloads;
use App\Support\DocumentLibrary;
use App\Support\Groups\DonorRoster;
use App\Support\Meetings\MeetingParticipants;
use App\Support\Objects\FavouritePayloads;
use App\Support\Objects\ObjectPayloads;
use App\Support\OrgTime;
use App\Support\Posts\PostAudiences;
use App\Support\Posts\PostFeed;
use App\Support\Posts\PostPayload;
use App\Support\RouteSegments;
use App\Support\Tours\TourPayloads;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Group detail page (#188, PRD #186) — the "committee shell" every Group runs
 * on, expressed once and reused for every Kind. This slice renders the persistent
 * header (banner + name + parent breadcrumb + lifecycle badge), the in-body section
 * tabs, and the read-only Overview tab. Roster (#189) and Meetings (#190) fill in
 * their own panels on top of this shell.
 *
 * Any logged-in Member may view an active Group's Overview; an archived Group still
 * renders directly (history) but is absent from the navigation lists (its parent's
 * child-Group list excludes it). An unknown slug 404s via slug route-model binding.
 */
class GroupController extends Controller
{
    /** How many of a Group's latest Posts its Overview shows (#987). */
    private const OVERVIEW_POSTS = 3;

    /**
     * The Group page. The {section} segment selects the active tab; a bare slug
     * lands on Overview. The Group is bound by slug ({@see Group::getRouteKeyName}),
     * so an unknown slug 404s before this runs. Under /fr/ the segment arrives in French
     * (`parametres`) and is read back to its English section key (ADR-0008).
     */
    public function show(Request $request, Group $group, ?string $section = null): Response
    {
        $section = $section === null ? 'overview' : RouteSegments::canonical($section, app()->getLocale());

        return $this->render($request, $group, $section, null);
    }

    /**
     * A Schedule permalink (`groups.scheduling.show`, #353) — the Scheduling section
     * opened on one Schedule addressed by id. A dedicated action rather than an extra
     * optional param on {@see show()}, so each route's parameters bind by name and the
     * {schedule} model never spills into the {section} slot. The per-Schedule read is
     * enforced in {@see scheduling()} via the SchedulePolicy.
     */
    public function showSchedule(Request $request, Group $group, Schedule $schedule): Response
    {
        return $this->render($request, $group, 'scheduling', $schedule);
    }

    /**
     * A Document library Folder (`groups.documents.folder`, #714) — the Documents section
     * opened on one Folder. A Folder of another Group 404s; the read is the
     * DocumentFolderPolicy's `view`, checked in {@see DocumentLibrary::for()}.
     */
    public function showDocumentFolder(Request $request, Group $group, DocumentFolder $folder): Response
    {
        abort_unless($folder->group_id === $group->id, 404);

        return $this->render($request, $group, 'documents', null, $folder);
    }

    /**
     * The by-Tour qualification screen (`groups.tours.show`, #789, ADR-0033 §4) — who may give one
     * Tour. Rendered in the `tours` section. A Group without vetting, or a Tour of another Group,
     * 404s; anyone but a Vetting officer, the Chair or super-tier gets 403.
     */
    public function showTour(Request $request, Group $group, Tour $tour): Response
    {
        abort_unless($group->has_vetting && $tour->group_id === $group->id, 404);
        abort_unless($request->user()->can('manage', [Tour::class, $group]), 403);

        return $this->render($request, $group, 'tours', null, null, TourPayloads::byTour($group, $tour));
    }

    /**
     * The by-Member qualification screen (`groups.tours.member`, #789, ADR-0033 §4) — which Tours
     * one Member gives. The same gates as {@see showTour()}; a Membership of another Group 404s.
     */
    public function showTourMember(Request $request, Group $group, GroupMember $membership): Response
    {
        abort_unless($group->has_vetting && $membership->group_id === $group->id, 404);
        abort_unless($request->user()->can('manage', [Tour::class, $group]), 403);

        return $this->render($request, $group, 'tours', null, null, TourPayloads::byMember($group, $membership));
    }

    /**
     * Render the committee shell on the given section, optionally opened on a specific
     * Schedule or Document library Folder, or carrying a qualification screen's payload. Shared by
     * {@see show()}, {@see showSchedule()}, {@see showDocumentFolder()}, {@see showTour()} and
     * {@see showTourMember()}.
     *
     * @param  array<string, mixed>|null  $qualifications
     */
    private function render(Request $request, Group $group, string $section, ?Schedule $schedule, ?DocumentFolder $folder = null, ?array $qualifications = null): Response
    {
        // Container page-gate (#293, PRD #289): a Kind::Container Group is a structural
        // section peer, not a destination — no page exists. Unconditional 404 for every
        // viewer, super-tier included: unlike the Private gate below (a confidentiality
        // boundary that exempts members and the super-tier), this is a fact, not an
        // access decision. 404 (not 403) so the navigation and the addressable pages agree.
        if ($group->kind === Kind::Container) {
            abort(404);
        }

        // Resolve the viewer's memberships and roles once, in memory: both the
        // GroupPolicy (canActAs, for the `can` hint) and the MeetingPolicy (for
        // the members-only meetings gate below) traverse them, and strict mode
        // forbids the lazy load in either case.
        $request->user()->loadMissing('memberships.roles');

        // Private page-gate (#270, ADR-0019): keeps a Private Group's existence hidden.
        // 404 (not 403) so the boundary never confirms the Group exists. Parentage
        // grants no content access: a parent officer who is not a member of this child
        // is a non-member here. Public and Group visibility are org-open (navigation
        // tidiness, not confidentiality; only Private is a boundary).
        //
        // One opening (PRD #881 stories 34-35, ADR-0036 §11): a parent officer reaches the Roster
        // section alone, to add themselves. `$parentageOnly` keeps the About text out of that
        // page's payload; every other section stays 404 until they join.
        $parentageOnly = false;
        if ($group->listing_visibility === ListingVisibility::Private
            && ! $request->user()->isAllDmv()
            && $request->user()->membershipIn($group) === null) {
            abort_unless($section === 'roster' && $request->user()->administersAncestorOf($group), 404);
            $parentageOnly = true;
        }

        // The Meetings section exists only while the Group runs meetings — a 404 for everyone,
        // super-tier included, so the tab and the URL agree. Past that the list is members-only
        // (MeetingPolicy): see `$joinNotice` below.
        if ($section === 'meetings') {
            abort_unless($group->has_meetings, 404);
        }

        // The Scheduling section exists only while the Group runs scheduling — a 404 for
        // everyone, super-tier included, so a non-scheduling Group's tab and its addressable
        // URL agree. The section itself is org-open (SchedulePolicy); per-Schedule read is
        // gated below.
        if ($section === 'scheduling') {
            abort_unless($group->has_scheduling, 404);
        }

        // The Documents section exists only while the Group runs a Document library (#712,
        // ADR-0030) — a 404 for everyone, super-tier included, so the tab and the URL agree.
        // Which Documents a viewer sees is filtered per Document by the DocumentPolicy below.
        if ($section === 'documents') {
            abort_unless($group->has_documents, 404);
        }

        // The Tours page (#792, ADR-0033 §5) exists only while the Group runs vetting — a 404 for
        // everyone, super-tier included, so the tab and the URL agree. Past that it is members-only
        // (TourPolicy `view`): see `$joinNotice` below. The qualification screens render in this
        // section too, gated in their own actions.
        if ($section === 'tours' && $qualifications === null) {
            abort_unless($group->has_vetting, 404);
        }

        // The Objects tab (#1059, ADR-0039 §1, §3) exists only while the Group keeps Objects — a
        // 404 for everyone, super-tier included. Past that it is members-only (HandlingObjectPolicy
        // `view`): see `$joinNotice` below.
        if ($section === 'objects') {
            abort_unless($group->has_objects, 404);
        }

        // The members-only sections (ADR-0037 §2): a viewer who is not a member (nor super-tier)
        // gets the Meetings tab or the Tours page with only the join notice, and no Meeting or
        // Tour data rides in the payload below.
        $joinNotice = match (true) {
            // Behind the `meetings` flag every signed-in Member passes (ADR-0044 §3).
            $section === 'meetings' => ! $request->user()->can('viewAny', [Meeting::class, $group]),
            $section === 'tours' && $qualifications === null => ! $request->user()->can('view', [Tour::class, $group]),
            $section === 'objects' => ! $request->user()->can('view', [HandlingObject::class, $group]),
            default => false,
        };

        // Each capability-gated flag checks the Group's capability before the policy (#872): the
        // super-tier `Gate::before` grant skips the policy's own capability guard, so without it
        // the super-tier would get, say, the roster's Tours item on a Group that keeps no Tours.
        $canManageReminders = $group->has_scheduling && $request->user()->can('updateReminders', [Schedule::class, $group]);
        $canManageEmptyDesk = $group->has_scheduling && $request->user()->can('updateEmptyDeskAlert', [Schedule::class, $group]);
        $canManageSelfServe = $group->has_scheduling && $request->user()->can('updateSelfServe', [Schedule::class, $group]);
        $canManageAudiences = $group->has_scheduling && $request->user()->can('updateAudiences', [Schedule::class, $group]);
        $canManageShiftKinds = $group->has_scheduling && $request->user()->can('manageShiftKinds', [Schedule::class, $group]);
        $canManageTours = $group->has_vetting && $request->user()->can('manage', [Tour::class, $group]);
        $canManageTourRules = $group->has_vetting && $request->user()->can('manageRules', [Tour::class, $group]);
        $canManageBookings = $group->has_bookings && $request->user()->can('manage', [BookingType::class, $group]);

        // The Settings section (ADR-0027 §1) is for a viewer holding at least one Group-scoped
        // configuration right. Anyone else gets 403 — the Meetings shape: the Group exists and
        // they may open it, but not this tab. The tab appears with authority, not with data.
        // The Group's own Chair or Secretary administers its sub-groups (#888, ADR-0036 §11), so
        // the tab opens for them on any active Group to carry the "Manage sub-groups" link. The
        // super-tier reaches DMV Settings from the rail and gets no tab from this.
        $canManageSubGroups = $group->isStructurallyEditable() && $group->isActive() && $request->user()->administers($group);

        $canManageSettings = $canManageTours || $canManageBookings || $canManageReminders
            || $canManageEmptyDesk || $canManageSelfServe || $canManageAudiences || $canManageShiftKinds
            || $canManageSubGroups;

        if ($section === 'settings') {
            abort_unless($canManageSettings, 403);
        }

        // A Donor on their Friends Group (#1209) opens only these sections; the page gate already
        // refused the rest. Null for everyone else: every tab their authority gives them.
        $openSections = NoneTierPages::opensFriendsGroup($request->user(), $group)
            ? NoneTierPages::FRIENDS_GROUP_SECTIONS
            : null;

        $group->load([
            'parent',
            // Only active children are navigable — an archived child still renders
            // when visited directly but never appears in its parent's list.
            'children' => fn ($query) => $query->active()
                ->orderBy('display_order')
                ->orderBy('name'),
            'memberships.member',
            'memberships.roles',
        ]);

        return Inertia::render('groups/Show', [
            'group' => [
                'id' => $group->id,
                'name' => $group->name,
                'slug' => $group->slug,
                // The selected banner key (null falls back to the neutral default
                // on the client); the curated set drives the officer picker.
                'banner_key' => $group->banner_key?->value,
                'archived' => $group->isArchived(),
                'end_date' => $group->end_date?->toDateString(),
                'parent' => $group->parent ? [
                    'name' => $group->parent->name,
                    'slug' => $group->parent->slug,
                ] : null,
                // Capability flags drive which section tabs render (the base triad
                // plus the muted "soon" stubs for a capability the Group runs). Hours
                // is not among them — it is always-on (ADR-0022 §3), so its tab renders
                // on every Group and needs no flag.
                'capabilities' => [
                    'meetings' => $group->has_meetings,
                    // Whether the Group runs vetting (#792, ADR-0033) — opens the Tours tab.
                    'vetting' => $group->has_vetting,
                    // Whether the Group keeps Objects (#1059, ADR-0039 §1) — opens the Objects tab.
                    'objects' => $group->has_objects,
                    'documents' => $group->has_documents,
                    'scheduling' => $group->has_scheduling,
                    // Whether the Group collects a per-shift visitor count (#445, ADR-0023 §5).
                    // Unlike the flags above it opens no tab — it switches the Post-shift report
                    // on inside the Scheduling section — but it rides here as the one Group-level
                    // boolean the Scheduling tab reads to decide the feature is on at all.
                    'collectsVisitorCount' => $group->collects_visitor_count,
                    // Whether the Group collects the tour-leading second box (#447, ADR-0023 §2) —
                    // the extra-interaction split beside the count. A separate switch: a count-only
                    // Group leaves it off and shows one box, a tour-leading Group shows two.
                    'collectsExtraInteractions' => $group->collects_extra_interactions,
                    // Whether the Group collects GDR's five visitor origins (#448, ADR-0023 §3) —
                    // the provenance split that must sum to the count. GDR alone is on; every other
                    // Group leaves it off and its Post-shift report shows no origin boxes.
                    'collectsVisitorProvenance' => $group->collects_visitor_provenance,
                ],
                // The Group's self-serve unit length (#585, ADR-0026 §2). The Scheduling tab's
                // "Write my shift" dialog derives a Shift's end from it and recovers the unit count
                // on edit, so it rides on every section. The setting's card is on the Settings tab.
                'selfServeUnitMinutes' => $group->self_serve_unit_minutes,
            ],
            'section' => $section,
            // The sections a Donor opens on their Friends Group (#1209), or null for every tab.
            // The page drops the other tabs, the Email control and the Member links for them.
            'openSections' => $openSections,
            // The Email control's empty state (#513, ADR-0024 §6) — the reason the viewer can
            // pick no Audience on this Group-scoped surface, or null when at least one is
            // pickable. Asked of the resolver once here; the strip, roster, and Schedule
            // controls all read it to grey themselves and name why on hover and on open.
            'email' => [
                'reason' => app(AudienceResolver::class)->emptyReason(
                    $request->user(),
                    AudienceContext::group($group),
                ),
                // The hand-pick pool for "Pick people…" (#551, ADR-0024 §6). The Email
                // control lives in the strip on every section, so the picker needs the
                // Group's roster wherever it opens — not only on the Members tab. A slim
                // row (identity, photo, within-Group standing; never an address) drawn
                // from the already-loaded memberships; the server re-resolves who is
                // actually reached at send time (§5).
                // Never to a Donor on their Friends Group (#1209): they never see its roster.
                'roster' => $openSections === null ? $this->emailRoster($group, $request->user()) : [],
            ],
            // UI hints only — the server enforces in the Form Requests. `update`
            // drives the Overview's inline About Us edit and banner picker;
            // `createMeeting` drives the Meetings tab's "New meeting" affordance;
            // `manageRoster` drives the Roster tab's officer CRUD (#192);
            // `createSchedule` drives the Scheduling tab's "New schedule" affordance (#354).
            'can' => [
                'update' => $request->user()->can('update', $group),
                'createMeeting' => $group->has_meetings && $request->user()->can('create', [Meeting::class, $group]),
                'manageRoster' => $this->managesRoster($request, $group),
                // `viewDonations` drives the roster's Last donation column and Donations dialog
                // (#1212, ADR-0038 §16). UI hint only; the Donation Form Requests re-check.
                'viewDonations' => DonorRoster::viewsDonations($request->user(), $group),
                // `addDonor` drives the Roster tab's Add donor (#1210, ADR-0038 §16): a Group that
                // takes donors, behind the `people-records` flag. UI hint only; StoreDonorRequest re-checks.
                'addDonor' => DonorRoster::canAdd($request->user(), $group),
                'createSchedule' => $group->has_scheduling && $request->user()->can('create', [Schedule::class, $group]),
                // `viewPastSchedules` drives the Scheduling tab's "Past schedules" link (ADR-0037
                // §4) — the Group's Chair, Statistician or Scheduler, or the super-tier. UI hint
                // only; the section re-checks it before honouring `?past=1`.
                'viewPastSchedules' => $group->has_scheduling && $request->user()->can('viewPast', [Schedule::class, $group]),
                // `manageSettings` drives the Settings tab (ADR-0027 §1) — true when any of the
                // configuration rights below holds. UI hint only; the section re-checks it.
                'manageSettings' => $canManageSettings,
                // `manageReminders` drives the Settings tab's Reminders card (#486, ADR-0024 §7)
                // — a Scheduler or Chair of the scheduling Group. UI hint only;
                // UpdateGroupSettingsRequest re-checks the gate on PATCH.
                'manageReminders' => $canManageReminders,
                // `manageEmptyDesk` drives the Settings tab's Empty-desk alert card (#487,
                // ADR-0024 §7) — the same Scheduler/Chair gate as Reminders. UI hint only;
                // UpdateGroupSettingsRequest re-checks the gate on PATCH.
                'manageEmptyDesk' => $canManageEmptyDesk,
                // `manageSelfServe` drives the Settings tab's Self-serve shifts card (#582,
                // ADR-0026 §1 and §2) — the same Scheduler/Chair gate. UI hint only;
                // UpdateGroupSettingsRequest re-checks the gate on PATCH.
                'manageSelfServe' => $canManageSelfServe,
                // `manageAudiences` drives the Settings tab's "Choose who can sign up" card (#1012)
                // — the same Scheduler/Chair gate. UI hint only; UpdateGroupSettingsRequest
                // re-checks the gate on PATCH.
                'manageAudiences' => $canManageAudiences,
                // `manageShiftKinds` drives the Settings tab's Shift kinds card (#567, ADR-0021 §3)
                // — the same Scheduler/Chair gate. UI hint only; the shift-kind Form Requests
                // re-check the gate on write.
                'manageShiftKinds' => $canManageShiftKinds,
                // `manageTours` drives the Settings tab's Tours card (#788, ADR-0033 §1, §4) — a
                // Vetting officer or Chair of a vetting Group. UI hint only; the Tour Form Requests
                // re-check the TourPolicy on write.
                'manageTours' => $canManageTours,
                // `manageTourRules` drives the Settings tab's Tour rules card (#793, ADR-0033 §7) —
                // the Chair of a vetting Group. UI hint only; UpdateTourRulesRequest re-checks.
                'manageTourRules' => $canManageTourRules,
                // `manageBookings` drives the Settings tab's Group tours card (#794, ADR-0032 §6) —
                // a Booker or Chair of a Group running bookings. UI hint only; the booking-type
                // Form Requests re-check the BookingTypePolicy on write.
                'manageBookings' => $canManageBookings,
                // `enterHours` drives the Hours tab's entry form — any participating
                // Member on any Group they can open (ADR-0022 §4); a departed Category
                // gets no form. UI hint only — StoreHoursRecordRequest re-checks on POST.
                'enterHours' => $request->user()->can('create', [HoursRecord::class, $group]),
                // `recalculateHours` drives the scheduling screen's "recalculate this month"
                // control (#410, ADR-0022 §2). It hangs off the scheduling gate, not the
                // hours-entry one — a Chair or Scheduler of a scheduling Group — so an ordinary
                // Member and a non-scheduling Group both get no control. UI hint only;
                // RecalculateHoursRequest re-checks on POST.
                'recalculateHours' => $group->has_scheduling && $request->user()->can('recalculate', [HoursRecord::class, $group]),
                // `viewReports` drives the Hours tab's officer link to the Group's fiscal-year
                // report (#411, ADR-0022 §5) — a Chair or Statistician of the Group or any
                // ancestor, or the super-tier. UI hint only; the report route re-checks the
                // viewReports gate on the way in.
                'viewReports' => $request->user()->can('viewReports', [HoursRecord::class, $group]),
                // `manageDocuments` drives the Documents tab's upload control and the uploader
                // column (#712, ADR-0030) — the Group's Librarian or Chair, or the super-tier.
                // UI hint only; the Document Form Requests re-check the DocumentPolicy on write.
                'manageDocuments' => $group->has_documents && $request->user()->can('manage', [Document::class, $group]),
            ],
            // True when the active section is members-only and the viewer is not a member
            // (ADR-0037 §2): the section renders only the join notice; its payload stays empty.
            'joinNotice' => $joinNotice,
            // The Roster tab's payload is resolved only when that tab is active —
            // its per-row contact gating eager-loads each member's memberships, work
            // the Overview never needs.
            'roster' => $section === 'roster' ? $this->roster($request, $group) : [],
            // Officer roster CRUD scaffolding (#192), resolved only on the Roster tab.
            // `candidates` (Members not yet in the Group, for the add-member search)
            // and `assignableRoles` (the Group's capability-valid roles) are withheld
            // from a non-officer; `showingPast` reflects the officer-only Resigned
            // reveal so the toggle renders its current state.
            'rosterMeta' => $section === 'roster' ? $this->rosterMeta($request, $group) : [
                'candidates' => [],
                'assignableRoles' => [],
                'showingPast' => false,
            ],
            // The Meetings tab's payload is resolved only when that tab is active
            // and the viewer has cleared the members-only gate above.
            'meetings' => $section === 'meetings' && ! $joinNotice ? $this->meetings($request, $group) : [],
            // The Participant picker's options (#1194, ADR-0044 §2), asked for by the meeting dialog
            // when it opens (ADR-0005: a partial reload, not a JSON endpoint). Meeting managers only,
            // behind the `meetings` flag; anyone else gets none.
            // The Add donor search's matches (#1210, ADR-0038 §16), asked for by the dialog as the
            // officer types the new Donor's names or email (a partial reload). Add donor officers only.
            'donorMatches' => Inertia::optional(fn (): array => DonorRoster::matches(
                $request->user(),
                $group,
                $request->string('donor_first_name')->value(),
                $request->string('donor_last_name')->value(),
                $request->string('donor_email')->value(),
            )),
            'meetingParticipantOptions' => Inertia::optional(fn (): array => Meetings::isOnFor($request->user())
                && $request->user()->can('create', [Meeting::class, $group])
                    ? MeetingParticipants::options()
                    : []),
            // The Scheduling tab's payload, resolved only on that tab: the viewer's
            // visible Schedules and which one (if any) opens directly.
            'scheduling' => $section === 'scheduling'
                ? $this->scheduling($request, $group, $schedule)
                : ['schedules' => [], 'open' => null, 'roster' => [], 'shift_kinds' => [], 'audience_choices' => null, 'objects' => [], 'mine' => []],
            // Two on-demand reads for the Scheduling tab's dialogs (ADR-0005: a partial reload, not
            // a JSON endpoint). Never sent on a visit; the dialog asks for its prop when it opens.
            // The Booking form's client suggestions (§10), for whoever may add or change a Booking.
            'bookingClients' => Inertia::optional(fn (): array => BookingPayloads::clients($request->user(), $group)),
            // The Members a seat-holder may hand their Booking seat to (#798), for the Sign-up named
            // by `?substitute_for=`. The holder alone, until the Shift starts.
            'substitutes' => Inertia::optional(fn (): array => BookingPayloads::substitutes(
                $request->user(),
                SignUp::find($request->integer('substitute_for')),
            )),
            // The Hours tab's payload, resolved only on that tab: the viewer's own records
            // for this Group and the two-month entry state (ADR-0022 §2). Never another
            // Member's hours — the roster is not a leaderboard (§4).
            'hours' => $section === 'hours'
                ? $this->hours($request, $group)
                : ['records' => [], 'months' => []],
            // The Documents tab's payload (#712, #714, ADR-0030), resolved only on that tab: the
            // open Folder (or the library root) with what the viewer may read in it, filtered to
            // one Document category by `?category=` (#725).
            'library' => $section === 'documents'
                ? DocumentLibrary::for($request->user(), $group, $folder, $request->filled('category') ? $request->integer('category') : null)
                : DocumentLibrary::empty(),
            // The Settings tab's payload, resolved only on that tab and past its gate above. Each
            // card's values ride only with that card's right.
            // A qualification screen's payload (#789, ADR-0033 §4) — by Tour or by Member, built
            // past its gates in {@see showTour()} / {@see showTourMember()}; null elsewhere.
            'qualifications' => $qualifications,
            // The Tours page's payload (#792, ADR-0033 §5), resolved only on that page and past its
            // gate above — not on the qualification screens that share the section.
            'tours' => $section === 'tours' && $qualifications === null && ! $joinNotice ? TourPayloads::toursPage($group) : [],
            // The Objects tab's payload (#1059, ADR-0039 §3), resolved only on that tab and past its
            // members-only gate above. `?object=<id>` selects the Object whose detail rides with it (#1060).
            'objects' => $section === 'objects' && ! $joinNotice
                ? ObjectPayloads::tab($group, $request->user(), $request->integer('object') ?: null)
                : ObjectPayloads::empty(),
            // The tab's Favourites view (#1062, ADR-0039 §3, §8) and its `?view=` switch, past the
            // same gate.
            'favourites' => $section === 'objects' && ! $joinNotice
                ? FavouritePayloads::tab($group, $request->user(), $request->query('view'))
                : FavouritePayloads::empty(),
            'settings' => [
                ...($section === 'settings'
                    ? $this->settings($group, $canManageReminders, $canManageEmptyDesk, $canManageSelfServe, $canManageAudiences, $canManageShiftKinds, $canManageTours, $canManageTourRules, $canManageBookings)
                    : ['reminders' => null, 'emptyDesk' => null, 'selfServe' => null, 'audiences' => null, 'shiftKinds' => null, 'tours' => null, 'tourRules' => null, 'bookings' => null]),
                // The "Manage sub-groups" link (#888, ADR-0036 §11): DMV Settings, scrolled to this
                // Group's row, so its subtree is in view. The feature stays in DMV Settings.
                'subGroupsHref' => $section === 'settings' && $canManageSubGroups
                    ? route('officer.settings', [], false).'#group-'.$group->slug
                    : null,
                // The Save bar's last-changed line (#1074): who last saved the Group, and when.
                'lastChanged' => $section === 'settings' ? $group->lastSettingsChange() : null,
            ],
            'overview' => [
                // About Us — member-authored content, rendered as-authored.
                // Withheld from a parent officer on a Private sub-group they have not joined.
                'description' => $parentageOnly ? null : $group->description,
                // How to join (#867, ADR-0037 §3) — the join steps, as-authored, sent to every
                // reader. Null shows the card's translated fallback line.
                'how_to_join' => $parentageOnly ? null : $group->how_to_join,
                // The root DMV Group has no Chair (its leadership is the executive, see
                // leadership()), so its empty card points to the DMV Executive instead.
                'is_root' => $group->isRoot(),
                // A Private child the viewer cannot open is left out, the same rule as the
                // Private page-gate above, so the list never links to a 404.
                'children' => $group->children
                    ->reject(fn (Group $child) => $child->listing_visibility === ListingVisibility::Private
                        && ! $request->user()->isAllDmv()
                        && $request->user()->membershipIn($child) === null)
                    ->values()
                    ->map(fn (Group $child) => [
                        'name' => $child->name,
                        'slug' => $child->slug,
                        // A Container has no page (#293), so the card shows it as plain text (#968).
                        'is_container' => $child->kind === Kind::Container,
                    ])
                    ->all(),
                'leadership' => $this->leadership($group),
                // The Group's latest Posts the viewer may read (#987, spec #980), resolved only on
                // the Overview: a non-member gets none of them, under the feed's own read rule, except
                // super-tier, who reads them to moderate (#1021).
                'posts' => $section === 'overview'
                    ? PostFeed::query($request->user(), $group)
                        ->limit(self::OVERVIEW_POSTS)
                        ->get()
                        ->map(fn (Post $post) => PostPayload::summary($post))
                        ->all()
                    : [],
                // News filtered to this Group, in this locale; it lands on the Group's empty
                // message when there is nothing to read yet. Null on a Group nobody posts to
                // (the root), which shows no News card.
                'news_href' => PostAudiences::takesPosts($group) ? route('news', ['group' => $group->slug]) : null,
                'facts' => [
                    // The root's roster is the Directory (ADR-0020 §B): its membership is derived
                    // from Category, never stored, so the count is the Directory's, not the rows'.
                    'member_count' => $group->isRoot()
                        ? Member::query()->inDirectory()->count()
                        : $group->memberships
                            ->whereNotIn('status', [MembershipStatus::Resigned, MembershipStatus::Deceased])
                            ->count(),
                    'meets' => $group->has_meetings,
                    'time_boxed' => $group->time_boxed,
                    'start_date' => $group->start_date?->toDateString(),
                    'end_date' => $group->end_date?->toDateString(),
                ],
            ],
        ]);
    }

    /**
     * The Settings tab's cards (ADR-0027 §2), in page order. All five are scheduling cards, so
     * each is null on a Group that runs no scheduling, and null for a viewer without its right.
     * The Reminders card (#486, ADR-0024 §7) reads the on/off switch and lead days. The Empty-desk
     * alert card (#487, ADR-0024 §7) reads its switch, look-ahead, and one watch-tick row per
     * shift kind in picker order. The Self-serve shifts card (#582, ADR-0026 §1 and §2) reads its
     * switch and unit length. The Shift kinds card (#567, #587, ADR-0021 §3) reads its full list in
     * picker order, retired rows included, so the card can rename, retire, reinstate and reorder
     * them. The Objects are managed on their own tab, not here (#1061, ADR-0039 §4). The Scheduling tab's pickers read only the
     * active rows, from its own payload. Each Shift kinds row also names the Tours the kind maps
     * to, read-only (#788). The Tours card (#788, ADR-0033 §1) is the one vetting card: the full
     * Tour list with each Tour's mapped kind ids, and the Group's kinds to map onto. The Tour
     * rules card (#793, ADR-0033 §7) reads the trainee Tour, the starter Tours and the LOA rule,
     * with the Group's Tours to pick from.
     *
     * @return array{
     *     reminders: array{enabled: bool, leadDays: int}|null,
     *     emptyDesk: array{enabled: bool, daysAhead: int, shiftKinds: list<array{id: int, name: string, watched: bool}>}|null,
     *     selfServe: array{enabled: bool, unitMinutes: int}|null,
     *     audiences: array{enabled: bool, private: bool}|null,
     *     shiftKinds: list<array{id: int, name: string, active: bool, offSite: bool, sortOrder: int}>|null,
     *     tours: array{tours: list<array<string, mixed>>, shiftKinds: list<array{id: int, name: string, active: bool}>}|null,
     *     tourRules: array{traineeTourId: int|null, starterTourIds: list<int>, loaRemovesQualifications: bool, tours: list<array{id: int, name: string, active: bool}>}|null,
     *     bookings: array<string, mixed>|null,
     * }
     */
    private function settings(
        Group $group,
        bool $canManageReminders,
        bool $canManageEmptyDesk,
        bool $canManageSelfServe,
        bool $canManageAudiences,
        bool $canManageShiftKinds,
        bool $canManageTours,
        bool $canManageTourRules,
        bool $canManageBookings,
    ): array {
        // The Empty-desk, Shift kinds and Tours cards all read the Group's kinds in picker order,
        // so they share one query.
        $shiftKinds = $group->has_scheduling && ($canManageEmptyDesk || $canManageShiftKinds || $canManageTours)
            ? $group->shiftKinds()->with(['tours' => fn ($query) => $query->ordered()])->orderBy('sort_order')->get()
            : collect();

        return [
            'reminders' => $group->has_scheduling && $canManageReminders ? [
                'enabled' => $group->reminders_enabled,
                'leadDays' => $group->reminder_lead_days,
            ] : null,
            'emptyDesk' => $group->has_scheduling && $canManageEmptyDesk ? [
                'enabled' => $group->empty_desk_alert_enabled,
                'daysAhead' => $group->empty_desk_days_ahead,
                'shiftKinds' => $shiftKinds
                    ->map(fn (ShiftKind $kind): array => [
                        'id' => $kind->id,
                        'name' => $kind->name,
                        'watched' => $kind->alert_when_empty,
                    ])->all(),
            ] : null,
            'selfServe' => $group->has_scheduling && $canManageSelfServe ? [
                'enabled' => $group->self_serve_shifts,
                'unitMinutes' => $group->self_serve_unit_minutes,
            ] : null,
            // The "Choose who can sign up" card (#1012): its switch, and whether the Group is
            // Private, so the card can say a Private Group's Shifts stay hidden from non-members.
            'audiences' => $group->has_scheduling && $canManageAudiences ? [
                'enabled' => $group->chosen_audiences,
                'private' => $group->listing_visibility === ListingVisibility::Private,
            ] : null,
            'shiftKinds' => $group->has_scheduling && $canManageShiftKinds
                ? $shiftKinds
                    ->map(fn (ShiftKind $kind): array => [
                        'id' => $kind->id,
                        'name' => $kind->name,
                        'active' => $kind->active,
                        'offSite' => $kind->off_site,
                        'sortOrder' => $kind->sort_order,
                        'tours' => $kind->tours->pluck('name')->all(),
                    ])->all()
                : null,
            'tours' => $group->has_vetting && $canManageTours ? [
                'tours' => $group->tours()->with('shiftKinds')->ordered()->get()
                    ->map(fn (Tour $tour): array => [
                        'id' => $tour->id,
                        'name' => $tour->name,
                        'active' => $tour->active,
                        'openToAll' => $tour->open_to_all,
                        'sortOrder' => $tour->sort_order,
                        'shiftKindIds' => $tour->shiftKinds->pluck('id')->all(),
                    ])->all(),
                'shiftKinds' => $shiftKinds
                    ->map(fn (ShiftKind $kind): array => [
                        'id' => $kind->id,
                        'name' => $kind->name,
                        'active' => $kind->active,
                    ])->values()->all(),
            ] : null,
            'tourRules' => $group->has_vetting && $canManageTourRules ? $this->tourRules($group) : null,
            'bookings' => $group->has_bookings && $canManageBookings ? BookingPayloads::settings($group) : null,
        ];
    }

    /**
     * The Tour rules card (#793, ADR-0033 §7): the trainee Tour, the starter Tours and the LOA
     * rule, with the Group's Tours to pick from.
     *
     * @return array{traineeTourId: int|null, starterTourIds: list<int>, loaRemovesQualifications: bool, tours: list<array{id: int, name: string, active: bool}>}
     */
    private function tourRules(Group $group): array
    {
        $tours = $group->tours()->ordered()->get();

        return [
            'traineeTourId' => $group->trainee_tour_id,
            'starterTourIds' => $tours->where('starter', true)->pluck('id')->values()->all(),
            'loaRemovesQualifications' => $group->loa_removes_qualifications,
            'tours' => $tours
                ->map(fn (Tour $tour): array => [
                    'id' => $tour->id,
                    'name' => $tour->name,
                    'active' => $tour->active,
                ])->values()->all(),
        ];
    }

    /**
     * Officer edit to the Group's Overview (#191) — inline About Us text and the
     * curated banner selection. Authorization and the field whitelist both live in
     * the Form Request (the GroupPolicy → `can`-prop convention for Groups).
     */
    public function update(UpdateGroupRequest $request, Group $group): RedirectResponse
    {
        $group->update($request->validated());

        return back();
    }

    /**
     * The Group's leadership at a glance, as Legacy's Who's Who › Executive page lists it
     * (#1238): one entry per Position of a living member, labelled with the Position's own
     * text (`position`, not translated). Entries follow each Position's place in Legacy's
     * list ({@see GroupMember::positionList()}), then a Position given in v2, A–Z by surname.
     * A role alone puts nobody on the card.
     *
     * Only a Group with an Executive list (a Position with a place from Legacy's
     * `<symbol>Exec`, a top-level committee) is listed by Position. Any other Group, such as
     * a Legacy sub-committee, lists its Chairs, as Legacy does (#1253): there Position is
     * free text that often names a Friends group or a trip, not a post. Each Chair shows
     * their Position (`position`) or, without one, the Chair role (`role`, translated on the
     * page), A–Z by surname. Names link through to profiles on the page; departed members
     * are excluded.
     *
     * The org root is the exception: it carries no Chair. Its leadership is the
     * executive — the super-tier President and Vice-Presidents — so on the root we
     * surface those instead {@see executiveLeadership}. (The model has a flat super_tier
     * flag, not distinct President/VP titles, so all three read "Executive".) A root
     * with no executives falls through to the ordinary list.
     *
     * @return list<array{role: ?string, position: ?string, member_id: int, name: string}>
     */
    private function leadership(Group $group): array
    {
        if ($group->isRoot()) {
            $executive = $this->executiveLeadership();

            if ($executive !== []) {
                return $executive;
            }
        }

        $living = $group->memberships
            ->whereNotIn('status', [MembershipStatus::Resigned, MembershipStatus::Deceased]);

        // Positions lead only where Legacy kept an Executive list (#1238, #1253).
        if ($living->contains(fn (GroupMember $membership) => array_filter($membership->position_orders ?? [], fn (?int $order) => $order !== null) !== [])) {
            return $living
                ->flatMap(fn (GroupMember $membership) => array_map(
                    fn (array $entry) => [...$entry, 'membership' => $membership],
                    $membership->positionList(),
                ))
                ->sortBy([
                    fn (array $a, array $b) => ($a['order'] ?? PHP_INT_MAX) <=> ($b['order'] ?? PHP_INT_MAX),
                    fn (array $a, array $b) => self::surnameOrder($a['membership'], $b['membership']),
                ])
                ->map(fn (array $entry) => self::leadershipEntry($entry['membership']->member, null, $entry['position']))
                ->values()
                ->all();
        }

        return $living
            ->filter(fn (GroupMember $membership) => $membership->roles->contains(fn (GroupMemberRole $role) => $role->role === Role::Chair))
            ->sort(self::surnameOrder(...))
            ->map(fn (GroupMember $membership) => self::leadershipEntry(
                $membership->member,
                Role::Chair->value,
                $membership->position === null || trim($membership->position) === '' ? null : $membership->position,
            ))
            ->values()
            ->all();
    }

    /** A–Z by surname, then first name. */
    private static function surnameOrder(GroupMember $a, GroupMember $b): int
    {
        return [$a->member->last_name, $a->member->first_name] <=> [$b->member->last_name, $b->member->first_name];
    }

    /**
     * One row of the Leadership card: a Position's text, or a role key to translate.
     *
     * @return array{role: ?string, position: ?string, member_id: int, name: string}
     */
    private static function leadershipEntry(Member $member, ?string $role, ?string $position = null): array
    {
        return [
            'role' => $role,
            'position' => $position,
            'member_id' => $member->id,
            'name' => $member->fullName(),
        ];
    }

    /**
     * The root DMV Group's leadership: its super-tier executives (President / VPs),
     * surfaced by org authority since they carry no per-Group role row — and no
     * membership row either: root membership is derived from Category, never stored
     * (ADR-0036 §9), so the executives are read off the Members themselves. Departed
     * (unlisted) members are excluded and entries are ordered by surname for a stable
     * list. The synthetic `executive` role resolves to a label via `group.role.executive`.
     *
     * @return list<array{role: string, position: null, member_id: int, name: string}>
     */
    private function executiveLeadership(): array
    {
        return Member::query()
            ->inDirectory()
            ->where('super_tier', true)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get()
            ->map(fn (Member $member) => self::leadershipEntry($member, 'executive'))
            ->all();
    }

    /**
     * The Group's roster — the Group-scoped Directory surface (#189). Each living
     * member, A–Z by surname, carrying their within-Group role(s) and standing on
     * top of the centralized {@see MemberResource} payload, so contact PII stays
     * gated behind `viewContact` (ADR-0017) per row and is never hand-built here.
     *
     * Default visibility hides the departed (Resigned / Deceased); Inactive still
     * shows. An officer may flip the "show past members" toggle (`?past=1`) to reveal
     * Resigned so a resigned member can be found and reinstated; Deceased never
     * appears for anyone (#192). The toggle is ignored for a non-officer.
     *
     * Each row carries its membership id and leave window so the officer CRUD can
     * target it, plus a `can_hard_remove` hint — true only when the viewer manages
     * the roster and the membership has no dependent records (the added-in-error
     * case). These extra keys are inert for an ordinary member.
     *
     * The root DMV Group's roster is the Directory ({@see rootRoster}): its membership
     * is derived from Category and never stored (ADR-0020 §B, ADR-0036 §9).
     *
     * @return list<array<string, mixed>>
     */
    private function roster(Request $request, Group $group): array
    {
        if ($group->isRoot()) {
            return $this->rootRoster($request);
        }

        // Eager-load what `viewContact` traverses — each member's memberships (with
        // their Group and roles) so the gate resolves in memory — plus the viewer's
        // roles once, mirroring MemberController::show.
        $group->loadMissing([
            'memberships.member.memberships.group',
            'memberships.member.memberships.roles',
        ]);
        $request->user()?->loadMissing('memberships.roles');

        $canManage = $this->managesRoster($request, $group);

        $viewsDonations = DonorRoster::viewsDonations($request->user(), $group);
        if ($viewsDonations) {
            $group->loadMissing('memberships.donations');
        }

        // Deceased is always hidden; Resigned only when an officer asks to see past
        // members. A non-officer can never reveal Resigned, whatever the query says.
        $hidden = $canManage && $request->boolean('past')
            ? [MembershipStatus::Deceased]
            : [MembershipStatus::Resigned, MembershipStatus::Deceased];

        return $group->memberships
            ->whereNotIn('status', $hidden)
            // A–Z by surname, breaking ties on given name (a space sorts ahead of
            // any letter, so "Smith" precedes "Smithson").
            ->sortBy(fn (GroupMember $membership) => $membership->member->surnameKey())
            ->map(fn (GroupMember $membership) => [
                ...(new MemberResource($membership->member))->resolve($request),
                // The member's role badge(s) and standing within *this* Group — the
                // two Group-specific additions over the shared Directory row.
                'group_roles' => $membership->roles
                    ->map(fn (GroupMemberRole $role) => $role->role->value)
                    ->values()
                    ->all(),
                'group_standing' => $membership->status->value,
                // The free-text Position (#1004), shown beside the roles.
                'position' => $membership->position,
                // Officer CRUD targeting + the leave window for the change-standing
                // editor. The hard-remove affordance is offered only for a membership
                // with no dependent records — anything else must be resigned.
                'membership_id' => $membership->id,
                'loa_start' => $membership->loa_start?->toDateString(),
                'loa_end' => $membership->loa_end?->toDateString(),
                'can_hard_remove' => $canManage && $membership->roles->isEmpty(),
                // Remove a Donor's case for the confirmation (#1211): the person, or only the
                // membership. UI hint only; the action decides again on delete.
                'donor_removal' => $canManage && $membership->roles->isEmpty()
                    ? DonorRoster::removal($request->user(), $group, $membership)
                    : null,
                ...($viewsDonations ? DonorRoster::donationColumns($membership) : []),
                // The Edit donor dialog's fields (#1210), or null when the viewer may not edit
                // this Donor. UI hint only; UpdateDonorRequest re-checks.
                'donor_fields' => $canManage ? DonorRoster::fields($request->user(), $group, $membership) : null,
                // The fields the dialog shows read-only: email and membership number once the
                // Donor has signed in. UI hint only; UpdateDonorRequest refuses them.
                'donor_locked' => $canManage ? DonorRoster::lockedFields($membership) : [],
            ])
            ->values()
            ->all();
    }

    /**
     * The root DMV Group's Roster tab: the Directory, in the roster's row shape. Listed
     * Members A–Z by surname ({@see Member::scopeInDirectory()}), each carrying no in-Group
     * role and a standing read off their Category — on leave for LOA, Full otherwise — with
     * the officer-CRUD keys inert: there is no membership row to target, and none can be
     * added ({@see managesRoster}). Contact PII stays gated per row by the MemberResource.
     *
     * @return list<array<string, mixed>>
     */
    private function rootRoster(Request $request): array
    {
        $request->user()?->loadMissing('memberships.roles');

        return Member::query()
            ->inDirectory()
            ->with(['memberships.group', 'memberships.roles'])
            ->get()
            ->sortBy(fn (Member $member) => $member->surnameKey())
            ->map(fn (Member $member) => [
                ...(new MemberResource($member))->resolve($request),
                'group_roles' => [],
                'group_standing' => $member->category === Category::Loa
                    ? MembershipStatus::Loa->value
                    : MembershipStatus::Full->value,
                'position' => null,
                'membership_id' => null,
                'loa_start' => null,
                'loa_end' => null,
                'can_hard_remove' => false,
            ])
            ->values()
            ->all();
    }

    /**
     * Whether the viewer manages this Group's roster — the `can.manageRoster` hint and the
     * officer-CRUD scaffolding's gate. Never on the root DMV Group: its membership is derived
     * from Category and no row can be stored there (ADR-0036 §9), so there is nothing to
     * manage — for the super-tier too, which is why the root check sits outside the Gate
     * verdict (the super-tier short-circuit would grant it). StoreGroupMemberRequest refuses
     * the write the same way.
     */
    private function managesRoster(Request $request, Group $group): bool
    {
        return ! $group->isRoot()
            && $request->user()->can('create', [GroupMember::class, $group]);
    }

    /**
     * The Email control's hand-pick pool (#551, ADR-0024 §6) — the Group's roster in
     * present standing, sent on every section so "Pick people…" has rows wherever the
     * strip's Email control opens. A slim row per living member: identity, photo, and
     * within-Group standing, never an address. Deceased and Resigned are excluded (the
     * departed are not addressable); Inactive stays, matching the roster's default view.
     *
     * Built from the memberships already eager-loaded for the page, so it adds no query,
     * and it skips the per-row contact gating the Roster tab's {@see roster} pays for —
     * the pool is a standing hint the server re-resolves at send time, not a contact list.
     *
     * @return list<array{id: int, first_name: string, last_name: string, photo: string|null, standing: string}>
     */
    private function emailRoster(Group $group, Member $viewer): array
    {
        return $group->memberships
            ->whereNotIn('status', [MembershipStatus::Resigned, MembershipStatus::Deceased])
            ->sortBy(fn (GroupMember $membership) => $membership->member->surnameKey())
            ->map(fn (GroupMember $membership) => [
                'id' => $membership->member->id,
                'first_name' => $membership->member->first_name,
                'last_name' => $membership->member->last_name,
                'photo' => $membership->member->photoUrlFor($viewer),
                'standing' => $membership->status->value,
            ])
            ->values()
            ->all();
    }

    /**
     * The Roster tab's officer-CRUD scaffolding (#192) — withheld from a non-officer.
     * `candidates` is every Member not already in the Group (the add-member search
     * source, id + name only, no contact PII); `assignableRoles` is the Group's
     * capability-valid role set (a role whose backing capability is off is never
     * offered); `showingPast` echoes whether Resigned members are currently revealed.
     *
     * @return array{candidates: list<array{id: int, first_name: string, last_name: string}>, assignableRoles: list<string>, showingPast: bool}
     */
    private function rosterMeta(Request $request, Group $group): array
    {
        if (! $this->managesRoster($request, $group)) {
            return ['candidates' => [], 'assignableRoles' => [], 'showingPast' => false];
        }

        $existing = $group->memberships->pluck('member_id')->all();

        $candidates = Member::query()
            ->whereNotIn('id', $existing)
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name'])
            ->map(fn (Member $member) => [
                'id' => $member->id,
                'first_name' => $member->first_name,
                'last_name' => $member->last_name,
            ])
            ->all();

        $assignableRoles = collect(Role::cases())
            ->filter(fn (Role $role) => $role->requiredCapability() === null || $group->{$role->requiredCapability()})
            ->map(fn (Role $role) => $role->value)
            ->values()
            ->all();

        return [
            'candidates' => $candidates,
            'assignableRoles' => $assignableRoles,
            'showingPast' => $request->boolean('past'),
        ];
    }

    /**
     * The Group's meetings (#190, #193) — each carrying its location, optional
     * video link, the agenda / minutes / report links, its published/hidden state,
     * and per-meeting `can` management hints.
     *
     * Ordered the way the page is read, not the way the rows were written:
     * **upcoming first, soonest at the top** — the "when do we next meet" answer a
     * member opens the tab for — then the **past, most recent first**, which is
     * how an archive is browsed. `is_upcoming` marks the split so the client can
     * head the two blocks; the boundary is the request's own clock.
     *
     * The published/hidden flag is respected: an ordinary member sees published
     * meetings only, while an officer (Secretary / Chair / super-tier) sees drafts
     * too, so they can finish and publish them. Management authority is Group-scoped
     * — identical for every meeting in the Group — so it is resolved once.
     *
     * Behind the `meetings` flag (#1193, ADR-0044 §3) each meeting also carries its Group and
     * `can.publish` / `unpublish` / `viewFiles`; its papers only past `viewFiles`, and its
     * Participant entries only for managers.
     *
     * @return list<array<string, mixed>>
     */
    private function meetings(Request $request, Group $group): array
    {
        $canManage = $request->user()->can('create', [Meeting::class, $group]);
        $flagOn = Meetings::isOnFor($request->user());
        $now = CarbonImmutable::now();

        $meetings = $group->meetings()
            ->unless(
                $canManage,
                fn (Builder $query) => $query->published(),
            )
            ->with(match (true) {
                $flagOn && $canManage => ['links', 'files', 'participants.group', 'participants.member'],
                $flagOn => ['links', 'files'],
                default => ['links'],
            })
            ->orderBy('held_at')
            ->get();

        // Chronological out of the database, then split: the upcoming block keeps
        // that ascending order (next meeting first), the past block is reversed
        // (most recent first).
        [$upcoming, $past] = $meetings->partition(
            fn (Meeting $meeting) => $meeting->held_at->greaterThanOrEqualTo($now),
        );

        // `values()` before mapping: partition and concat both carry the original
        // keys through, and a non-zero-indexed array would serialize as a JSON
        // object instead of the list the client iterates.
        $ordered = $upcoming->concat($past->reverse())->values();

        if (! $flagOn) {
            return $ordered->map(fn (Meeting $meeting) => [
                ...$this->meetingSummary($meeting, $now),
                ...$this->meetingPapers($meeting),
                // Group-scoped, so equal for every meeting — the `$canManage`
                // resolved once above drives both edit and delete affordances.
                'can' => [
                    'update' => $canManage,
                    'delete' => $canManage,
                ],
            ])->all();
        }

        // Behind the `meetings` flag (ADR-0044 §3): every signed-in Member gets the list, but the
        // papers (description, video link, links) ride only for those the MeetingPolicy's
        // `viewFiles` opens them to — whoever manages the Group (the super-tier included), and a
        // published meeting's Participants, resolved for the whole list in one query.
        $participantOf = $canManage
            ? collect()
            : MeetingParticipants::idsAmong($ordered->where('is_published', true), $request->user())->flip();

        return $ordered->map(function (Meeting $meeting) use ($canManage, $participantOf, $group, $now) {
            $viewFiles = $canManage || ($meeting->is_published && $participantOf->has($meeting->id));

            return [
                ...$this->meetingSummary($meeting, $now),
                'group' => ['name' => $group->name, 'slug' => $group->slug],
                ...($viewFiles ? $this->meetingPapers($meeting, withFiles: true) : []),
                // The Participant entries, for the edit dialog — managers only.
                ...($canManage ? ['participants' => $meeting->participants
                    ->map(fn (MeetingParticipant $entry) => [
                        'type' => $entry->type->value,
                        'id' => $entry->type === ParticipantType::Member ? $entry->member_id : $entry->group_id,
                        'label' => MeetingParticipants::label($entry),
                    ])
                    ->values()
                    ->all()] : []),
                // UI hints only; the Form Requests re-check. Group-scoped bar delete and the
                // publish pair, which follow the meeting's own state.
                'can' => [
                    'update' => $canManage,
                    'delete' => $canManage && ! $meeting->is_published,
                    'publish' => $canManage && ! $meeting->is_published,
                    'unpublish' => $canManage && $meeting->is_published,
                    'copy' => $canManage,
                    'viewFiles' => $viewFiles,
                ],
            ];
        })->all();
    }

    /**
     * What any viewer of the Meetings list gets for one meeting.
     *
     * @return array<string, mixed>
     */
    private function meetingSummary(Meeting $meeting, CarbonImmutable $now): array
    {
        return [
            'id' => $meeting->id,
            'title' => $meeting->title,
            'held_at' => $meeting->held_at->toIso8601String(),
            // Which block this meeting belongs to. Resolved server-side against
            // one clock, so the two blocks can never overlap or leave a gap.
            'is_upcoming' => $meeting->held_at->greaterThanOrEqualTo($now),
            'location' => $meeting->location,
            'is_published' => $meeting->is_published,
        ];
    }

    /**
     * A meeting's papers: its description, video link and links, and behind the `meetings` flag
     * its files (#1195), agenda first, then minutes, then reports in upload order. Behind the flag
     * these ride only for a viewer the MeetingPolicy's `viewFiles` opens them to (ADR-0044 §3).
     *
     * @return array<string, mixed>
     */
    private function meetingPapers(Meeting $meeting, bool $withFiles = false): array
    {
        return [
            'description' => $meeting->description,
            'video_url' => $meeting->video_url,
            'links' => $meeting->links
                ->map(fn (MeetingLink $link) => [
                    'kind' => $link->kind->value,
                    'url' => $link->url,
                ])
                ->all(),
            ...($withFiles ? ['files' => $meeting->files
                ->sortBy([
                    fn (MeetingFile $a, MeetingFile $b) => $a->kind->order() <=> $b->kind->order(),
                    ['id', 'asc'],
                ])
                ->map(fn (MeetingFile $file) => [
                    'id' => $file->id,
                    'kind' => $file->kind->value,
                    'name' => $file->name,
                    'filename' => $file->original_filename,
                    'href' => route('meeting-files.download', $file, absolute: false),
                    'is_link' => $file->url !== null,
                ])
                ->values()
                ->all()] : []),
        ];
    }

    /**
     * The Group's Hours tab (#408, PRD #406, ADR-0022 §2) — the read surface of the entry
     * pass. Two parts, both scoped to the viewer alone: their own records for this Group,
     * and the two-month entry state.
     *
     * The tab shows the viewer **their own** hours and nobody else's, here or anywhere —
     * per-Member hours feed service awards and legacy has never shown them to a peer
     * (ADR-0022 §4). The records list carries the scheduled / extra / total split (what the
     * app counted vs. what they told it) plus the extra-interactions visitor count (ADR-0023
     * §6, outside the total), newest month first. The two entry months (current and previous,
     * on the org wall clock) each carry the extra hours and interactions already on file and
     * when they were last touched, so a Member does not double-count. Whether the entry form
     * renders at all is the separate `can.enterHours` hint.
     *
     * @return array{records: list<array<string, mixed>>, months: list<array<string, mixed>>}
     */
    private function hours(Request $request, Group $group): array
    {
        $records = HoursRecord::query()
            ->where('member_id', $request->user()->getKey())
            ->where('group_id', $group->getKey())
            ->orderByDesc('year_month')
            ->get();

        return [
            'records' => $records
                ->map(fn (HoursRecord $record) => [
                    'year_month' => $record->year_month,
                    'month' => $this->monthStart($record->year_month),
                    'scheduled_hours' => $record->scheduled_hours,
                    'extra_hours' => $record->extra_hours,
                    'total_hours' => $record->total_hours,
                    // Visitors served outside a Shift (ADR-0023 §6) — outside total_hours.
                    'extra_interactions' => $record->extra_interactions,
                    'updated_at' => $record->updated_at?->toIso8601String(),
                ])
                ->all(),
            'months' => collect(OrgTime::entryMonths())
                ->map(function (string $yearMonth) use ($records) {
                    // The additive base is the no-meeting row (the sentinel) — meeting-hours
                    // rows, when the importer lands them, do not feed the entry form.
                    $onFile = $records->first(fn (HoursRecord $record) => $record->year_month === $yearMonth
                        && $record->meeting_id === HoursRecord::NO_MEETING);

                    return [
                        'year_month' => $yearMonth,
                        'month' => $this->monthStart($yearMonth),
                        'extra_hours' => $onFile?->extra_hours ?? 0,
                        // The additive base for the interactions field, alongside the hours one.
                        'extra_interactions' => $onFile?->extra_interactions ?? 0,
                        'updated_at' => $onFile?->updated_at?->toIso8601String(),
                    ];
                })
                ->all(),
        ];
    }

    /**
     * The first day of a `YYYYMM` bucket as an ISO date, on the org wall clock — the value
     * the Hours tab formats into a localized month name. Resolved in the org zone so the
     * month never slips a day across the UTC boundary.
     */
    private function monthStart(string $yearMonth): string
    {
        return CarbonImmutable::createFromFormat('Ym', $yearMonth, config('app.org_timezone'))
            ->startOfMonth()
            ->toDateString();
    }

    /**
     * The Group's Scheduling section (#353, PRD #352, ADR-0021 §1) — the read surface.
     * Returns the viewer's visible Schedules, plus the one opened by permalink if any.
     *
     * Each Schedule is filtered through the SchedulePolicy's per-Schedule `view`, so a
     * draft surfaces only to the Group's schedule admins while a published one follows
     * the Group's listing visibility.
     *
     * The list holds current and upcoming Schedules only, soonest first (ADR-0037 §4). A
     * Past Schedule (ended before today) leaves it for everyone. The Group's Chair,
     * Statistician or Scheduler (and the super-tier) may ask for the past list with
     * `?past=1`: Past Schedules only, newest end date first. Anyone else who sends
     * `?past=1` gets the normal list, like the Roster's officer-only toggle.
     *
     * Navigation has two outcomes and no data-dependent branch. A permalink
     * (`$schedule` bound) opens that Schedule after the same `view` check, past or not;
     * the bare section URL always shows the list. The section behaves like every other
     * section tab — an index, from which a reader picks.
     *
     * @return array{schedules: list<array<string, mixed>>, showing_past: bool, open: array<string, mixed>|null, roster: list<array<string, mixed>>, shift_kinds: list<array<string, mixed>>, mine: list<array<string, mixed>>}
     */
    private function scheduling(Request $request, Group $group, ?Schedule $schedule): array
    {
        $user = $request->user();
        $today = OrgTime::today();

        // A permalink opens the addressed Schedule — but only if it belongs to this
        // Group and the viewer may read it. 404 (not 403) so an unreadable draft or a
        // cross-Group id never confirms the Schedule exists. The owning Group is set on
        // the relation so the policy's read check never lazy-loads under strict mode.
        if ($schedule !== null) {
            abort_unless($schedule->group_id === $group->id, 404);
            $schedule->setRelation('group', $group);
            abort_unless($user->can('view', $schedule), 404);

            return [
                'schedules' => [],
                'showing_past' => false,
                'open' => $this->scheduleDetail($request, $schedule),
                'roster' => $this->assignmentRoster($request, $group),
                'shift_kinds' => $this->shiftKinds($request, $group, $schedule),
                'audience_choices' => $this->audienceChoices($request, $group, $schedule),
                // The Group's active Objects for the write / take / place pickers (#586, ADR-0026
                // §3) — id and name, in picker order. Present on the opened Schedule for every
                // reader; the picker itself renders only when the list is non-empty and only on the
                // flows that reserve Objects.
                'objects' => $this->pickerObjects($group),
                'booking_options' => BookingPayloads::options($request->user(), $group, 'create'),
                'booking_change_options' => BookingPayloads::options($request->user(), $group, 'change'),
                // The outstanding-shifts panel rides on the tab regardless of which Schedule is
                // open — it crosses Schedules, so it is not the opened Schedule's concern (#449).
                'mine' => $this->mine($request, $group),
            ];
        }

        // The viewer's visible Schedules — a draft only for a schedule admin, a
        // published one within the Group's listing audience. `group` is eager-set so
        // the per-Schedule policy check never lazy-loads under strict mode.
        $visible = $group->schedules()
            ->orderBy('starts_on')
            ->get()
            ->each(fn (Schedule $candidate) => $candidate->setRelation('group', $group))
            ->filter(fn (Schedule $candidate) => $user->can('view', $candidate));

        // The list: current and upcoming, soonest range first. The past list (an officer's
        // `?past=1`, ADR-0037 §4) holds Past Schedules only, most recently ended first —
        // an archive is browsed newest-first. Anyone else's `?past=1` is ignored.
        $showingPast = $request->boolean('past') && $user->can('viewPast', [Schedule::class, $group]);
        [$current, $past] = $visible->partition(fn (Schedule $candidate) => $candidate->isCurrent($today));

        return [
            'schedules' => ($showingPast ? $past->sortByDesc('ends_on') : $current)
                ->values()
                ->map(fn (Schedule $candidate) => [
                    'id' => $candidate->id,
                    'name' => $candidate->name,
                    'starts_on' => $candidate->starts_on->toDateString(),
                    'ends_on' => $candidate->ends_on->toDateString(),
                    'state' => $candidate->state->value,
                    // A month's group-tour Schedule (#795, ADR-0032 §4), which holds Bookings only.
                    'is_group_tour' => $candidate->isGroupTour(),
                    'url' => route('groups.scheduling.show', ['group' => $group->slug, 'schedule' => $candidate->id]),
                    'can' => $this->scheduleAuthoring($request, $candidate),
                ])
                ->all(),
            'showing_past' => $showingPast,
            'open' => null,
            // The picker's roster and the kind vocabulary are concerns of an opened
            // Schedule's authoring only; the list view shows no Shift form and so needs
            // neither.
            'roster' => [],
            'shift_kinds' => [],
            'audience_choices' => null,
            'objects' => [],
            // The Booking form's pickers (#795), for a Booker on the list as on an opened Schedule:
            // the month's first Booking creates its Schedule, so the add starts from the list.
            'booking_options' => BookingPayloads::options($request->user(), $group, 'create'),
            'booking_change_options' => BookingPayloads::options($request->user(), $group, 'change'),
            // The outstanding-shifts panel rides on the list view too — a volunteer landing on
            // the bare section URL sees what they still owe without opening any Schedule (#449).
            'mine' => $this->mine($request, $group),
        ];
    }

    /**
     * The viewer's own outstanding-shifts panel (#449, PRD #443, ADR-0023 §5) — "my Sign-ups on
     * this Group". Two sets, both the viewer's own: **upcoming** Shifts (still ahead, whatever
     * their count), and **outstanding** past Shifts inside the 28-day window still owed a number
     * ({@see SignUp::scopeOutstandingFor}). On the one page load after a save, the seat just saved
     * stays too (#668, {@see SignUp::JUST_SAVED_FLASH}), so a first save shows its summary
     * here rather than dropping out with no feedback. It is **date-ranged, so it crosses Schedules** — a
     * three-week-old Shift on last month's Schedule is a different page the Agenda alone strands,
     * and this is the one surface that reaches it.
     *
     * Present in every Group that runs scheduling (#865). Where the Group collects no count, such
     * as Reception, nothing is owed after a Shift, so the list is the upcoming set only. The list
     * is the viewer's own seats and no one else's, ordered by Shift start. It is returned as a flat
     * list; **empty means no panel** — a viewer who owes nothing and holds no upcoming
     * seat, and a reader with no Sign-ups here at all, both get an empty list and the tab renders
     * no panel. Each entry is the shared {@see shiftPayload} the ShiftCard reads, carrying `canManage:
     * false` — the volunteer files from here through the same PATCH seam as the Agenda; the Officer's
     * correction is a separate surface (#450).
     *
     * @return list<array<string, mixed>>
     */
    private function mine(Request $request, Group $group): array
    {
        $viewer = $request->user();
        $now = CarbonImmutable::now();
        $collectsCount = $group->collects_visitor_count;

        // The seats post-shift saves just wrote (#668). Remembered for the next save, so two saves
        // in a row keep both seats; any other page load clears it.
        $justSaved = $request->session()->get(SignUp::JUST_SAVED_FLASH, []);
        $request->session()->put(SignUp::SHOWN_SAVED_KEY, $justSaved);

        return SignUp::query()
            ->where('member_id', $viewer->getKey())
            ->whereHas('shift.schedule', fn (Builder $query) => $query->where('group_id', $group->id))
            ->where(fn (Builder $query) => $query
                // Upcoming — a seat still ahead of the viewer, whatever it does or does not record.
                ->whereHas('shift', fn (Builder $shift) => $shift->where('ends_at', '>=', $now))
                // Only a Group that collects a count owes anything after the Shift (#865).
                ->when($collectsCount, fn (Builder $query) => $query
                    // Or outstanding — a past Shift inside the window still owed a number.
                    ->orWhere(fn (Builder $outstanding) => $outstanding->outstandingFor($viewer))
                    // Or just saved (#668) — the seats post-shift saves wrote, for the page load
                    // after them, so a first save shows its summary here instead of dropping out.
                    ->orWhereIn('id', $justSaved)))
            ->with([
                'shift.audienceGroups',
                'shift.kind.tours',
                'shift.booking.tour',
                'shift.booking.bookingType',
                'shift.schedule.group',
                'shift.signUps.tour',
                'shift.signUps.member.memberships.group',
                'shift.signUps.member.memberships.roles',
                'shift.signUps.objects',
                'shift.signUps.lastEditedBy',
            ])
            ->get()
            ->sortBy(fn (SignUp $signUp) => $signUp->shift->starts_at)
            ->map(fn (SignUp $signUp) => $this->shiftPayload($request, $signUp->shift, canManage: false))
            ->values()
            ->all();
    }

    /**
     * One Schedule's detail payload — the read view. Its name, range, state, the
     * as-authored description, the viewer's per-Schedule authoring hints, and the
     * Agenda's Shifts (#355). The Agenda's day-grouping is done client-side on the org
     * wall clock (a pure module the Calendar will share), so the payload ships a flat,
     * start-ordered Shift list and lets the reader's view decide the shape.
     *
     * @return array<string, mixed>
     */
    private function scheduleDetail(Request $request, Schedule $schedule): array
    {
        $today = OrgTime::today();

        return [
            'id' => $schedule->id,
            'name' => $schedule->name,
            'starts_on' => $schedule->starts_on->toDateString(),
            'ends_on' => $schedule->ends_on->toDateString(),
            // Today on the org wall clock, for the Calendar's today marker (#697, #782).
            'today' => $today->toDateString(),
            // The day both views open at (#697): today for a current Schedule that began
            // before today, so a reader lands on what is still ahead; the first day for an
            // upcoming or past Schedule. The Agenda folds earlier days behind a link.
            'opens_on' => $schedule->isCurrent($today) && $schedule->starts_on->lessThan($today)
                ? $today->toDateString()
                : $schedule->starts_on->toDateString(),
            'state' => $schedule->state->value,
            'description' => $schedule->description,
            // A month's group-tour Schedule (#795, ADR-0032 §4): its Shifts come from Bookings, so
            // the Shift authoring controls do not render on it.
            'is_group_tour' => $schedule->isGroupTour(),
            'can' => [
                ...$this->scheduleAuthoring($request, $schedule),
                // Whether this viewer may email the Schedule's Sign-ups (#513, ADR-0024 §6.4) —
                // a Chair or Scheduler of the owning Group, super-tier inheriting. One flag per
                // opened Schedule, gating the Email button on every Shift card at once, so a
                // plain member never sees a greyed button per Shift. Mirrors the resolver's
                // SignUps picker rule; the AudienceController re-checks on send regardless.
                'emailSignups' => $request->user()->isAllDmv()
                    || $request->user()->canActAs(Role::Scheduler, $schedule->group),
                // Whether this viewer may write their own Shift on this Schedule (#585, ADR-0026
                // §1) — a Member of a self-serve Group who clears both sign-up floors, on a
                // published Schedule they can read. Gates the "Write my shift" button and its
                // dialog; the Form Request re-checks `createSelfServe` on POST. False everywhere
                // self-serve is off, so Docents and Visitor Guides never see the button.
                'createSelfServe' => $request->user()->can('createSelfServe', [Shift::class, $schedule]),
            ],
            'shifts' => $this->shifts($request, $schedule),
            // Other Groups' `open` Shifts the viewer can take, in this Schedule's day range —
            // advertised, attributed, and never mixed into the own list above (#361).
            'foreign' => $this->foreignShifts($request, $schedule),
        ];
    }

    /**
     * A Schedule's Shifts for the Agenda read surface (#355, #357, ADR-0021 §2). Each Shift
     * reads as its instants (UTC on the wire, formatted on the org wall clock client-side),
     * its integer capacity, how many seats are taken, its kind name where the Group uses
     * kinds (null for Reception's shape), and the Members holding its seats.
     *
     * **Sign-up names are visible to every viewer who can read the Schedule, non-members
     * included** (ADR-0017 §6): the section is org-open, a Schedule is a roster of who is on
     * the floor, no more exposing than the Directory. Each seat is routed through the
     * centralized {@see MemberResource} so contact PII stays gated behind `viewContact` and
     * only the name tier surfaces. A seat's recorded numbers go only to a reader of the
     * Post-shift report, and its comment only where SignUpPolicy::viewComment allows
     * ({@see shiftPayload}, #652, #655).
     *
     * The viewer's own participation drives the take/drop affordance: `can.signUp` is the
     * SignUpPolicy's per-Shift verdict (false when the viewer is ineligible or the Shift is
     * full), and `signup_id` is the viewer's own seat on this Shift (null when they hold
     * none) so a drop is one click from where they signed up. Both are UI hints — the Form
     * Requests enforce every write regardless.
     *
     * Eager-loads the Shifts' Sign-ups, their Members and each Member's memberships (with
     * Group and roles) so neither the MemberResource contact gate nor the capacity/seat
     * counts lazy-load under strict mode.
     *
     * @return list<array<string, mixed>>
     */
    private function shifts(Request $request, Schedule $schedule): array
    {
        $viewer = $request->user();

        $shifts = $schedule->shifts()
            ->with(['audienceGroups', 'kind.tours', 'booking.tour', 'booking.bookingType', 'signUps.tour', 'signUps.member.memberships.group', 'signUps.member.memberships.roles', 'signUps.objects', 'signUps.lastEditedBy'])
            ->orderBy('starts_at')
            ->get()
            // The per-Shift SignUpPolicy check reads `$shift->schedule` (and its Group); set
            // it from the Schedule already in hand so it never lazy-loads under strict mode.
            ->each(fn (Shift $shift) => $shift->setRelation('schedule', $schedule));

        return $shifts
            // A schedule admin (the ShiftPolicy's edit gate) gets the officer affordances —
            // the assign button and each seat's remove target; a plain reader gets neither.
            ->map(fn (Shift $shift) => $this->shiftPayload(
                $request,
                $shift,
                $viewer->can('update', $shift),
                // A Booker places and removes on a Booking's Shift (#798, ADR-0032 §3).
                canPlace: $shift->booking !== null && $viewer->can('place', $shift->booking->setRelation('group', $schedule->group)),
            ))
            ->all();
    }

    /**
     * The other Groups' `open` and `chosen` Shifts a reader discovers on this Schedule (#361, ADR-0021
     * §Sign-up) — the foreign set. Cross-Group participation is a **read concern: a query,
     * never a relationship** (no join table, no linked-Shift row, no synchronisation). The
     * query gathers `open` Shifts on *other* Groups' published Schedules that fall in this
     * Schedule's day range (so a reader sees them beside the days they are already reading);
     * the per-viewer eligibility — can-read-that-Schedule and both sign-up floors — is the
     * SignUpPolicy's own `create` verdict, so the set is exactly "open *to you*". A Private
     * Group's Shift stays as invisible as the Group itself, and a viewer the floors bar sees
     * none.
     *
     * Foreign Shifts carry **no authoring affordances** for anyone, Scheduler included: they
     * are mapped with `canManage: false`, so no assign button and no seat-removal target
     * appears — a Scheduler cannot edit another Group's data from her own Group's page. Each
     * is attributed to its owning Group by name.
     *
     * @return list<array<string, mixed>>
     */
    private function foreignShifts(Request $request, Schedule $schedule): array
    {
        $viewer = $request->user();
        $rangeStart = CarbonImmutable::instance($schedule->starts_on)->startOfDay();
        $rangeEnd = CarbonImmutable::instance($schedule->ends_on)->endOfDay();

        $candidates = Shift::query()
            // `chosen` rides with `open` (#1012); the policy filter below keeps only the
            // Shifts whose chosen Groups include the viewer.
            ->whereIn('audience', [ShiftAudience::Open, ShiftAudience::Chosen])
            ->whereBetween('starts_at', [$rangeStart, $rangeEnd])
            ->whereHas('schedule', fn (Builder $query) => $query
                ->where('group_id', '!=', $schedule->group_id)
                ->where('state', ScheduleState::Published))
            ->with(['schedule.group', 'audienceGroups', 'kind.tours', 'booking.tour', 'booking.bookingType', 'signUps.tour', 'signUps.member.memberships.group', 'signUps.member.memberships.roles', 'signUps.objects', 'signUps.lastEditedBy'])
            ->orderBy('starts_at')
            ->get();

        return $candidates
            // "Open to you" is the SignUpPolicy's own eligibility: the viewer can read that
            // Group's Schedule (a Private Group discloses nothing to a non-member) and clears
            // both floors. Resolved per row against the eager-loaded Schedule and Group.
            ->filter(fn (Shift $shift) => $viewer->can('create', [SignUp::class, $shift]))
            // Never any authoring affordance on a foreign Shift, and attributed to its owner.
            ->map(fn (Shift $shift) => [
                ...$this->shiftPayload($request, $shift, canManage: false),
                'group_name' => $shift->schedule->group->name,
            ])
            ->values()
            ->all();
    }

    /**
     * One Shift's read payload, shared by the owning-Group Agenda and the foreign set (#357,
     * #359, #361, #450). `$canManage` is the schedule-admin verdict for *this* Shift: it reveals
     * the officer affordances — each seat's Sign-up id (the removal and correction target), a
     * `can_record` verdict on every seat for officer correction (#450, #653), and the `assign`
     * button — and is always false for a foreign Shift, which carries no authoring affordances
     * for anyone. It is also false in My sign-ups, so officer correction lives in the Agenda.
     *
     * Sign-up names are visible to every reader who can read the Schedule (ADR-0017 §6),
     * routed through {@see MemberResource} so contact PII stays gated. `signup_id` is the
     * viewer's own seat for a one-click drop; `can.signUp` is the SignUpPolicy verdict folded
     * with a free seat, so the take button shows only where a Sign-up would land.
     *
     * @return array<string, mixed>
     */
    private function shiftPayload(Request $request, Shift $shift, bool $canManage, bool $canPlace = false): array
    {
        // Who places and removes Members here (#798): a schedule admin, or a Booker on a Booking's
        // Shift. It reveals the assign button, each seat's id and the placement Tour list, but not
        // Shift authoring or officer correction, which stay the schedule admin's.
        $canPlace = $canManage || $canPlace;

        $viewer = $request->user();
        $taken = $shift->signUps->count();
        $ownSignUp = $shift->signUps->firstWhere('member_id', $viewer->getKey());

        // Who reads the Post-shift report (#652, ADR-0023 §5 amendment): every Member holding a
        // seat on this Shift, and a schedule admin, on a Group that collects a visitor count.
        // Co-volunteers see each other's numbers so a double count is visible to the people who
        // made it. A reader with no seat and no admin role gets no seat numbers at all. A Shift on
        // a later date has no report yet, for anyone (#772): nobody records before its window.
        // A Booking's Shift has none either (#1254): a group tour's visitors are the Booking's.
        $offered = $shift->toursOffered();
        $givable = $viewer->toursGivableOn($shift);

        $readsReport = $shift->schedule->group->collects_visitor_count
            && ! $shift->isBooking()
            && ! $shift->isAfterToday()
            && ($canManage || $ownSignUp !== null);

        return [
            'id' => $shift->id,
            'starts_at' => $shift->starts_at->toIso8601String(),
            'ends_at' => $shift->ends_at->toIso8601String(),
            'capacity' => $shift->capacity,
            'taken' => $taken,
            'kind' => $shift->kind?->name,
            // How a take on this Shift settles its Tour (#790, #803, ADR-0033 §2): `fill` when the
            // viewer may give at most one of the kind's active Tours (no question asked; the server
            // fills it in), `pick` when they may give several (the take dialog asks), null on a
            // kind with none. `tours` lists the ones this viewer may give, in the Group's order —
            // the picker's options. UI hints; StoreSignUpRequest re-checks.
            'tour_choice' => match (true) {
                $offered->isEmpty() => null,
                $givable->count() <= 1 => 'fill',
                default => 'pick',
            },
            'tours' => $givable
                ->map(fn (Tour $tour) => ['id' => $tour->id, 'name' => $tour->name])
                ->all(),
            // Every active Tour of the kind (#791, ADR-0033 §6), for a schedule admin only: the
            // placement and change-Tour pickers, which need no qualification. Empty otherwise.
            'tours_offered' => $canPlace
                ? $offered->map(fn (Tour $tour) => ['id' => $tour->id, 'name' => $tour->name])->values()->all()
                : [],
            // Whether the Shift's start has passed (#554, ADR-0021 §Sign-up), so the card hides
            // the Member's take and drop once it has — self-service closes at the start. The
            // SignUpPolicy enforces the same bound on every write regardless.
            'has_started' => $shift->hasStarted(),
            // The Shift's own authored fields the edit form round-trips: its `audience`
            // (the discovery filter) and the id of its chosen kind (null for Reception's
            // kind-less shape), so the form pre-selects both rather than guessing from the
            // display name. UI hints only — the Form Requests re-validate every write.
            'audience' => $shift->audience->value,
            // A Chosen Shift's Groups (#1012), for a schedule admin only: the card names them and
            // the edit form pre-selects them. Empty for every other reader and audience.
            'audience_groups' => $canManage
                ? $shift->audienceGroups->sortBy('name')->map(fn (Group $chosen) => ['id' => $chosen->id, 'name' => $chosen->name])->values()->all()
                : [],
            'shift_kind_id' => $shift->shift_kind_id,
            // The Booking this Shift staffs (#795, ADR-0032 §5), filtered to what the viewer may
            // read; null on every Shift but a group tour's.
            'booking' => BookingPayloads::forShift($request->user(), $shift),
            // The seated Members, names only (contact stays gated per MemberResource). A
            // schedule admin additionally gets each seat's own Sign-up id — the remove target
            // for officer removal (#359) and the correction target for officer correction (#450).
            // Each seat's recorded numbers and its `can_record` verdict go to every reader of the
            // Post-shift report (`$readsReport`, #652, #653). A plain reader never learns another
            // seat's id or numbers.
            'signups' => $shift->signUps
                ->map(function (SignUp $signUp) use ($request, $viewer, $shift, $canManage, $canPlace, $readsReport, $offered) {
                    $seat = (new MemberResource($signUp->member))->resolve($request);

                    // The Objects this seat reserves (#586, ADR-0026 §3) — named under the Member
                    // on the card, visible to every reader like the seat itself. An Archived or
                    // Unavailable Object still names its old seat, so the list carries the name
                    // as-authored regardless of status, and the status, so the owner's edit can show
                    // a kept Archived Object as a chip (it is no longer a picker option).
                    $seat['objects'] = $signUp->objects
                        ->map(fn (HandlingObject $object) => ['id' => $object->id, 'name' => $object->name, 'status' => $object->status->value])
                        ->all();

                    // The Tour this seat gives (#790, ADR-0033 §2) — named on the seat for every
                    // reader, as-authored even when retired; null on a seat that records none.
                    $seat['tour'] = $signUp->tour?->name;
                    $seat['tour_id'] = $signUp->tour_id;
                    // Whether the viewer may change this seat's Tour (#791), mirroring
                    // SignUpPolicy::changeTour (which re-checks every PATCH): a schedule admin on
                    // every seat, the seat-holder on their own until the start. Never on a Shift
                    // whose kind offers no Tours.
                    $seat['can_change_tour'] = $offered->isNotEmpty()
                        && $shift->booking === null
                        && ($canManage || ($signUp->member_id === $viewer->getKey() && ! $shift->hasStarted()));

                    // Officer removal and correction (#359, #450) — a schedule admin gets, on
                    // *every* seat, the seat's Sign-up id: the removal target and the write
                    // target for a correction.
                    if ($canPlace) {
                        $seat['signup_id'] = $signUp->id;
                    }

                    // The seat's recorded numbers, for the Post-shift report's entry (#652) and so
                    // the form pre-fills a change rather than making anyone retype. Null
                    // throughout for a seat with nothing filed yet, distinct from a recorded zero.
                    // `can_record` is the verdict that the viewer may change this entry (#653),
                    // mirroring the SignUpPolicy's `record` rule, which re-checks every PATCH: a
                    // schedule admin on every seat with no time bound, a seat-holder on their own
                    // seat once its sign-out window opens.
                    if ($readsReport) {
                        $seat['can_record'] = $canManage
                            || ($signUp->member_id === $viewer->getKey() && $shift->signOutWindowIsOpen());
                        $seat['visitor_count'] = $signUp->visitor_count;
                        $seat['extra_interaction_count'] = $signUp->extra_interaction_count;
                        $seat['visitors_france_europe'] = $signUp->visitors_france_europe;
                        $seat['visitors_quebec'] = $signUp->visitors_quebec;
                        $seat['visitors_toronto'] = $signUp->visitors_toronto;
                        $seat['visitors_rest_of_canada'] = $signUp->visitors_rest_of_canada;
                        $seat['visitors_other_countries'] = $signUp->visitors_other_countries;
                        // Who last saved these numbers and when (#654), so a volunteer sees an
                        // officer's correction. Null on a seat nobody has saved yet, or whose
                        // editor's Member row is gone.
                        $seat['last_edited'] = $signUp->last_edited_at === null || $signUp->lastEditedBy === null ? null : [
                            'name' => $signUp->lastEditedBy->fullName(),
                            'at' => $signUp->last_edited_at->toIso8601String(),
                        ];

                        // The seat's comment (#655) goes where SignUpPolicy::viewComment allows —
                        // its author and a schedule admin — asked here, not restated, so the two
                        // cannot drift (#668). A co-volunteer sees the numbers but never receives
                        // another volunteer's words. The policy reads the Group through the Shift,
                        // so set it from the Shift in hand rather than lazy-load it.
                        $signUp->setRelation('shift', $shift);

                        if ($viewer->can('viewComment', $signUp)) {
                            $seat['comment'] = $signUp->comment;
                        }
                    }

                    return $seat;
                })
                ->all(),
            // The viewer's own seat on this Shift, for a one-click drop; null if none.
            'signup_id' => $ownSignUp?->id,
            // The affordances this Shift offers the viewer. `signUp` is the self-service
            // verdict — the SignUpPolicy's floors and `audience`, plus a free seat and no seat
            // already held. `assign` is the officer verdict — the schedule-admin gate plus a
            // free seat (capacity binds the Scheduler too, no override). A full Shift shows as
            // full with neither; the write seams re-check each on POST.
            'can' => [
                'signUp' => $ownSignUp === null
                    && $taken < $shift->capacity
                    && $viewer->can('create', [SignUp::class, $shift]),
                'assign' => $canPlace && $taken < $shift->capacity,
                // The seat-holder's own way out (#798, ADR-0032 §8), mirroring SignUpPolicy
                // `delete` and `substitute`: Drop on an ordinary Shift, Substitute on a Booking's,
                // either only until the Shift starts.
                'drop' => $ownSignUp !== null && $shift->booking === null && ! $shift->hasStarted(),
                'substitute' => $ownSignUp !== null && $shift->booking !== null && ! $shift->hasStarted(),
                // The Shift authoring affordances (#356 front end). `update` is the
                // schedule-admin gate, already resolved as `$canManage`; `delete` folds in
                // the zero-Sign-ups rule (ADR-0021 §2) — a seated Shift must be emptied
                // before it can be cancelled — read from the seats already counted above.
                // Always false for a foreign Shift, which carries no authoring affordances.
                // A Booking's Shift is changed through its Booking (#795), never here.
                'update' => $canManage && $shift->booking === null,
                'delete' => $canManage && $shift->booking === null && $taken === 0,
                // Whether the viewer may change or delete this Shift as its self-serve owner
                // (#585, ADR-0026 §1) — the derived-ownership verdict: a self-serve Group, a
                // capacity-1 Shift whose only seat is theirs, not yet started. Drives the Edit
                // and Delete controls the author sees on their own card, beside take and drop;
                // the Form Requests re-check it on write. Read directly, not through the Gate,
                // so it binds super-tier too (#647). Always false on a foreign Shift (open
                // audience, never a self-serve owner's).
                'manageSelfServe' => $shift->isSelfServeOwnedBy($viewer),
                // Whether the Post-shift report section renders for this viewer (#652): the
                // same rule that sends the seat numbers above.
                'readReport' => $readsReport,
                // Whether the viewer's own seat may show the record form (#445, #652, ADR-0023
                // §5): they hold a seat here and its sign-out window has opened, five minutes
                // before the Shift ends. A schedule admin's own seat waits for the window too;
                // their any-time correction is the Change button's path (#653). The
                // SignUpPolicy re-checks every write on PATCH.
                'record' => $ownSignUp !== null && $shift->signOutWindowIsOpen(),
            ],
        ];
    }

    /**
     * The placement roster for the officer-assignment picker (#359, ADR-0021 §Sign-up) — the
     * Members a schedule admin may place on this Group's Shifts. Present only for a schedule
     * admin (the same gate that reveals a draft); an ordinary reader gets an empty list and
     * no picker.
     *
     * The list is the Group's own roster narrowed to **placeable** Members — both sign-up
     * floors satisfied ({@see Category::canSignUp()} and {@see MembershipStatus::canSignUp()})
     * — so the picker offers no seat the write seam would reject. It routes through
     * {@see MemberResource::directoryCollection()}, so it carries the name tier only and never
     * asks the contact gate per row, exactly like the Directory.
     *
     * @return list<array<string, mixed>>
     */
    private function assignmentRoster(Request $request, Group $group): array
    {
        // A Booker places on Booking Shifts (#798, ADR-0032 §3), so gets the roster too.
        if (! $request->user()->can('create', [Schedule::class, $group])
            && ! $request->user()->can('create', [Booking::class, $group])) {
            return [];
        }

        $placeable = $group->memberships()
            ->with('member')
            ->get()
            ->filter(fn (GroupMember $membership) => $membership->status->canSignUp()
                && $membership->member->category->canSignUp())
            ->map(fn (GroupMember $membership) => $membership->member)
            ->values();

        return MemberResource::directoryCollection($placeable)->resolve();
    }

    /**
     * What the Shift forms offer for a `chosen` audience (#1012, ADR-0021 §4): the active Groups
     * to pick and the saved group lists, each with its Groups' ids, so picking a list adds them
     * to the pick in the browser. Null unless the Group has the setting on and the viewer may
     * author Shifts here; the forms then offer only Group and Open.
     *
     * @return array{owner_id: int|null, groups: list<array{id: int, name: string}>, lists: list<array{id: int, name: string, group_ids: list<int>}>}|null
     */
    private function audienceChoices(Request $request, Group $group, Schedule $schedule): ?array
    {
        if (! $group->chosen_audiences || ! $request->user()->can('create', [Shift::class, $schedule])) {
            return null;
        }

        $groups = Group::query()->audienceChoices()->get(['id', 'name']);
        $active = $groups->modelKeys();

        return [
            // The owning Group, preselected when the form switches to Chosen groups. Null when the
            // owner is not itself pickable (a working group, say), so the form never seeds a Group
            // it has no tick box for and the server would reject (#1054).
            'owner_id' => in_array($group->id, $active, true) ? $group->id : null,
            'groups' => $groups->map(fn (Group $choice) => ['id' => $choice->id, 'name' => $choice->name])->all(),
            // A list keeps an archived Group; the form adds only the ones still pickable.
            'lists' => GroupList::query()->with('groups:id')->orderBy('name')->get()
                ->map(fn (GroupList $list) => [
                    'id' => $list->id,
                    'name' => $list->name,
                    'group_ids' => collect($list->groups->modelKeys())->intersect($active)->sort()->values()->all(),
                ])->all(),
        ];
    }

    /**
     * The kind vocabulary for the Shift authoring form (#356 front end, ADR-0021 §3) — the
     * Group's active {@see ShiftKind} rows, id and name, the options the kind picker offers a
     * new or edited Shift. Present only for someone who may add a Shift to the opened Schedule
     * (the same schedule-admin gate that reveals the form); a plain reader gets an empty list
     * and no picker. Only *active* kinds are offered — an inactive kind still labels the Shifts
     * already carrying it, but is no longer put on new ones ({@see ShiftKind::scopeActive}). The
     * Group's group-tour kind is left out on any Schedule but a group-tour one (#1003).
     *
     * @return list<array<string, mixed>>
     */
    private function shiftKinds(Request $request, Group $group, Schedule $schedule): array
    {
        // The picker serves both authoring paths: the Scheduler's Shift form (`create`) and a
        // self-serve Member's "Write my shift" dialog (`createSelfServe`, #585) — both offer the
        // Group's active kinds as stations. A plain reader clears neither and gets no list.
        if (! $request->user()->can('create', [Shift::class, $schedule])
            && ! $request->user()->can('createSelfServe', [Shift::class, $schedule])) {
            return [];
        }

        // The Group's group-tour kind is put on Shifts only through Bookings (#795, #796), so an
        // ordinary Schedule does not offer it (#1003). It still labels the Shifts that carry it.
        return $group->shiftKinds()
            ->active()
            ->when(
                ! $schedule->isGroupTour() && $group->group_tour_shift_kind_id !== null,
                fn ($query) => $query->whereKeyNot($group->group_tour_shift_kind_id),
            )
            ->orderBy('sort_order')
            ->get()
            ->map(fn (ShiftKind $kind) => ['id' => $kind->id, 'name' => $kind->name])
            ->all();
    }

    /**
     * The Group's listed Objects for the write / take / place pickers (#586, #1058, ADR-0039 §7)
     * — id, name and status, A to Z. Available and Unavailable Objects are listed; the picker
     * shows an Unavailable one disabled. Archived Objects are left out
     * ({@see HandlingObject::scopeListed}), though they still name the seats already holding them.
     * Returned to every reader of the opened Schedule — the picker itself renders only when the
     * list is non-empty. Empty on a Group with no Objects, or one that keeps none (`has_objects`
     * off, ADR-0039 §1), where no flow shows the field.
     *
     * @return list<array<string, mixed>>
     */
    private function pickerObjects(Group $group): array
    {
        if (! $group->has_objects) {
            return [];
        }

        return $group->objects()
            ->listed()
            ->ordered()
            ->get()
            ->map(fn (HandlingObject $object) => ['id' => $object->id, 'name' => $object->name, 'status' => $object->status->value])
            ->all();
    }

    /**
     * The viewer's per-Schedule authoring hints (#354) — UI cues only, the server
     * enforces every mutation in the Form Requests regardless. `update` gates the
     * inline edit; `publish` / `unpublish` gate the two `state` transitions (only one
     * applies at a time, by current state); `delete` gates removal. A non-admin gets
     * all four false.
     *
     * @return array<string, bool>
     */
    private function scheduleAuthoring(Request $request, Schedule $schedule): array
    {
        $user = $request->user();

        return [
            'update' => $user->can('update', $schedule),
            'publish' => $user->can('publish', $schedule),
            'unpublish' => $user->can('unpublish', $schedule),
            // A group-tour Schedule holding Bookings is never deleted (#796); DeleteScheduleRequest
            // refuses it to super-tier too.
            'delete' => $user->can('delete', $schedule) && ! $schedule->holdsBookings(),
        ];
    }
}
