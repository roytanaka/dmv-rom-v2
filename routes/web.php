<?php

use App\Features\Communications;
use App\Features\FlagStatusPage;
use App\Features\Meetings;
use App\Features\PeopleRecords;
use App\Http\Controllers\AddMemberController;
use App\Http\Controllers\ApplicantCodeController;
use App\Http\Controllers\ApplicantController;
use App\Http\Controllers\ApplicantDeletionController;
use App\Http\Controllers\ApplicantPrintController;
use App\Http\Controllers\ApplicationController;
use App\Http\Controllers\AssignmentController;
use App\Http\Controllers\AudienceController;
use App\Http\Controllers\BetaBannerController;
use App\Http\Controllers\BoardPositionController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\BookingEarnedController;
use App\Http\Controllers\BookingMailController;
use App\Http\Controllers\BookingTypeController;
use App\Http\Controllers\BroadcastController;
use App\Http\Controllers\CategoryChangeController;
use App\Http\Controllers\CommunicationsController;
use App\Http\Controllers\CopyMeetingController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DmvSettingsController;
use App\Http\Controllers\DocumentCategoryController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DocumentDownloadLogController;
use App\Http\Controllers\DocumentFolderController;
use App\Http\Controllers\DonationController;
use App\Http\Controllers\DownloadDocumentController;
use App\Http\Controllers\DownloadFeedbackCommentImageController;
use App\Http\Controllers\DownloadFeedbackScreenshotController;
use App\Http\Controllers\DownloadMeetingFileController;
use App\Http\Controllers\EmergencyInformationController;
use App\Http\Controllers\FavouriteController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\FeedbackTriageController;
use App\Http\Controllers\FeedbackUnfollowController;
use App\Http\Controllers\FlagStatusController;
use App\Http\Controllers\FlashMessageController;
use App\Http\Controllers\FlashMessageHiddenController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GroupDonorController;
use App\Http\Controllers\GroupListController;
use App\Http\Controllers\GroupMemberController;
use App\Http\Controllers\GroupSettingsController;
use App\Http\Controllers\GroupTourRulesController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\GuestReplyController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\HelpStatusController;
use App\Http\Controllers\HoursController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\LinkDocumentController;
use App\Http\Controllers\MailStatusController;
use App\Http\Controllers\MeetingController;
use App\Http\Controllers\MeetingFileController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MemberDeletionController;
use App\Http\Controllers\MemberLanguageController;
use App\Http\Controllers\MemberListController;
use App\Http\Controllers\MemberPhotoController;
use App\Http\Controllers\MemberRecordController;
use App\Http\Controllers\MoveDocumentController;
use App\Http\Controllers\MyCalendarController;
use App\Http\Controllers\NewsController;
use App\Http\Controllers\NoEmailFlagController;
use App\Http\Controllers\ObjectController;
use App\Http\Controllers\QualificationController;
use App\Http\Controllers\RemovePersonalDataController;
use App\Http\Controllers\RenewalController;
use App\Http\Controllers\RenewalSettingsController;
use App\Http\Controllers\ReplyController;
use App\Http\Controllers\SavedQueryController;
use App\Http\Controllers\SavedQueryOutputController;
use App\Http\Controllers\ScheduleController;
use App\Http\Controllers\SelfServeShiftController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\ShiftKindController;
use App\Http\Controllers\SignUpController;
use App\Http\Controllers\SuperTierController;
use App\Http\Controllers\TourController;
use App\Http\Controllers\TourReportController;
use App\Http\Controllers\WayfindersActivityController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Laravel\Pennant\Middleware\EnsureFeaturesAreActive;
use Mcamara\LaravelLocalization\Facades\LaravelLocalization;

// Root lands on login for guests, dashboard for authenticated members.
// The login page (auth/Login) is the front door; '/' just routes to it.
Route::get('/', function () {
    return auth()->check()
        ? redirect()->route('dashboard')
        : redirect()->route('login');
})->name('home');

// Localized routes (ADR-0008). The group prefix is '' for English (canonical root)
// and 'fr' for French; transRoute() resolves each segment per-locale from
// lang/{en,fr}/routes.php. So 'dashboard' ↔ '/dashboard' and '/fr/tableau-de-bord'
// resolve the same page. Routes are added French-second as features land.
Route::group([
    'prefix' => LaravelLocalization::setLocale(),
    'middleware' => ['localize'],
], function () {
    Route::get(LaravelLocalization::transRoute('routes.dashboard'), DashboardController::class)
        ->middleware('auth')->name('dashboard');

    // Officer Tools › Communications (#1160, ADR-0043): Post or email and Flash Messages
    // (/officer/communications ↔ /fr/officier/communications). 404 while the `communications`
    // flag is off for the Member; the controller then asks `enter-communications`.
    Route::get(LaravelLocalization::transRoute('routes.officer.communications'), [CommunicationsController::class, 'show'])
        ->middleware(['auth', EnsureFeaturesAreActive::using(Communications::class)])
        ->name('officer.communications');

    // My Calendar (spec #898, #1044): the Member's Sign-ups across every Group, a month at a
    // time (/calendar ↔ /fr/calendrier).
    Route::get(LaravelLocalization::transRoute('routes.calendar'), MyCalendarController::class)
        ->middleware('auth')->name('calendar');

    // The Renewal (#939, ADR-0038 §9): the four steps, /renew ↔ /fr/renouveler, then form, skills
    // and payment under it. RenewalRequest on each refuses a Member who need not renew; steps 2 to
    // 4 send a Member back to step 1 until the code of conduct is accepted for the year.
    Route::get(LaravelLocalization::transRoute('routes.renew'), [RenewalController::class, 'codeOfConduct'])
        ->middleware('auth')->name('renew');
    Route::get(LaravelLocalization::transRoute('routes.renew.form'), [RenewalController::class, 'form'])
        ->middleware(['auth', 'renewal.code-of-conduct'])->name('renew.form');
    Route::get(LaravelLocalization::transRoute('routes.renew.skills'), [RenewalController::class, 'skills'])
        ->middleware(['auth', 'renewal.code-of-conduct'])->name('renew.skills');
    Route::get(LaravelLocalization::transRoute('routes.renew.payment'), [RenewalController::class, 'payment'])
        ->middleware(['auth', 'renewal.code-of-conduct'])->name('renew.payment');
    Route::get(LaravelLocalization::transRoute('routes.renew.contact'), [RenewalController::class, 'contact'])
        ->middleware('auth')->name('renew.contact');

    // Saved queries (#923, ADR-0038 §7): the index, the form and the run, under Officer Tools →
    // Members (/officer/members/queries ↔ /fr/officier/membres/requetes). Above the lists route,
    // whose {list?} would take the one-word index. Member administration only (SavedQueryPolicy).
    Route::get(LaravelLocalization::transRoute('routes.officer.members.queries'), [SavedQueryController::class, 'index'])
        ->middleware('auth')->name('officer.members.queries');
    Route::get(LaravelLocalization::transRoute('routes.officer.members.queries.create'), [SavedQueryController::class, 'create'])
        ->middleware('auth')->name('officer.members.queries.create');
    Route::get(LaravelLocalization::transRoute('routes.officer.members.queries.edit'), [SavedQueryController::class, 'edit'])
        ->middleware('auth')->whereNumber('savedQuery')->name('officer.members.queries.edit');
    Route::get(LaravelLocalization::transRoute('routes.officer.members.queries.run'), [SavedQueryController::class, 'run'])
        ->middleware('auth')->whereNumber('savedQuery')->name('officer.members.queries.run');
    // A run's CSV and Labels (#924): the whole query, as the Legacy app's outputs were.
    Route::get(LaravelLocalization::transRoute('routes.officer.members.queries.csv'), [SavedQueryOutputController::class, 'csv'])
        ->middleware('auth')->whereNumber('savedQuery')->name('officer.members.queries.csv');
    Route::get(LaravelLocalization::transRoute('routes.officer.members.queries.labels'), [SavedQueryOutputController::class, 'labels'])
        ->middleware('auth')->whereNumber('savedQuery')->name('officer.members.queries.labels');

    // Remove personal data (#921, ADR-0038 §6): the preview and the typed-count form
    // (/officer/members/remove-personal-data ↔ /fr/officier/membres/retrait-donnees-personnelles).
    // Above the Member lists' {list?} route, which would otherwise take the word.
    Route::get(LaravelLocalization::transRoute('routes.officer.members.remove-personal-data'), [RemovePersonalDataController::class, 'show'])
        ->middleware('auth')->name('officer.members.remove-personal-data');

    // Renewal settings (#937, ADR-0038 §9): the page and the Sustaining attachment's gated download
    // (/officer/members/renewal ↔ /fr/officier/membres/renouvellement). Above the Member lists'
    // {list?} route. Member administration only (`administer-members`).
    Route::get(LaravelLocalization::transRoute('routes.officer.members.renewal'), [RenewalSettingsController::class, 'show'])
        ->middleware('auth')->name('officer.members.renewal');
    Route::get(LaravelLocalization::transRoute('routes.officer.members.renewal.attachment'), [RenewalSettingsController::class, 'attachment'])
        ->middleware('auth')->name('officer.members.renewal.attachment');

    // The public application form (#930, #949, ADR-0038 §8, §14.6), for guests (/apply ↔ /fr/postuler):
    // /apply asks for the Applicant code and POSTs it (in the body, never the URL or the logs) to
    // apply/code, which redirects back to /apply; the POST to apply stores the application.
    // ApplicationController holds the code check and its throttle.
    Route::post(LaravelLocalization::transRoute('routes.apply_code'), [ApplicationController::class, 'code'])
        ->middleware('guest')->name('apply.code');
    Route::get(LaravelLocalization::transRoute('routes.apply'), [ApplicationController::class, 'show'])
        ->middleware('guest')->name('apply');
    Route::post(LaravelLocalization::transRoute('routes.apply'), [ApplicationController::class, 'store'])
        ->middleware('guest')->name('apply.store');

    // The Applicants pages (#928, ADR-0038 §8): the list owns the Applicants Member list's word
    // (/officer/members/applicants ↔ /fr/officier/membres/candidats), so it sits above the lists
    // route; Add applicant and the record sit below that word. ApplicantPolicy gates each.
    Route::get(LaravelLocalization::transRoute('routes.officer.members.list.applicants'), [ApplicantController::class, 'index'])
        ->middleware('auth')->name('officer.members.list.applicants');
    Route::get(LaravelLocalization::transRoute('routes.officer.members.applicants.create'), [ApplicantController::class, 'create'])
        ->middleware('auth')->name('officer.members.applicants.create');
    Route::get(LaravelLocalization::transRoute('routes.officer.members.applicants.show'), [ApplicantController::class, 'show'])
        ->middleware('auth')->whereNumber('applicant')->name('officer.members.applicants.show');
    // Print list and Print record (#929): print-styled pages, no app chrome. ApplicantPolicy `view`.
    Route::get(LaravelLocalization::transRoute('routes.officer.members.applicants.print'), [ApplicantPrintController::class, 'list'])
        ->middleware('auth')->name('officer.members.applicants.print');
    Route::get(LaravelLocalization::transRoute('routes.officer.members.applicants.print-record'), [ApplicantPrintController::class, 'record'])
        ->middleware('auth')->whereNumber('applicant')->name('officer.members.applicants.print-record');

    // Emergency information (#1208, ADR-0038 §4): the Current Members' phones and emergency
    // contacts for Security and member administration (/officer/members/emergency ↔
    // /fr/officier/membres/urgence). Above the lists route, which would take the word.
    Route::get(LaravelLocalization::transRoute('routes.officer.members.emergency'), EmergencyInformationController::class)
        ->middleware(['auth', EnsureFeaturesAreActive::using(PeopleRecords::class)])->name('officer.members.emergency');

    // The Member lists (#919, ADR-0038 §5): one route, the list a translated word
    // (/officer/members/resigned ↔ /fr/officier/membres/demissionnaires). A bare path opens
    // Current. Register any new one-word officer/members page above this route.
    Route::get(LaravelLocalization::transRoute('routes.officer.members'), MemberListController::class)
        ->middleware('auth')->name('officer.members');

    // The Member record (#917, ADR-0038 §3): member administration's page for one Member
    // (/officer/members/records/1 ↔ /fr/officier/membres/dossiers/1).
    Route::get(LaravelLocalization::transRoute('routes.officer.members.record'), [MemberRecordController::class, 'show'])
        ->middleware('auth')->name('officer.members.record');

    // DMV Settings (#841, PRD #836, ADR-0036 §3): the super-tier's page for the org's Group
    // structure and Stewardships. Two sections, each a route (/officer/settings ↔
    // /fr/officier/parametres carries the Groups tree; /officer/settings/stewardships ↔
    // /fr/officier/parametres/intendances), plus one Group's structure form. All three gate on
    // `administer-groups`, which denies everyone but the super-tier Gate::before short-circuit.
    // Replaces the earlier ComingSoon stub for `officer.settings`.
    Route::get(LaravelLocalization::transRoute('routes.officer.settings'), [DmvSettingsController::class, 'groups'])
        ->middleware('auth')->name('officer.settings');
    Route::get(LaravelLocalization::transRoute('routes.officer.settings.stewardships'), [DmvSettingsController::class, 'stewardships'])
        ->middleware('auth')->name('officer.settings.stewardships');
    Route::get(LaravelLocalization::transRoute('routes.officer.settings.group'), [DmvSettingsController::class, 'group'])
        ->middleware('auth')->name('officer.settings.group');
    // DMV Settings › Group lists (#1012, ADR-0021 §4): the super-tier's saved group lists, such as
    // "MIS" (/officer/settings/group-lists ↔ /fr/officier/parametres/listes-de-groupes).
    Route::get(LaravelLocalization::transRoute('routes.officer.settings.group-lists'), [GroupListController::class, 'index'])
        ->middleware('auth')->name('officer.settings.group-lists');

    // Site status (#1167, ADR-0027 §4): the super-tier's row of site checks, one route per tab
    // (/officer/site-status ↔ /fr/officier/etat-du-site). The tab list is App\Support\SiteStatus.
    // Each tab's controller keeps its page's own ability check. The bare address is Mail, which
    // sends a viewer who can't see Mail to their first visible tab.
    Route::get(LaravelLocalization::transRoute('routes.officer.site-status'), MailStatusController::class)
        ->middleware('auth')->name('officer.site-status');
    // The Help ledger tab (#1169, ADR-0025 §9): the `view-help-ledger` gate, which the controller
    // authorizes, denies everyone but the super-tier Gate::before short-circuit.
    Route::get(LaravelLocalization::transRoute('routes.officer.site-status.help'), HelpStatusController::class)
        ->middleware('auth')->name('officer.site-status.help');
    // The Download log tab (#754, #1170, ADR-0030): who opened which Document, and when.
    // Read-only, super-tier only via the `view-document-downloads` gate.
    Route::get(LaravelLocalization::transRoute('routes.officer.site-status.downloads'), DocumentDownloadLogController::class)
        ->middleware('auth')->name('officer.site-status.downloads');
    // Site status › Flags (#1171, ADR-0042 §10): 404 while the `flag-status-page` flag is off
    // for the Member, then the `view-flag-status` gate in the controller (super-tier only).
    Route::get(LaravelLocalization::transRoute('routes.officer.site-status.flags'), FlagStatusController::class)
        ->middleware(['auth', EnsureFeaturesAreActive::using(FlagStatusPage::class)])->name('officer.site-status.flags');

    // Help centre (#517, PRD #516, ADR-0025). The reader's two surfaces: the index of
    // sections and articles, and one article rendered from its Markdown file. Both are
    // login-only chrome, localized per ADR-0008 (/help ↔ /fr/aide, /help/{article} ↔
    // /fr/aide/{article}); the article slug is the same identifier in both locales. Replaces the earlier
    // ComingSoon stub for `help`. The article route has no `auth` middleware because the Beta
    // FAQ is readable by a guest (ADR-0035 §6, #1178); the controller sends a guest to sign in
    // for every other article.
    Route::get(LaravelLocalization::transRoute('routes.help'), [HelpController::class, 'index'])
        ->middleware('auth')->name('help');
    Route::get(LaravelLocalization::transRoute('routes.help.show'), [HelpController::class, 'show'])
        ->name('help.show');

    // Tester feedback (#676, #677, #678, #679, ADR-0029). The Feedback page, the path the send dialog
    // posts to, one item's page, its comments, and each screenshot's download. Localized (/feedback ↔ /fr/retroaction)
    // so a send records the page's locale. Registered in every environment, Beta included (#1186, ADR-0035 §8):
    // Beta shares staging's feedback database, and FeedbackEnvironmentScope keeps each app to its own items.
    Route::get(LaravelLocalization::transRoute('routes.feedback'), [FeedbackController::class, 'index'])
        ->middleware('auth')->name('feedback');
    Route::post(LaravelLocalization::transRoute('routes.feedback'), [FeedbackController::class, 'store'])
        ->middleware('auth')->name('feedback.store');
    Route::get(LaravelLocalization::transRoute('routes.feedback.show'), [FeedbackController::class, 'show'])
        ->middleware('auth')->name('feedback.show');
    Route::post(LaravelLocalization::transRoute('routes.feedback.comments'), [FeedbackController::class, 'storeComment'])
        ->middleware('auth')->name('feedback.comments.store');
    Route::get(LaravelLocalization::transRoute('routes.feedback.screenshot'), DownloadFeedbackScreenshotController::class)
        ->middleware('auth')->name('feedback.screenshots.download');
    Route::get(LaravelLocalization::transRoute('routes.feedback.comment-image'), DownloadFeedbackCommentImageController::class)
        ->middleware('auth')->name('feedback.comment-images.download');
    // The Support-operator's triage (#679, ADR-0029 §7): status, delete an item, delete a comment.
    Route::patch(LaravelLocalization::transRoute('routes.feedback.status'), [FeedbackTriageController::class, 'updateStatus'])
        ->middleware('auth')->name('feedback.status.update');
    Route::delete(LaravelLocalization::transRoute('routes.feedback.show'), [FeedbackTriageController::class, 'destroy'])
        ->middleware('auth')->name('feedback.destroy');
    Route::delete(LaravelLocalization::transRoute('routes.feedback.comment'), [FeedbackTriageController::class, 'destroyComment'])
        ->middleware('auth')->name('feedback.comments.destroy');
    // A Follower's stop link (#857, ADR-0029 §15): signed, no expiry, no login. GET shows
    // the one-button page, so a mail scanner that opens the link stops nothing; POST stops.
    Route::get(LaravelLocalization::transRoute('routes.feedback.unfollow'), [FeedbackUnfollowController::class, 'show'])
        ->middleware('signed')->name('feedback.unfollow');
    Route::post(LaravelLocalization::transRoute('routes.feedback.unfollow'), [FeedbackUnfollowController::class, 'destroy'])
        ->middleware('signed')->name('feedback.unfollow.destroy');

    // One Document's download (#712, spec #290, ADR-0030 §13): auth, the DocumentPolicy, an
    // access-log row, then the file under its original name. Localized (/documents/{id}/download
    // ↔ /fr/documents/{id}/telecharger); a logged-out visitor lands on login, then the file.
    Route::get(LaravelLocalization::transRoute('routes.documents.download'), DownloadDocumentController::class)
        ->middleware('auth')->name('documents.download');

    // One meeting file's download (#1195, ADR-0044 §4): auth, the MeetingPolicy's `viewFiles`,
    // then the file under its original name. Not logged. Behind the `meetings` flag (404 off).
    Route::get(LaravelLocalization::transRoute('routes.meeting-files.download'), DownloadMeetingFileController::class)
        ->middleware(['auth', EnsureFeaturesAreActive::using(Meetings::class)])->name('meeting-files.download');

    // My Hours (#409, PRD #406, ADR-0022 §8). A Member's own hours, gathered from every
    // Group they have hours in, broken out by month across a fiscal year with a year-to-date
    // total — the one home for the renewal question that is not inside any Group. Reads the
    // authenticated Member alone (§4); the fiscal-year window is a `?fy=` query param that
    // defaults to the current fiscal year. Replaces the earlier ComingSoon stub.
    Route::get(LaravelLocalization::transRoute('routes.hours'), [HoursController::class, 'mine'])
        ->middleware('auth')->name('hours');

    // Member directory (#169, PRD #167). The living roster, readable by every
    // logged-in member; the payload routes through MemberResource::directoryCollection
    // so no row carries contact PII. Replaces the earlier ComingSoon stub.
    Route::get(LaravelLocalization::transRoute('routes.directory'), [MemberController::class, 'index'])
        ->middleware('auth')->name('directory');

    // Member profile (#172, ADR-0017, PRD #167). The read profile over the
    // centralized MemberResource, whose allowlist gates contact PII behind the
    // `viewContact` ability — the page never reasons about authority client-side.
    // Bilingual per ADR-0008: /members/{member} ↔ /fr/benevoles/{member}.
    Route::get(LaravelLocalization::transRoute('routes.members.show'), [MemberController::class, 'show'])
        ->middleware('auth')->name('members.show');

    // News (ADR-0040): the viewer's readable Posts — All Members Posts and Posts to their
    // own Groups. Writes live on the non-localized seam routes below.
    Route::get(LaravelLocalization::transRoute('routes.news'), [NewsController::class, 'index'])
        ->middleware('auth')->name('news');
    // One Post's page (#982): the Post in full, under the feed's read rules (PostPolicy::view).
    // /news/{post} ↔ /fr/nouvelles/{post}; the email copy and a Group's Overview link here.
    Route::get(LaravelLocalization::transRoute('routes.news.show'), [NewsController::class, 'show'])
        ->middleware('auth')->name('news.show');

    // Invitations (#902, ADR-0034). The page opens on My invitations; Hosting and the
    // Host's writes check the InvitationPolicy. The writes stay inside this group, like
    // Feedback's, so a redirect after a save keeps the Member's locale.
    Route::get(LaravelLocalization::transRoute('routes.invitations'), [InvitationController::class, 'index'])
        ->middleware('auth')->name('invitations');
    Route::post(LaravelLocalization::transRoute('routes.invitations'), [InvitationController::class, 'store'])
        ->middleware('auth')->name('invitations.store');
    Route::get(LaravelLocalization::transRoute('routes.invitations.hosting'), [InvitationController::class, 'hosting'])
        ->middleware('auth')->name('invitations.hosting');
    Route::get(LaravelLocalization::transRoute('routes.invitations.create'), [InvitationController::class, 'create'])
        ->middleware('auth')->name('invitations.create');
    Route::get(LaravelLocalization::transRoute('routes.invitations.edit'), [InvitationController::class, 'edit'])
        ->middleware('auth')->name('invitations.edit');
    Route::patch(LaravelLocalization::transRoute('routes.invitations.invitation'), [InvitationController::class, 'update'])
        ->middleware('auth')->name('invitations.update');
    Route::delete(LaravelLocalization::transRoute('routes.invitations.invitation'), [InvitationController::class, 'destroy'])
        ->middleware('auth')->name('invitations.destroy');
    Route::post(LaravelLocalization::transRoute('routes.invitations.draft'), [InvitationController::class, 'draft'])
        ->middleware('auth')->name('invitations.draft');
    // Below create and hosting, so neither binds as an Invitation id.
    Route::get(LaravelLocalization::transRoute('routes.invitations.invitation'), [InvitationController::class, 'show'])
        ->middleware('auth')->name('invitations.show');
    Route::put(LaravelLocalization::transRoute('routes.invitations.reply'), [ReplyController::class, 'update'])
        ->middleware('auth')->name('invitations.reply');
    Route::get(LaravelLocalization::transRoute('routes.invitations.replies'), [GuestReplyController::class, 'index'])
        ->middleware('auth')->name('invitations.replies');
    Route::put(LaravelLocalization::transRoute('routes.invitations.replies'), [GuestReplyController::class, 'update'])
        ->middleware('auth')->name('invitations.replies.update');
    Route::get(LaravelLocalization::transRoute('routes.invitations.guests'), [GuestController::class, 'index'])
        ->middleware('auth')->name('invitations.guests');
    Route::post(LaravelLocalization::transRoute('routes.invitations.guests'), [GuestController::class, 'store'])
        ->middleware('auth')->name('invitations.guests.store');
    Route::post(LaravelLocalization::transRoute('routes.invitations.guests.audience'), [GuestController::class, 'storeAudience'])
        ->middleware('auth')->name('invitations.guests.audience');
    Route::delete(LaravelLocalization::transRoute('routes.invitations.guest'), [GuestController::class, 'destroy'])
        ->middleware('auth')->scopeBindings()->name('invitations.guests.destroy');

    // Group detail page (#188, PRD #186). Resolves the Group by its slug (content,
    // as-authored even under /fr/ — only the /groups segment is translated, ADR-0008)
    // and renders the committee shell + Overview tab. The {section} segment selects
    // the active tab; an unknown slug 404s via slug route-model binding.
    Route::get(LaravelLocalization::transRoute('routes.groups.show'), [GroupController::class, 'show'])
        ->middleware('auth')->name('groups.show');

    // A Schedule permalink (#353, PRD #352, ADR-0021 §1). The Scheduling section's
    // read surface: a Schedule addressed by id under its owning Group (bound by slug),
    // rendered through the same committee shell as `groups.show`. The read audience —
    // a draft is admin-only, a published Schedule follows the Group's listing
    // visibility — is enforced in the controller via the SchedulePolicy.
    Route::get(LaravelLocalization::transRoute('routes.groups.scheduling.show'), [GroupController::class, 'showSchedule'])
        ->middleware('auth')->name('groups.scheduling.show');

    // A Folder of a Group's Document library (#714, spec #290, ADR-0030 §3): the Documents
    // section opened on one Folder, addressed by id under its owning Group (bound by slug).
    // A Folder of another Group 404s; the read is the DocumentFolderPolicy's `view`.
    Route::get(LaravelLocalization::transRoute('routes.groups.documents.folder'), [GroupController::class, 'showDocumentFolder'])
        ->middleware('auth')->name('groups.documents.folder');

    // A Group's qualification screens (#789, ADR-0033 §4): by Tour and by Member, each under its
    // owning Group (bound by slug). The by-Member route is declared first so `members` never
    // binds as a Tour id. A Tour or Membership of another Group 404s; the read is the
    // TourPolicy's `manage` (a Vetting officer, the Chair or super-tier).
    Route::get(LaravelLocalization::transRoute('routes.groups.tours.member'), [GroupController::class, 'showTourMember'])
        ->middleware('auth')->name('groups.tours.member');
    Route::get(LaravelLocalization::transRoute('routes.groups.tours.show'), [GroupController::class, 'showTour'])
        ->middleware('auth')->name('groups.tours.show');

    // A Group's fiscal-year hours report (#411, PRD #406, ADR-0022 §5). A Member × twelve-month
    // matrix with the Group's own hours and its subtree hours side by side. A separate
    // addressable route rather than a mode of the Hours tab, so it is linkable and the CSV
    // export can be its sibling. The read audience — Chair or Statistician of the Group or any
    // ancestor, or super-tier — is enforced in the controller via the HoursRecordPolicy's
    // viewReports gate.
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.report'), [HoursController::class, 'report'])
        ->middleware('auth')->name('groups.hours.report');
    // The CSV sibling (#414, ADR-0022 §8). Same numbers, same `viewReports` gate — the export is
    // never a way around the gate that keeps per-Member hours from ordinary Members.
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.report.csv'), [HoursController::class, 'reportCsv'])
        ->middleware('auth')->name('groups.hours.report.csv');

    // The three officer surfaces a Chair or Statistician reaches for after the fiscal-year
    // matrix (#412, PRD #406, ADR-0022 §8): a month picker (one month's entries across the
    // Group), a Member History (one person's hours in this Group over time), and the two
    // Member × twelve-month summaries kept apart — Member Extra Hours (rows carrying no
    // Meeting) and Member Meeting Hours (rows carrying one). Each is a separate addressable
    // route so it can be linked in an email, and each is gated identically to the fiscal-year
    // report — Chair or Statistician of the Group or any ancestor, or super-tier — via the
    // HoursRecordPolicy's viewReports gate, enforced in the controller.
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.month'), [HoursController::class, 'month'])
        ->middleware('auth')->name('groups.hours.month');
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.member'), [HoursController::class, 'memberHistory'])
        ->middleware('auth')->name('groups.hours.member');
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.extra'), [HoursController::class, 'extraSummary'])
        ->middleware('auth')->name('groups.hours.extra');
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.meetings'), [HoursController::class, 'meetingSummary'])
        ->middleware('auth')->name('groups.hours.meetings');
    // Their CSV siblings (#414, ADR-0022 §8), each behind the same viewReports gate as its page.
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.month.csv'), [HoursController::class, 'monthCsv'])
        ->middleware('auth')->name('groups.hours.month.csv');
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.member.csv'), [HoursController::class, 'memberHistoryCsv'])
        ->middleware('auth')->name('groups.hours.member.csv');
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.extra.csv'), [HoursController::class, 'extraSummaryCsv'])
        ->middleware('auth')->name('groups.hours.extra.csv');
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.meetings.csv'), [HoursController::class, 'meetingSummaryCsv'])
        ->middleware('auth')->name('groups.hours.meetings.csv');

    // Tour Summary and Tour Detail (#800, ADR-0032 §12) — a Group's group tours by booking type
    // (and Tour), with the scheduled tours and exhibition revenue in a grand total, for a month or
    // the fiscal year to date. Behind the same viewReports gate as the hours reports, enforced in
    // the controller; a Group that runs no bookings 404s. Each with its CSV sibling.
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.tour-summary'), [TourReportController::class, 'summary'])
        ->middleware('auth')->name('groups.hours.tour-summary');
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.tour-detail'), [TourReportController::class, 'detail'])
        ->middleware('auth')->name('groups.hours.tour-detail');
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.tour-summary.csv'), [TourReportController::class, 'summaryCsv'])
        ->middleware('auth')->name('groups.hours.tour-summary.csv');
    Route::get(LaravelLocalization::transRoute('routes.groups.hours.tour-detail.csv'), [TourReportController::class, 'detailCsv'])
        ->middleware('auth')->name('groups.hours.tour-detail.csv');

    // Officer Tools › Reports (#1150, spec #1147). No index page: the rail's Reports row opens
    // Summary Committee Statistics, the first report in the switch (OrgHoursReportNav).
    Route::get(LaravelLocalization::transRoute('routes.officer.reports'), fn () => redirect()->route('hours.committee-summary'))
        ->middleware('auth')->name('officer.reports');

    // The org reports' old addresses (#1150). They lived at /hours/<segment> (/fr/heures/<segment>)
    // until they moved under /officer/reports with each last segment unchanged, so an old path's
    // last segment names its report. A bookmark lands on the same report, query string (?fy=)
    // kept. /hours itself stays My Hours; any other /hours/<segment> 404s.
    $movedReports = collect([
        'committee-summary', 'committee-detailed', 'visitor-summary', 'ranked',
        'zero-hours', 'zero-shift-hours', 'zero-extra-hours',
    ])->flatMap(fn (string $report) => ["hours.$report", "hours.$report.csv"])
        ->mapWithKeys(fn (string $name) => [basename(LaravelLocalization::transRoute("routes.$name")) => $name]);
    Route::get(LaravelLocalization::transRoute('routes.hours').'/{report}', fn (Request $request, string $report) => redirect()->route($movedReports[$report], $request->query(), 301))
        ->whereIn('report', $movedReports->keys()->all());

    // The six DMV-wide fiscal-year reports (#413, PRD #406, ADR-0022 §8) — the single output the
    // whole Hours feature exists to produce, the fiscal-year statistics the ROM asks the DMV for.
    // Org-wide, not scoped to any {group}: they are always rooted at the DMV root Group. The read
    // audience — a Chair, Secretary, or Statistician of the DMV root, the Records stewardship, or
    // the super-tier — is enforced in the controller via the HoursRecordPolicy's viewOrgReports
    // gate; an ordinary Member, and a Chair of any other Group, reach none of them. Each is a
    // separate addressable route so the CSV export (#414) can be its sibling; the words are
    // translated in the French twin.
    Route::get(LaravelLocalization::transRoute('routes.hours.committee-summary'), [HoursController::class, 'committeeSummary'])
        ->middleware('auth')->name('hours.committee-summary');
    Route::get(LaravelLocalization::transRoute('routes.hours.committee-detailed'), [HoursController::class, 'committeeDetailed'])
        ->middleware('auth')->name('hours.committee-detailed');
    // Summary Visitor Interactions (#451, PRD #443, ADR-0023 §6) — the department's headline
    // visitor number, Groups × twelve months over a fiscal year. Org-wide like the six above, but
    // the named exception to their officer gate: open to any signed-in Member (viewVisitorSummary),
    // enforced in the controller. The words are translated in the French twin.
    Route::get(LaravelLocalization::transRoute('routes.hours.visitor-summary'), [HoursController::class, 'visitorSummary'])
        ->middleware('auth')->name('hours.visitor-summary');
    Route::get(LaravelLocalization::transRoute('routes.hours.ranked'), [HoursController::class, 'rankedHours'])
        ->middleware('auth')->name('hours.ranked');
    Route::get(LaravelLocalization::transRoute('routes.hours.zero-hours'), [HoursController::class, 'zeroHours'])
        ->middleware('auth')->name('hours.zero-hours');
    Route::get(LaravelLocalization::transRoute('routes.hours.zero-shift-hours'), [HoursController::class, 'zeroShiftHours'])
        ->middleware('auth')->name('hours.zero-shift-hours');
    Route::get(LaravelLocalization::transRoute('routes.hours.zero-extra-hours'), [HoursController::class, 'zeroExtraHours'])
        ->middleware('auth')->name('hours.zero-extra-hours');
    // The six CSV siblings (#414, ADR-0022 §8), each behind the same viewOrgReports gate as its page.
    Route::get(LaravelLocalization::transRoute('routes.hours.committee-summary.csv'), [HoursController::class, 'committeeSummaryCsv'])
        ->middleware('auth')->name('hours.committee-summary.csv');
    Route::get(LaravelLocalization::transRoute('routes.hours.committee-detailed.csv'), [HoursController::class, 'committeeDetailedCsv'])
        ->middleware('auth')->name('hours.committee-detailed.csv');
    // Summary Visitor Interactions CSV (#452, ADR-0023 §6) — the visitors report's export sibling.
    // Open to any signed-in Member (viewVisitorSummary), exactly as its page is, unlike the six
    // officer-gated exports above it.
    Route::get(LaravelLocalization::transRoute('routes.hours.visitor-summary.csv'), [HoursController::class, 'visitorSummaryCsv'])
        ->middleware('auth')->name('hours.visitor-summary.csv');
    Route::get(LaravelLocalization::transRoute('routes.hours.ranked.csv'), [HoursController::class, 'rankedCsv'])
        ->middleware('auth')->name('hours.ranked.csv');
    Route::get(LaravelLocalization::transRoute('routes.hours.zero-hours.csv'), [HoursController::class, 'zeroHoursCsv'])
        ->middleware('auth')->name('hours.zero-hours.csv');
    Route::get(LaravelLocalization::transRoute('routes.hours.zero-shift-hours.csv'), [HoursController::class, 'zeroShiftHoursCsv'])
        ->middleware('auth')->name('hours.zero-shift-hours.csv');
    Route::get(LaravelLocalization::transRoute('routes.hours.zero-extra-hours.csv'), [HoursController::class, 'zeroExtraHoursCsv'])
        ->middleware('auth')->name('hours.zero-extra-hours.csv');
    // Wayfinders activity (#1152, spec #1147) — Legacy's Project Activity Report: for one month,
    // each Member beside each Visitor Wayfinders Schedule they held a Sign-up on. Behind the same
    // viewOrgReports gate, enforced in the controller.
    Route::get(LaravelLocalization::transRoute('routes.hours.wayfinders-activity'), [WayfindersActivityController::class, 'show'])
        ->middleware('auth')->name('hours.wayfinders-activity');
    Route::get(LaravelLocalization::transRoute('routes.hours.wayfinders-activity.csv'), [WayfindersActivityController::class, 'csv'])
        ->middleware('auth')->name('hours.wayfinders-activity.csv');
});

// Internal design-system reference page. Login-only (auth) but available in all
// environments so Volunteers can be invited to give feedback via a shared link.
// English-only standalone page; see PRD #37.
Route::get('design-system', function () {
    return Inertia::render('DesignSystem');
})->middleware(['auth'])->name('design-system');

// Member administration (ADR-0017). Editing a member record is gated by the
// MemberPolicy via the UpdateMemberRequest: self by default, Records or super-tier
// for anyone else. The richer member-admin UI (and its localized routes) lands in
// a later slice.
Route::patch('members/{member}', [MemberController::class, 'update'])
    ->middleware(['auth'])
    ->name('members.update');

// Save the Member record (#917, ADR-0038 §2). Member administration or super-tier, via
// `MemberPolicy::administer` in the UpdateMemberRecordRequest.
Route::patch('members/{member}/record', [MemberRecordController::class, 'update'])
    ->middleware(['auth'])
    ->name('members.record.update');

// Add member (#1215, ADR-0038 §5): save a new Member. Member administration or super-tier, via
// `MemberPolicy::create`. Behind PeopleRecords. The search the form runs first is the member list's
// `memberMatches` prop.
Route::middleware(['auth', 'localizeFromReferer', EnsureFeaturesAreActive::using(PeopleRecords::class)])->group(function () {
    Route::post('members', [AddMemberController::class, 'store'])->name('members.store');
});

// The Category history (#920, ADR-0038 §4): add an entry, remove a wrong one, and Reinstate a
// Resigned Member. Member administration or super-tier, via the Form Requests.
Route::post('members/{member}/category-changes', [CategoryChangeController::class, 'store'])
    ->middleware(['auth'])
    ->name('members.category-changes.store');
Route::delete('members/{member}/category-changes/{categoryChange}', [CategoryChangeController::class, 'destroy'])
    ->middleware(['auth'])
    ->scopeBindings()
    ->name('members.category-changes.destroy');
Route::post('members/{member}/reinstate', [CategoryChangeController::class, 'reinstate'])
    ->middleware(['auth'])
    ->name('members.reinstate');

// Saved query writes (#923, ADR-0038 §7): create, edit, rename and delete. Member administration
// or super-tier, via SavedQueryPolicy in each Form Request.
Route::middleware('auth')->group(function () {
    Route::post('saved-queries', [SavedQueryController::class, 'store'])->name('saved-queries.store');
    Route::put('saved-queries/{savedQuery}', [SavedQueryController::class, 'update'])->name('saved-queries.update');
    Route::patch('saved-queries/{savedQuery}/name', [SavedQueryController::class, 'rename'])->name('saved-queries.rename');
    Route::delete('saved-queries/{savedQuery}', [SavedQueryController::class, 'destroy'])->name('saved-queries.destroy');
    // Email results (#924): a Notice per chosen Member, linking to the run.
    Route::post('saved-queries/{savedQuery}/email-results', [SavedQueryOutputController::class, 'emailResults'])->name('saved-queries.email-results');
});

// Delete and Remove personal data (#921, ADR-0038 §6). Member administration or super-tier, via
// `MemberPolicy::delete` and `MemberPolicy::removePersonalData` in the Form Requests; each needs a
// typed confirmation.
Route::delete('members/{member}', MemberDeletionController::class)
    ->middleware(['auth'])
    ->name('members.destroy');
Route::post('members/remove-personal-data', [RemovePersonalDataController::class, 'store'])
    ->middleware(['auth'])
    ->name('members.remove-personal-data');

// The Renewal's step saves (#939, ADR-0038 §9), on the signed-in Member only. Step 1, the code of
// conduct; the form (#940) and skills (#941) steps post alongside.
Route::post('renew/code-of-conduct', [RenewalController::class, 'storeCodeOfConduct'])
    ->middleware(['auth'])
    ->name('renew.code-of-conduct.store');
Route::post('renew/form', [RenewalController::class, 'storeForm'])
    ->middleware(['auth', 'renewal.code-of-conduct'])
    ->name('renew.form.store');
Route::post('renew/skills', [RenewalController::class, 'storeSkills'])
    ->middleware(['auth', 'renewal.code-of-conduct'])
    ->name('renew.skills.store');

// Save Renewal settings (#937, ADR-0038 §9). Member administration, via `administer-members` in
// the UpdateRenewalSettingsRequest. Sent as a POST with `_method=PUT`, since PHP parses a file
// upload only from a POST body.
Route::put('renewal-settings', [RenewalSettingsController::class, 'update'])
    ->middleware(['auth'])
    ->name('renewal-settings.update');

// The Records Photo action (#922, ADR-0038 §3): upload or replace any Member's photo and set the
// photo-public flag. Member administration or super-tier, via `MemberPolicy::administer` in the
// UpdateMemberPhotoRequest.
Route::post('members/{member}/photo', MemberPhotoController::class)
    ->middleware(['auth'])
    ->name('members.photo.update');

// Applicant writes (#928, ADR-0038 §8): Add applicant and the record's save. ApplicantPolicy in
// each Form Request: a holder member adds; the Applicant Chair or the mentor saves.
Route::middleware('auth')->group(function () {
    Route::post('applicants', [ApplicantController::class, 'store'])->name('applicants.store');
    Route::patch('applicants/{applicant}', [ApplicantController::class, 'update'])->name('applicants.update');
    // The Applicant code dialog (#930): the Applicant Chair, via ApplicantPolicy::setCode.
    Route::put('applicant-code', [ApplicantCodeController::class, 'update'])->name('applicant-code.update');
    // Delete (#929): only while no Member is linked, re-checked in DeleteApplicantRequest.
    Route::delete('applicants/{applicant}', ApplicantDeletionController::class)->name('applicants.destroy');
});

// The structured lists on the Member record (#918, ADR-0038 §3). Member administration or
// super-tier, via `MemberPolicy::administer` in each Form Request. A row answers only under its
// own Member.
Route::middleware('auth')->scopeBindings()->group(function () {
    Route::post('members/{member}/languages', [MemberLanguageController::class, 'store'])->name('members.languages.store');
    Route::patch('members/{member}/languages/{language}', [MemberLanguageController::class, 'update'])->name('members.languages.update');
    Route::delete('members/{member}/languages/{language}', [MemberLanguageController::class, 'destroy'])->name('members.languages.destroy');
    Route::post('members/{member}/board-positions', [BoardPositionController::class, 'store'])->name('members.board-positions.store');
    Route::patch('members/{member}/board-positions/{boardPosition}', [BoardPositionController::class, 'update'])->name('members.board-positions.update');
    Route::delete('members/{member}/board-positions/{boardPosition}', [BoardPositionController::class, 'destroy'])->name('members.board-positions.destroy');
});

// Grant/revoke super-tier (ADR-0017 §1). A dedicated, separately-gated action —
// never a field on a member form. Reserved to super-tier itself via the
// `manage-super-tier` gate in the UpdateSuperTierRequest; everyone else is denied.
Route::put('members/{member}/super-tier', SuperTierController::class)
    ->middleware(['auth'])
    ->name('members.super-tier.update');

// Set/clear the no-email flag (#483, ADR-0024 §9). A dedicated, member-administration-
// gated action — never a field on a member form. Records or super-tier only, via the
// `administer-members` gate in the UpdateNoEmailFlagRequest; a Chair or the Member
// themself is denied.
Route::put('members/{member}/no-email-flag', NoEmailFlagController::class)
    ->middleware(['auth'])
    ->name('members.no-email-flag.update');

// DMV Settings › Stewardships write seam (#846, ADR-0036 §7). Replaces one stewardship's
// holder Groups. Super-tier only via `administer-groups` in the UpdateStewardshipRequest.
// Only the live stewardships route; statistics and website stay hidden.
Route::put('officer/settings/stewardships/{function}', [DmvSettingsController::class, 'updateStewardship'])
    ->whereIn('function', array_map(fn ($function) => $function->value, DmvSettingsController::LIVE_STEWARDSHIPS))
    ->middleware(['auth'])
    ->name('dmv-settings.stewardships.update');

// DMV Settings › Group lists write seams (#1012, ADR-0021 §4). Super-tier only via
// `administer-groups` (SaveGroupListRequest, and the controller for delete). A Shift keeps the
// Groups a list gave it, so no write here changes a saved Shift.
Route::post('officer/settings/group-lists', [GroupListController::class, 'store'])
    ->middleware(['auth'])
    ->name('dmv-settings.group-lists.store');
Route::patch('officer/settings/group-lists/{groupList}', [GroupListController::class, 'update'])
    ->middleware(['auth'])
    ->name('dmv-settings.group-lists.update');
Route::delete('officer/settings/group-lists/{groupList}', [GroupListController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('dmv-settings.group-lists.destroy');

// News Post writes (ADR-0040, spec #980). The non-localized write seam: posting, editing and
// deleting are each authorized in their Form Request against the PostPolicy. The localized
// read lives on the `news` route above.
Route::post('news/posts', [NewsController::class, 'store'])
    ->middleware(['auth'])
    ->name('posts.store');
Route::patch('news/posts/{post}', [NewsController::class, 'update'])
    ->middleware(['auth'])
    ->name('posts.update');
Route::delete('news/posts/{post}', [NewsController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('posts.destroy');
Route::patch('news/posts/{post}/pin', [NewsController::class, 'pin'])
    ->middleware(['auth'])
    ->name('posts.pin');

// Communications › Post or email (#1160, ADR-0043 §2): one message as a Post on News, a
// Broadcast, or both. The non-localized write seam beside the page; flagged like the page.
Route::post('officer/communications', [CommunicationsController::class, 'store'])
    ->middleware(['auth', EnsureFeaturesAreActive::using(Communications::class)])
    ->name('communications.store');

// Communications › Flash Messages (#1161, ADR-0043 §3–§4): write, edit and End now. Same flag as
// the page; the FlashMessagePolicy decides each write.
Route::middleware(['auth', EnsureFeaturesAreActive::using(Communications::class)])->group(function () {
    Route::post('officer/communications/flash-messages', [FlashMessageController::class, 'store'])
        ->name('flash-messages.store');
    Route::put('officer/communications/flash-messages/{flashMessage}', [FlashMessageController::class, 'update'])
        ->name('flash-messages.update');
    Route::post('officer/communications/flash-messages/{flashMessage}/end', [FlashMessageController::class, 'end'])
        ->name('flash-messages.end');
    // The pop-up's Don't show again and Undo (#1162, ADR-0043 §5), for the reader themselves.
    Route::post('flash-messages/{flashMessage}/hidden', [FlashMessageHiddenController::class, 'store'])
        ->name('flash-messages.hide');
    Route::delete('flash-messages/{flashMessage}/hidden', [FlashMessageHiddenController::class, 'destroy'])
        ->name('flash-messages.unhide');
});

// Close the Beta banner until the Member's next sign-in (#1243, ADR-0035 §6). Open to tier None too.
Route::post('beta-banner/closed', [BetaBannerController::class, 'close'])
    ->middleware(['auth'])
    ->name('beta-banner.close');

// Group officer edits (#191, PRD #186). The first group-officer write seam:
// inline About Us text and the curated banner selection, structurally authorized
// in UpdateGroupRequest, which delegates to the GroupPolicy — a Secretary or Chair
// of the Group (plus the super-tier). The localized read lives on `groups.show`.
// The {group} param binds by slug, as everywhere.
Route::patch('groups/{group}', [GroupController::class, 'update'])
    ->middleware(['auth'])
    ->name('groups.update');

// DMV Settings write seams (PRD #836, ADR-0036 §4), non-localized; the localized reads are
// `officer.settings*`. Create a Group (#842): name, slug, parent and kind; the rest starts at
// its default. Authorized in StoreGroupRequest on the Group-less `administer-groups` ability.
Route::post('officer/settings/groups', [DmvSettingsController::class, 'store'])
    ->middleware(['auth'])
    ->name('dmv-settings.groups.store');

// Edit a Group's structure (#843, ADR-0036 §5): every field but the slug. Authorized in
// UpdateGroupStructureRequest on `administer-groups`; refuses the root, Containers and archived Groups.
Route::patch('officer/settings/groups/{group}', [DmvSettingsController::class, 'update'])
    ->middleware(['auth'])
    ->name('dmv-settings.groups.update');

// Archive and unarchive a Group (#845, ADR-0036 §2). Authorized in ArchiveGroupRequest on
// `administer-groups`; refuses the root and Containers, and archiving a stewardship holder.
// There is no delete: a Group is archived, never removed.
Route::patch('officer/settings/groups/{group}/archive', [DmvSettingsController::class, 'archive'])
    ->middleware(['auth'])
    ->name('dmv-settings.groups.archive');
Route::patch('officer/settings/groups/{group}/unarchive', [DmvSettingsController::class, 'unarchive'])
    ->middleware(['auth'])
    ->name('dmv-settings.groups.unarchive');

// Group officer meetings CRUD (#193, PRD #186). The Group's own-data write seam:
// adding, editing, and deleting meetings (with their agenda / minutes / report
// links and the published/hidden toggle), each structurally authorized in its Form
// Request, which delegates to the MeetingPolicy — a Secretary or Chair of the Group
// (plus the super-tier), only while the Group's meetings capability is on. Store
// nests under the owning Group (bound by slug); edit/delete bind the meeting by id.
// The members-only read lives on `groups.show`.
Route::post('groups/{group}/meetings', [MeetingController::class, 'store'])
    ->middleware(['auth'])
    ->name('meetings.store');
Route::patch('meetings/{meeting}', [MeetingController::class, 'update'])
    ->middleware(['auth'])
    ->name('meetings.update');
Route::delete('meetings/{meeting}', [MeetingController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('meetings.destroy');

// Publish and Unpublish (#1193, ADR-0044 §5), each with its own MeetingPolicy ability. Behind the
// `meetings` flag: off, they answer 404.
Route::middleware(['auth', EnsureFeaturesAreActive::using(Meetings::class)])->group(function () {
    Route::post('meetings/{meeting}/publish', [MeetingController::class, 'publish'])
        ->name('meetings.publish');
    Route::post('meetings/{meeting}/unpublish', [MeetingController::class, 'unpublish'])
        ->name('meetings.unpublish');
    // Copy (#1197): the copy is saved only once its new date is chosen.
    Route::post('meetings/{meeting}/copy', CopyMeetingController::class)
        ->name('meetings.copy');
});

// Meeting files (#1195, ADR-0044 §4): upload (an agenda or minutes replaces the earlier one) and
// remove, each authorized in its Form Request through the MeetingPolicy. Behind the `meetings`
// flag: off, they answer 404. The download is localized, with the Document download.
Route::middleware(['auth', EnsureFeaturesAreActive::using(Meetings::class)])->group(function () {
    Route::post('meetings/{meeting}/files', [MeetingFileController::class, 'store'])
        ->name('meeting-files.store');
    Route::delete('meeting-files/{meetingFile}', [MeetingFileController::class, 'destroy'])
        ->name('meeting-files.destroy');
});

// Document library writes (#712, spec #290, ADR-0030). The Librarian's seam, the Meetings
// pattern: store nests under the owning Group (bound by slug). Each write is authorized in its
// Form Request through the DocumentPolicy — the Group's Librarian or Chair (plus the
// super-tier), only while the documents capability is on. The read lives on `groups.show`.
Route::post('groups/{group}/documents', [DocumentController::class, 'store'])
    ->middleware(['auth'])
    ->name('documents.store');
// Edit, replace and delete one Document (#713, ADR-0030 §8). Replace is a POST: it carries a
// multipart file, which PHP parses only on POST.
Route::patch('documents/{document}', [DocumentController::class, 'update'])
    ->middleware(['auth'])
    ->name('documents.update');
Route::post('documents/{document}/file', [DocumentController::class, 'replace'])
    ->middleware(['auth'])
    ->name('documents.replace');
Route::delete('documents/{document}', [DocumentController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('documents.destroy');

// Document library Folders and moves (#714, spec #290, ADR-0030 §3). Same seam: create nests
// under the Group; rename, move and delete bind the Folder by id. A Document moves on its own
// path so its other edits stay separate. Authorized in the Form Requests (DocumentFolderPolicy,
// DocumentPolicy::move). The read lives on `groups.documents.folder`.
Route::post('groups/{group}/document-folders', [DocumentFolderController::class, 'store'])
    ->middleware(['auth'])
    ->name('document-folders.store');
Route::patch('document-folders/{folder}', [DocumentFolderController::class, 'update'])
    ->middleware(['auth'])
    ->name('document-folders.update');
Route::patch('document-folders/{folder}/move', [DocumentFolderController::class, 'move'])
    ->middleware(['auth'])
    ->name('document-folders.move');
Route::delete('document-folders/{folder}', [DocumentFolderController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('document-folders.destroy');
Route::patch('documents/{document}/move', MoveDocumentController::class)
    ->middleware(['auth'])
    ->name('documents.move');
// Document categories (#724, spec #721, ADR-0030 §4). The Folder pattern: create nests under
// the Group with the owning Folder (none for the root); rename and delete bind the Document
// category by id. Authorized in the Form Requests (DocumentPolicy::manage).
Route::post('groups/{group}/document-categories', [DocumentCategoryController::class, 'store'])
    ->middleware(['auth'])
    ->name('document-categories.store');
Route::patch('document-categories/{category}', [DocumentCategoryController::class, 'update'])
    ->middleware(['auth'])
    ->name('document-categories.update');
Route::delete('document-categories/{category}', [DocumentCategoryController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('document-categories.destroy');
// Link Documents (#716, ADR-0030 §7): a title and a web address in place of a file. Same
// authorization as an upload; opening one goes through `documents.download`.
Route::post('groups/{group}/documents/links', [LinkDocumentController::class, 'store'])
    ->middleware(['auth'])
    ->name('documents.links.store');

// Group scheduling authoring (#354, PRD #352, ADR-0021 §1). The Scheduler's write
// seam for a Group's Schedules: create a draft, edit its fields, publish / un-publish
// it (a `state` transition on the edit path), and delete it. Each is structurally
// authorized in its Form Request, which delegates to the SchedulePolicy — a Scheduler
// or Chair of the Group (plus the super-tier), only while the Group's scheduling
// capability is on. Store nests under the owning Group (bound by slug); edit/delete
// bind the Schedule by id. The read surface lives on `groups.scheduling.show`.
Route::post('groups/{group}/schedules', [ScheduleController::class, 'store'])
    ->middleware(['auth'])
    ->name('schedules.store');
Route::patch('schedules/{schedule}', [ScheduleController::class, 'update'])
    ->middleware(['auth'])
    ->name('schedules.update');
Route::delete('schedules/{schedule}', [ScheduleController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('schedules.destroy');

// Group Settings combined save (#1074, spec #1071, ADR-0027 §3). The Settings tab's one Save:
// any subset of the switch sections (Emails to members: Shift reminders and the Empty-desk alert;
// Sign-ups: Self-serve shifts and Choose who can sign up, #1075; Group tours: the booked-tour
// fields, #1076) in one PATCH, bound to the Group by slug.
// UpdateGroupSettingsRequest checks each submitted section against its own policy gate and refuses
// the whole request if one fails; one invalid field saves nothing.
Route::patch('groups/{group}/settings', [GroupSettingsController::class, 'update'])
    ->middleware(['auth'])
    ->name('groups.settings.update');

// Shift-kind maintenance (#567, ADR-0021 §3). The Settings tab's Shift kinds list (#1077) — add,
// rename, retire, reinstate and reorder a Group's kinds — edited by a Scheduler or Chair. There
// is no delete: a kind is retired and reinstated, never removed. Add and reorder nest under the
// Group (bound by slug); rename / retire / reinstate bind the kind by id. Each is structurally
// authorized in its Form Request, which delegates to the SchedulePolicy's `manageShiftKinds` gate.
Route::post('groups/{group}/shift-kinds', [ShiftKindController::class, 'store'])
    ->middleware(['auth'])
    ->name('groups.shift-kinds.store');
Route::patch('groups/{group}/shift-kinds/order', [ShiftKindController::class, 'reorder'])
    ->middleware(['auth'])
    ->name('groups.shift-kinds.reorder');
Route::patch('shift-kinds/{shiftKind}', [ShiftKindController::class, 'update'])
    ->middleware(['auth'])
    ->name('shift-kinds.update');

// Tour maintenance (#788, ADR-0033 §1, §4). The Settings tab's Tours card — add, rename, retire,
// restore, reorder, open to all, kind mapping and delete — edited by a Vetting officer or Chair of
// a vetting Group. Add and reorder nest under the Group (bound by slug); the rest bind the Tour by
// id. Each is authorized in its Form Request through the TourPolicy's `manage` gate.
Route::post('groups/{group}/tours', [TourController::class, 'store'])
    ->middleware(['auth'])
    ->name('groups.tours.store');
Route::patch('groups/{group}/tours/order', [TourController::class, 'reorder'])
    ->middleware(['auth'])
    ->name('groups.tours.reorder');
Route::patch('tours/{tour}', [TourController::class, 'update'])
    ->middleware(['auth'])
    ->name('tours.update');
Route::patch('tours/{tour}/shift-kinds', [TourController::class, 'updateShiftKinds'])
    ->middleware(['auth'])
    ->name('tours.shift-kinds.update');
Route::delete('tours/{tour}', [TourController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('tours.destroy');

// Booking types (#794, ADR-0032 §6). The Settings tab's Group tours list — add, rename, re-rate,
// retire, restore, reorder and delete types — edited by a Booker or Chair of a Group running
// bookings; it saves as you go. The group-tour shift kind, Schedule label and copy address save with
// the tab's one Save (groups.settings.update, #1076). Add and reorder nest under the Group (bound by
// slug); the rest bind the type by id. Each is authorized in its Form Request through the
// BookingTypePolicy's `manage` gate.
Route::post('groups/{group}/booking-types', [BookingTypeController::class, 'store'])
    ->middleware(['auth'])
    ->name('groups.booking-types.store');
Route::patch('groups/{group}/booking-types/order', [BookingTypeController::class, 'reorder'])
    ->middleware(['auth'])
    ->name('groups.booking-types.reorder');
Route::patch('booking-types/{bookingType}', [BookingTypeController::class, 'update'])
    ->middleware(['auth'])
    ->name('booking-types.update');
Route::delete('booking-types/{bookingType}', [BookingTypeController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('booking-types.destroy');

// Bookings (#795, ADR-0032 §1, §3) — a Booker or Chair adds a group tour. Binds the Group by slug;
// authorized in StoreBookingRequest through the BookingPolicy's `create` gate. The form's client
// suggestions are an optional prop on the Group page (`bookingClients`), not a route.
Route::post('groups/{group}/bookings', [BookingController::class, 'store'])
    ->middleware(['auth'])
    ->name('bookings.store');
// The Statistician's correction to a Booking's Earned (#797, ADR-0032 §7): set, or cleared with
// null. Authorized in UpdateEarnedCorrectionRequest through the BookingPolicy's `correctEarned`.
Route::patch('bookings/{booking}/earned', [BookingEarnedController::class, 'update'])
    ->middleware(['auth'])
    ->name('bookings.earned.update');

// A Group's exhibition revenue for a month (#800, ADR-0032 §12), entered from the Tour Summary.
// Authorized in UpdateExhibitionRevenueRequest through the BookingPolicy's `enterExhibitionRevenue`.
Route::put('groups/{group}/exhibition-revenue', [TourReportController::class, 'updateExhibitionRevenue'])
    ->middleware(['auth'])
    ->name('groups.exhibition-revenue.update');

// Changing and deleting a Booking (#796, ADR-0032 §1, §3, §4) — a Booker, Chair or Statistician.
// Authorized in UpdateBookingRequest / DeleteBookingRequest through the BookingPolicy.
Route::patch('bookings/{booking}', [BookingController::class, 'update'])
    ->middleware(['auth'])
    ->name('bookings.update');
Route::delete('bookings/{booking}', [BookingController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('bookings.destroy');
// Booking mails (#799, ADR-0032 §9) — a Booker, the Chair or super-tier sends a Booking's Request
// or Confirmation again. Authorized in the controller through the BookingPolicy's `sendMails`.
Route::post('bookings/{booking}/request', [BookingMailController::class, 'request'])
    ->middleware(['auth'])
    ->name('bookings.request');
Route::post('bookings/{booking}/confirmation', [BookingMailController::class, 'confirmation'])
    ->middleware(['auth'])
    ->name('bookings.confirmation');

// The status rules (#793, ADR-0033 §7) — the Settings tab's Tour rules card: the trainee Tour,
// the starter Tours and the LOA rule, edited by the Chair of a vetting Group. Authorized in
// UpdateTourRulesRequest through the TourPolicy's `manageRules` gate.
Route::patch('groups/{group}/tour-rules', [GroupTourRulesController::class, 'update'])
    ->middleware(['auth'])
    ->name('groups.tour-rules.update');

// Qualification maintenance (#789, ADR-0033 §3, §4) — the by-Tour and by-Member screens' add,
// change-date and remove. Add nests under the Group (bound by slug) and reactivates an inactive
// row; the rest bind the Qualification by id. Each is authorized in its Form Request through the
// TourPolicy's `manage` gate.
Route::post('groups/{group}/qualifications', [QualificationController::class, 'store'])
    ->middleware(['auth'])
    ->name('groups.qualifications.store');
Route::patch('qualifications/{qualification}', [QualificationController::class, 'update'])
    ->middleware(['auth'])
    ->name('qualifications.update');
Route::delete('qualifications/{qualification}', [QualificationController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('qualifications.destroy');

// Objects maintenance (#584, #1058, ADR-0026 §3, ADR-0039 §3a). Add, rename, comment and change
// the status (Available / Unavailable / Archived) of a Group's handling collection — edited by a
// Scheduler or Chair. There is no delete and no reorder: an Object is archived and restored, never
// removed, and always listed A to Z. Add nests under the Group (bound by slug); the edit binds the
// Object by id. Each is structurally authorized in its Form Request, which 404s while the Group
// keeps no Objects and delegates to the HandlingObjectPolicy's `manage` gate (#1059).
Route::post('groups/{group}/objects', [ObjectController::class, 'store'])
    ->middleware(['auth'])
    ->name('groups.objects.store');
// The Objects held at a time the picker is about to reserve them for, so it can show "Taken at"
// before save (#1061, ADR-0039 §7). JSON, for the Group's Members; the save's clash check stays.
Route::get('groups/{group}/objects/held', [ObjectController::class, 'held'])
    ->middleware(['auth'])
    ->name('groups.objects.held');
Route::patch('objects/{object}', [ObjectController::class, 'update'])
    ->middleware(['auth'])
    ->name('objects.update');
// The count of future Sign-ups carrying an Object, fetched before Mark Unavailable or Archive so
// the tab can warn the officer (#1061, ADR-0039 §3a). JSON, gated like the writes.
Route::get('objects/{object}/upcoming', [ObjectController::class, 'upcoming'])
    ->middleware(['auth'])
    ->name('objects.upcoming');

// Favourites (#1062, ADR-0039 §8) on the Objects tab's Favourites view. Post nests under the Group
// (bound by slug); like, change and remove bind the Favourite by id. Each is authorized in its Form
// Request through the FavouritePolicy, and 404s while the Group keeps no Objects.
Route::post('groups/{group}/favourites', [FavouriteController::class, 'store'])
    ->middleware(['auth'])
    ->name('groups.favourites.store');
Route::patch('favourites/{favourite}', [FavouriteController::class, 'update'])
    ->middleware(['auth'])
    ->name('favourites.update');
Route::post('favourites/{favourite}/likes', [FavouriteController::class, 'like'])
    ->middleware(['auth'])
    ->name('favourites.like');
Route::delete('favourites/{favourite}', [FavouriteController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('favourites.destroy');

// Shift authoring (#356, PRD #352, ADR-0021 §2). The Scheduler's write seam for the
// Shifts on a Schedule: add a Shift (times, capacity, optional kind, audience), edit it
// (raise capacity, adjust times within range), and delete it (cancelling, never silent).
// Each is structurally authorized in its Form Request, which delegates to the
// ShiftPolicy — the same schedule-admin gate the SchedulePolicy uses. Store nests under
// the owning Schedule (bound by id); edit/delete bind the Shift by id.
Route::post('schedules/{schedule}/shifts', [ShiftController::class, 'store'])
    ->middleware(['auth'])
    ->name('shifts.store');
// Bulk-create / bulk-delete Shifts (#362, ADR-0021 §2). A month of Shifts in one form
// run — kind, start/end time, capacity, days of week, a date range — and the same filter
// to take them back out (legacy's skip-dates job without a field). N single writes plus a
// report: skip-and-report, never all-or-nothing, never a privileged path. Both nest under
// the owning Schedule and answer to the same schedule-admin gate as a single write.
Route::post('schedules/{schedule}/shifts/bulk', [ShiftController::class, 'bulkStore'])
    ->middleware(['auth'])
    ->name('shifts.bulk-store');
Route::delete('schedules/{schedule}/shifts/bulk', [ShiftController::class, 'bulkDestroy'])
    ->middleware(['auth'])
    ->name('shifts.bulk-destroy');
// Bulk Change kind (#1097, ADR-0021 §5): Delete's filter plus a new kind, edited in place.
Route::patch('schedules/{schedule}/shifts/bulk', [ShiftController::class, 'bulkUpdate'])
    ->middleware(['auth'])
    ->name('shifts.bulk-update');
Route::patch('shifts/{shift}', [ShiftController::class, 'update'])
    ->middleware(['auth'])
    ->name('shifts.update');
Route::delete('shifts/{shift}', [ShiftController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('shifts.destroy');

// Sign-up write seam (#357, PRD #352, ADR-0021 §Sign-up). A Member taking a Shift and
// dropping it, from the same place they signed up. Each is structurally authorized in its
// Form Request, which delegates to the SignUpPolicy — the two floors and the Shift's
// `audience` on the way in, owning the seat on the way out. Take nests under the Shift
// (bound by id); drop binds the Sign-up by id. The read surface lives on
// `groups.scheduling.show`; the cancellation email to the Group's Schedulers lands with #358.
Route::post('shifts/{shift}/sign-ups', [SignUpController::class, 'store'])
    ->middleware(['auth'])
    ->name('sign-ups.store');
Route::delete('sign-ups/{signUp}', [SignUpController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('sign-ups.destroy');

// Self-serve Shift write seam (#585, PRD #576, ADR-0026 §1, §2). A Member of a self-serve
// Group writing their own Shift — station, start and units — which creates their Sign-up in the
// same step, and changing or deleting it until it starts. Distinct from the Scheduler-only
// `shifts.*` seam above: each is structurally authorized in its Form Request, which delegates to
// the ShiftPolicy's `createSelfServe` (on the Schedule) and `manageSelfServe` (on the Shift, the
// derived-ownership rule). Store nests under the owning Schedule (bound by id); update/delete bind
// the Shift by id.
Route::post('schedules/{schedule}/self-serve-shifts', [SelfServeShiftController::class, 'store'])
    ->middleware(['auth'])
    ->name('self-serve-shifts.store');
Route::patch('self-serve-shifts/{shift}', [SelfServeShiftController::class, 'update'])
    ->middleware(['auth'])
    ->name('self-serve-shifts.update');
Route::delete('self-serve-shifts/{shift}', [SelfServeShiftController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('self-serve-shifts.destroy');

// Post-shift report write seam (#445, #652, PRD #651, ADR-0023 §5). Recording the after-the-shift
// numbers on a Sign-up — a Member filing how many visitors they served, or an Officer's
// correction, from the Post-shift report on the shift card in the Agenda or My sign-ups, all onto
// this one route. Bound by the Sign-up id; structurally authorized in its Form Request, which
// delegates to SignUpPolicy::record — the seat-holder's own seat from five minutes before the
// Shift ends, or any seat for a schedule admin — and whitelists the fields, so whose seat is
// written is the route binding, never the body. Non-localized, so it takes the language of the
// page that sent it for its messages (#668).
Route::patch('sign-ups/{signUp}', [SignUpController::class, 'record'])
    ->middleware(['auth', 'localizeFromReferer'])
    ->name('sign-ups.record');

// Changing a Sign-up's Tour (#791, ADR-0033 §6). The seat-holder until the Shift starts, under
// the self sign-up check, or a schedule admin any time, to any of the kind's active Tours or
// none. Authorized in its Form Request via SignUpPolicy::changeTour.
Route::patch('sign-ups/{signUp}/tour', [SignUpController::class, 'updateTour'])
    ->middleware(['auth', 'localizeFromReferer'])
    ->name('sign-ups.tour.update');

// Substituting on a Booking (#798, ADR-0032 §8). A Booking seat cannot be dropped; its holder
// hands it to a Member who could take it themselves. The picker's list is an optional prop on the
// Group page (`substitutes`); the PATCH moves the seat. Both are the holder's alone, until the
// Shift starts (SignUpPolicy::substitute).
Route::patch('sign-ups/{signUp}/substitute', [SignUpController::class, 'substitute'])
    ->middleware(['auth', 'localizeFromReferer'])
    ->name('sign-ups.substitute');

// Officer assignment write seam (#359, PRD #352, ADR-0021 §Sign-up). A Scheduler placing a
// named Member on a Shift directly — Reception's whole operating model. A distinct actor
// from the self-service Sign-up above (a Scheduler seating someone else), so a separate
// seam, but it writes the same ordinary Sign-up row. Structurally authorized in its Form
// Request, which delegates to SignUpPolicy::assign — the schedule-admin gate on the actor,
// both floors on the placed Member, and (deliberately) not the `audience`. Officer removal
// reuses `sign-ups.destroy` above, whose ownership-gated email keeps it silent.
Route::post('shifts/{shift}/assignments', [AssignmentController::class, 'store'])
    ->middleware(['auth'])
    ->name('assignments.store');
// Bulk-place / bulk-remove a Member's Sign-ups (#363, PRD #352, ADR-0021 §5). The Scheduler's
// labour-saver that retires Reception's fortnight: a Member placed across every Shift a filter
// names (days of week + time, a date range, an interval of weekly or biweekly), and the same
// filter to take them back out. N single writes plus a report — skip-and-report, never
// all-or-nothing. Both nest under the owning Schedule and answer to the schedule-admin gate;
// the interval lives in the form, never in a row (no recurrence column, no phase anchor).
Route::post('schedules/{schedule}/assignments/bulk', [AssignmentController::class, 'bulkStore'])
    ->middleware(['auth'])
    ->name('assignments.bulk-store');
Route::delete('schedules/{schedule}/assignments/bulk', [AssignmentController::class, 'bulkDestroy'])
    ->middleware(['auth'])
    ->name('assignments.bulk-destroy');

// Group officer roster CRUD (#192, PRD #186). The roster write seam: adding a
// member, changing standing (including a leave window), assigning / revoking roles,
// resigning (a soft status change via update), and the added-in-error hard-remove
// (a true row delete). Each is structurally authorized in its Form Request, which
// delegates to the GroupMemberPolicy — a Secretary or Chair of the Group (plus the
// super-tier). Add nests under the owning Group (bound by slug); change/remove bind
// the membership by id. The read surface lives on `groups.show`.
Route::post('groups/{group}/members', [GroupMemberController::class, 'store'])
    ->middleware(['auth'])
    ->name('group-members.store');
Route::patch('memberships/{membership}', [GroupMemberController::class, 'update'])
    ->middleware(['auth'])
    ->name('group-members.update');
Route::delete('memberships/{membership}', [GroupMemberController::class, 'destroy'])
    ->middleware(['auth'])
    ->name('group-members.destroy');

// Donations (#1212, ADR-0038 §16) — the roster's Donations dialog adds, changes and deletes a
// membership's gifts. Add nests under the membership; the rest bind the Donation by id. Each is
// authorized in its Form Request through the DonationPolicy. Behind PeopleRecords.
Route::post('memberships/{membership}/donations', [DonationController::class, 'store'])
    ->middleware(['auth', 'localizeFromReferer', EnsureFeaturesAreActive::using(PeopleRecords::class)])
    ->name('donations.store');
Route::patch('donations/{donation}', [DonationController::class, 'update'])
    ->middleware(['auth', 'localizeFromReferer', EnsureFeaturesAreActive::using(PeopleRecords::class)])
    ->name('donations.update');
Route::delete('donations/{donation}', [DonationController::class, 'destroy'])
    ->middleware(['auth', 'localizeFromReferer', EnsureFeaturesAreActive::using(PeopleRecords::class)])
    ->name('donations.destroy');
// Add donor (#1210, ADR-0038 §16): a Friends Group's Secretary, Chair or a parent officer creates a
// new Donor with a Donor membership, and edits a Donor's identity fields from the roster. An
// existing person joins through the roster add above, with Donor standing. Behind the
// `people-records` flag: off, they answer 404.
Route::middleware(['auth', 'localizeFromReferer', EnsureFeaturesAreActive::using(PeopleRecords::class)])->group(function () {
    Route::post('groups/{group}/donors', [GroupDonorController::class, 'store'])
        ->name('group-donors.store');
    Route::patch('memberships/{membership}/donor', [GroupDonorController::class, 'update'])
        ->name('group-donors.update');
});

// Extra-hours entry (#408, PRD #406, ADR-0022 §2). A Member records the hours they spent
// helping a Group, on that Group's Hours tab — additive, floored at zero, current or
// previous month only. Structurally authorized in StoreHoursRecordRequest, which delegates
// to the HoursRecordPolicy (any participating Member, on any Group they can open). The
// hours are always written for the authenticated session, never a member id in the body —
// the security deviation from legacy (ADR-0022 §4). Nests under the owning Group (bound by
// slug); the read surface lives on `groups.show`.
Route::post('groups/{group}/hours', [HoursController::class, 'store'])
    ->middleware(['auth'])
    ->name('hours.store');

// Recalculate scheduled hours from Sign-ups (#410, PRD #406, ADR-0022 §2). A Chair or
// Scheduler of a scheduling Group runs "recalculate this month": every Member's scheduled
// hours for the month are replaced (never added) with the summed durations of the past Shifts
// they hold a Sign-up on, the Group's `hours_multiplier` applied once. Structurally authorized
// in RecalculateHoursRequest, which delegates to the HoursRecordPolicy's `recalculate` gate —
// the scheduling gate, not the hours-entry one — and bounds the month to the current fiscal
// year. Nests under the owning Group (bound by slug); the read surface lives on `groups.show`.
Route::post('groups/{group}/hours/recalculate', [HoursController::class, 'recalculate'])
    ->middleware(['auth'])
    ->name('hours.recalculate');

// Dev/QA role-switcher (ADR-0009 dev half, PRD #220). Layer one of the two-layer
// environment boundary: the become/stop endpoints are registered only outside
// production, so in production they do not exist (404) regardless of any UI state.
// The controller re-checks the environment as layer two. Non-localized, like the
// other write seams — this is a dev tool, not chrome, and is English-only per
// ADR-0009. Stop needs only an active impersonation session, so both sit behind
// plain `auth`; the tier gate lives in the controller.
if (! app()->environment('production')) {
    Route::post('impersonate', [ImpersonationController::class, 'start'])
        ->middleware('auth')
        ->name('impersonation.start');
    Route::delete('impersonate', [ImpersonationController::class, 'stop'])
        ->middleware('auth')
        ->name('impersonation.stop');
}

// Audience endpoints (#484, ADR-0024 §5). The two reads the composer sheet fetches:
// an index of the Audiences the actor may pick in a context (each with a label and a
// count), and a show of one Audience's resolved rows (id, name, photo, standing — never
// an address). Both resolve every Audience on the server from the Group model, enforcing
// the picker rule; the browser names the Audience and never posts a recipient list. Data
// endpoints (JSON), non-localized like the other seams: the `context`/`subject` query
// pair names the surface, `parameter` pins a parameterised Audience, and `removed[]` /
// `added[]` carry the picker's per-Member edits.
Route::get('audiences', [AudienceController::class, 'index'])
    ->middleware(['auth'])
    ->name('audiences.index');
Route::get('audiences/{audience}', [AudienceController::class, 'show'])
    ->middleware(['auth'])
    ->name('audiences.show');

// The Broadcast send path (#488, ADR-0024 §4, §6). The composer posts its context, the
// Audience to resolve, the picker's per-Member edits, the subject, body, and up to two
// attachments; the server re-resolves the Audience, writes the sent record and one Delivery
// per recipient plus the sender's copy, and returns the queued count and the skipped names.
// Nothing sends in the request. A data endpoint (JSON), non-localized like the Audience seams.
Route::post('broadcasts', [BroadcastController::class, 'store'])
    ->middleware(['auth'])
    ->name('broadcasts.store');

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';

// Honest language-boundary fallback (ADR-0008). A /fr/ URL whose French route is
// not registered returns a locale-aware "not translated yet" page (404) rather
// than silently rendering the English page. The polished 404 with a request-
// translation CTA is a later ADR-0008 slice; this is just the honest boundary.
Route::fallback(function (Request $request) {
    $locale = $request->segment(1);
    $supported = array_keys(LaravelLocalization::getSupportedLocales());

    if ($locale !== LaravelLocalization::getDefaultLocale() && in_array($locale, $supported, true)) {
        return Inertia::render('NotTranslated', ['locale' => $locale])
            ->toResponse($request)
            ->setStatusCode(404);
    }

    abort(404);
});
